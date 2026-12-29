<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * A start on trial: the server starts with the changed command. Is it up in time, the command stays. If not, the one from before is put back, and a server
 * that was on is started with it again. Everything needed for that stands in the database, so it goes on without a browser: the scheduler looks every
 * minute, an open page every few seconds.
 *
 *   phase begin    the node was told, the new process was not seen yet
 *   phase starting it was seen
 *   phase up       it says it is up; it has to stay so for a moment
 *   phase back     the old command is back in the panel, the server still has to be ended and started
 *   phase over     `result` says how: good, back, stopped, outside, state
 */
final class Trial
{
    /** So long a server has to stay up. Some end a few seconds after they said they were ready. */
    public const int HOLDS = 20;

    /** How long the old process may take to save and end, as long as Wings itself waits for it. */
    private const int ENDS = 660;

    /** A server nobody saw starting and that is off after this long did not start. */
    private const int NEVER = 120;

    /** Wings brings what was pressed on the console to the panel once a minute. So long a server stays off before it is started again. */
    private const int LATE = 75;

    public static function on(int $server): ?object
    {
        return DB::table('startup_trials')->where('server_id', $server)->where('phase', '!=', 'over')->first();
    }

    public static function waits(): bool
    {
        return DB::table('startup_trials')->where('phase', '!=', 'over')->exists();
    }

    /** The scheduler. */
    public static function minute(): void
    {
        $until = microtime(true) + 40;
        foreach (DB::table('startup_trials')->where('phase', '!=', 'over')->orderBy('looked_at')->limit(200)->pluck('id') as $id) {
            rescue(static fn () => self::look((int) $id));
            if (microtime(true) > $until) {
                return;
            }
        }
    }

    /** @param list<string> $raws */
    public static function start(Place $place, User $by, array $raws, ?string $image, int $minutes): int
    {
        $server = $place->server;
        // The node says how the server is before anything is changed. If it cannot be reached, nothing was.
        $state = self::state($server) ?? throw new Refused('node');
        if ($state['state'] === 'starting' || $state['state'] === 'stopping') {
            throw new Refused('moving');
        }
        $on = $state['state'] === 'running';
        $right = $on ? 'control.restart' : 'control.start';
        $by->can($right, $server) || throw new Refused('power');
        $command = $place->whole($raws);
        $id = (int) DB::table('startup_trials')->insertGetId([
            'server_id' => $server->id, 'user_id' => $by->id, 'user' => $by->username, 'phase' => 'begin', 'was_on' => $on, 'minutes' => $minutes,
            'command' => $command, 'written' => $place->written($command), 'before' => $place->command, 'image' => $image, 'image_before' => $server->image, 'asked_at' => time(), 'looked_at' => time(), 'seen_at' => time(),
        ]);
        try {
            Keep::put($server, $by, $command, $image, 'trial', ['minutes' => $minutes]);
        } catch (Throwable $trouble) {
            DB::table('startup_trials')->where('id', $id)->delete();

            throw $trouble;
        }
        try {
            app(SendsServerPower::class)->send($server, $on ? 'restart' : 'start');
        } catch (Throwable $trouble) {
            // Wings may have heard it all the same. So the old command goes back in, and the server is looked at.
            report($trouble);
            self::back(self::row($id), $server, 'power');
        }
        self::told($id, 'running');

        return $id;
    }

    /** One look. Many may ask at the same time; one of them looks. */
    public static function look(int $id): void
    {
        $lock = Cache::lock("startup:trial:$id", 90);
        if (! $lock->get()) {
            return;
        }
        try {
            $trial = self::row($id);
            if ($trial === null || $trial->phase === 'over') {
                return;
            }
            $server = Server::query()->find($trial->server_id);
            if ($server === null) {
                DB::table('startup_trials')->where('id', $id)->delete();

                return;
            }
            DB::table('startup_trials')->where('id', $id)->update(['looked_at' => time()]);
            self::step($trial, $server);
        } finally {
            $lock->release();
        }
    }

    private static function step(object $trial, Server $server): void
    {
        // Suspended, installed anew or moved to another node meanwhile: only the command is put right.
        if ($server->status !== null || $server->transfer()->exists()) {
            self::restore($trial, $server);
            self::over($trial, $server, 'state');

            return;
        }
        if ($trial->phase !== 'back' && Front::bare($server->startup) !== Front::bare((string) $trial->written)) {
            self::over($trial, $server, 'outside');

            return;
        }
        $state = self::state($server);
        $passed = time() - (int) $trial->asked_at;
        if ($trial->phase === 'back') {
            self::home($trial, $server, $state);

            return;
        }
        $end = $trial->began_at === null ? (int) $trial->asked_at + self::ENDS : (int) $trial->began_at + 60 * (int) $trial->minutes;
        if ($state === null) {
            // The node does not answer. That says nothing about the server, until the time is over.
            time() > $end && self::back($trial, $server, 'node');

            return;
        }
        // The process from before says "running" too, until it ends. Ours is younger than the trial.
        $fresh = $trial->began_at !== null || ($state['up'] > 0 && $state['up'] / 1000 < $passed);
        if ($trial->began_at === null && ($state['state'] === 'starting' || ($state['state'] === 'running' && ($fresh || ! $trial->was_on)))) {
            DB::table('startup_trials')->where('id', $trial->id)->update(['began_at' => time(), 'phase' => 'starting']);
            [$trial->began_at, $trial->phase, $fresh] = [time(), 'starting', true];
            $end = time() + 60 * (int) $trial->minutes;
        }
        // "Starting" without a process: the node is still fetching the image. That does not take from the time somebody chose.
        if ($state['state'] === 'starting' && $state['up'] === 0 && $trial->up_at === null && $passed < self::ENDS) {
            DB::table('startup_trials')->where('id', $trial->id)->update(['began_at' => time(), 'off_at' => null]);

            return;
        }
        if ($state['state'] === 'running' && $fresh) {
            if ($trial->up_at === null) {
                DB::table('startup_trials')->where('id', $trial->id)->update(['up_at' => time(), 'phase' => 'up']);
            } elseif (time() - (int) $trial->up_at >= self::HOLDS) {
                self::over($trial, $server, 'good', (int) $trial->up_at - (int) $trial->began_at);
            }

            return;
        }
        if ($trial->up_at !== null) {
            // It was up and is not any more. The time counts anew only from a new "running".
            DB::table('startup_trials')->where('id', $trial->id)->update(['up_at' => null, 'phase' => 'starting']);
        }
        if ($state['state'] === 'offline' || $state['state'] === 'stopped') {
            // Wings starts a crashed server again once by itself. Off at two looks one after the other is off.
            $gone = $trial->began_at !== null ? $trial->off_at !== null && time() - (int) $trial->off_at >= 3 : $trial->off_at !== null && time() - (int) $trial->off_at >= self::NEVER;
            if (! $gone) {
                $trial->off_at === null && DB::table('startup_trials')->where('id', $trial->id)->update(['off_at' => time()]);

                return;
            }
            self::stopped($trial, $server) ? self::back($trial, $server, 'stopped', false) : self::back($trial, $server, 'ended');

            return;
        }
        $trial->off_at !== null && DB::table('startup_trials')->where('id', $trial->id)->update(['off_at' => null]);
        time() > $end && self::back($trial, $server, $trial->began_at === null ? 'old_stays' : 'time');
    }

    /** Who may end the trial that runs: whoever may change something here, and in any case the person who began it. */
    public static function ends(Place $place, User $by): bool
    {
        return $by->can('startup.update', $place->server) && ($place->rules->lets($by) || (int) self::on($place->server->id)?->user_id === $by->id);
    }

    /** Somebody pressed Stop meanwhile, and nobody Start after it. Then the server is not started again behind their back. */
    private static function stopped(object $trial, Server $server): bool
    {
        return DB::table('activity_logs')->join('activity_log_subjects', 'activity_log_subjects.activity_log_id', '=', 'activity_logs.id')
            ->where(['activity_log_subjects.subject_type' => $server->getMorphClass(), 'activity_log_subjects.subject_id' => $server->id])
            ->whereIn('activity_logs.event', ['server:power.stop', 'server:power.kill', 'server:power.start', 'server:power.restart'])
            ->where('activity_logs.timestamp', '>=', \Illuminate\Support\Carbon::createFromTimestamp((int) $trial->asked_at + 1))
            ->orderByDesc('activity_logs.timestamp')->orderByDesc('activity_logs.id')->limit(1)->pluck('activity_logs.event')->intersect(['server:power.stop', 'server:power.kill'])->isNotEmpty();
    }

    /** By hand, before it is over. */
    public static function cancel(Server $server): void
    {
        $trial = self::on($server->id) ?? throw new Refused('trial_none');
        $lock = Cache::lock("startup:trial:$trial->id", 90);
        $lock->block(10, function () use ($trial, $server): void {
            $trial = self::row($trial->id);
            if ($trial !== null && ! in_array($trial->phase, ['back', 'over'], true)) {
                self::back($trial, $server, 'hand');
            }
        });
    }

    /** The old command goes back in first, then the log is read, then the server is dealt with. In this order nothing can be left half done. */
    private static function back(object $trial, Server $server, string $why, bool $again = true): void
    {
        self::restore($trial, $server);
        $log = rescue(static fn (): string => Log::read($server), null, false);
        DB::table('startup_trials')->where('id', $trial->id)->update([
            'phase' => 'back', 'why' => $why, 'log' => $log, 'said' => $log === null ? null : Log::says($log), 'back_at' => time(), 'was_on' => $trial->was_on && $again,
        ]);
        self::home(self::row($trial->id), $server->refresh(), self::state($server));
    }

    /** Nobody's words are written over: only when the panel still has the command of the trial. */
    private static function restore(object $trial, Server $server): void
    {
        $server->refresh();
        if ($trial->written === null || Front::bare($server->startup) !== Front::bare($trial->written)) {
            return;
        }
        $image = $trial->image !== null && $server->image === $trial->image ? $trial->image_before : null;
        // What another extension put in front, or took away there, in the meantime stays as it is now.
        Keep::put($server, null, Front::text(Front::split($server->startup)[0]).Front::bare($trial->before), $image, 'back', ['trial' => true]);
    }

    /** @param array{state: string, up: int}|null $state */
    private static function home(object $trial, Server $server, ?array $state): void
    {
        $passed = time() - (int) $trial->back_at;
        if ($state === null) {
            // The command is right again; the next start takes it. For an hour we try to do that start ourselves.
            $passed > 3600 && self::over($trial, $server, 'back');

            return;
        }
        $off = in_array($state['state'], ['offline', 'stopped'], true);
        // The process from before is still there, perhaps saving its world. It is left alone: Wings reads the command only when it starts the next one.
        $old = $trial->began_at === null && $trial->was_on && ($state['state'] === 'stopping' || ($state['state'] === 'running' && ($state['up'] === 0 || $state['up'] / 1000 >= time() - (int) $trial->asked_at)));
        if ($old) {
            self::over($trial, $server, 'back');

            return;
        }
        // It is on again, with a process that began after the old command was back: somebody started it, or Wings did after a crash.
        if (! $off && $trial->off_at !== null && $state['up'] / 1000 <= $passed) {
            self::over($trial, $server, 'back');

            return;
        }
        if ($off && $trial->was_on && self::stopped($trial, $server)) {
            DB::table('startup_trials')->where('id', $trial->id)->update(['was_on' => false, 'why' => 'stopped']);
            self::over($trial, $server, 'stopped');

            return;
        }
        // Was it a Stop that we have not heard of yet? Only whoever ended the trial by hand need not wait.
        if ($off && $trial->was_on && ! in_array($trial->why, ['hand', 'power'], true)) {
            if ($trial->off_at === null) {
                DB::table('startup_trials')->where('id', $trial->id)->update(['off_at' => time()]);

                return;
            }
            if (time() - (int) $trial->off_at < self::LATE) {
                return;
            }
        }
        try {
            if (! $off) {
                // Asked first, so that a game that came up after all can save its world. After a minute it is ended.
                if ($trial->killed_at === null) {
                    Daemon::server($server)->power('stop');
                    DB::table('startup_trials')->where('id', $trial->id)->update(['killed_at' => time()]);
                } elseif (time() - (int) $trial->killed_at > 60 && Cache::add("startup:kill:$trial->id", 1, 30)) {
                    Daemon::server($server)->power('kill');
                }

                return;
            }
            $trial->was_on && app(SendsServerPower::class)->send($server, 'start');
        } catch (Throwable $trouble) {
            report($trouble);
            if ($passed < 600) {
                return;
            }
            DB::table('startup_trials')->where('id', $trial->id)->update(['was_on' => false]);
        }
        self::over($trial, $server, $trial->why === 'stopped' ? 'stopped' : 'back');
    }

    private static function over(object $trial, Server $server, string $result, ?int $took = null): void
    {
        DB::table('startup_trials')->where('id', $trial->id)->update(['phase' => 'over', 'result' => $result, 'took' => $took, 'ended_at' => time()]);
        // Only the last few are kept, for the page.
        $old = DB::table('startup_trials')->where('server_id', $server->id)->orderByDesc('id')->skip(5)->value('id');
        $old && DB::table('startup_trials')->where('server_id', $server->id)->where('id', '<=', $old)->delete();
        if (in_array($result, ['good', 'back'], true)) {
            $by = User::query()->find($trial->user_id);
            Hooked::tell("startup:trial-$result", $server, ['user' => (string) $trial->user]);
            Zrzur::event("trial_$result", $server, ['server' => $server->name, 'user' => (string) $trial->user], Words::page("/server/$server->uuidShort/start-command"));
            // Whoever still looks at the page sees it there.
            $by !== null && time() - (int) $trial->seen_at > 45 && Tell::person($by, $server, "trial_$result");
        }
        self::told((int) $trial->id, $result === 'good' ? 'done' : ($result === 'back' ? 'failed' : 'cancelled'));
    }

    private static function row(int $id): ?object
    {
        return DB::table('startup_trials')->where('id', $id)->first();
    }

    /** Straight from the node: the panel's own answer may be twenty seconds old. @return array{state: string, up: int}|null */
    public static function state(Server $server): ?array
    {
        try {
            $is = Daemon::server($server)->details();

            return ['state' => (string) ($is['state'] ?? 'offline'), 'up' => (int) ($is['utilization']['uptime'] ?? 0)];
        } catch (Throwable) {
            return null;
        }
    }

    /** To the overview of Bloxent (docs/shared.md there), and to whoever listens. */
    private static function told(int $id, string $state): void
    {
        rescue(static function () use ($id, $state): void {
            $trial = self::row($id);
            $server = Server::query()->find($trial?->server_id);
            $server && Event::dispatch('byteprint.job', [[
                'format' => 1, 'extension' => 'startup', 'job' => "trial-$id", 'server' => $server->uuid, 'title' => Words::say('trial', [], $server->user?->language), 'state' => $state,
                'progress' => $state === 'running' ? null : 100, 'started' => (int) $trial->asked_at, 'quiet' => 3600, 'cancel' => true,
            ]]);
        });
    }

    /**
     * For the page. The log only for those who may see the console.
     *
     * @return array<string, mixed>|null
     */
    public static function show(Place $place, User $user): ?array
    {
        $trial = DB::table('startup_trials')->where('server_id', $place->server->id)->orderByDesc('id')->first();
        if ($trial === null || ($trial->phase === 'over' && time() - (int) $trial->ended_at > 86400)) {
            return null;
        }
        $console = $user->can('websocket.connect', $place->server);

        return [
            'id' => (int) $trial->id, 'phase' => $trial->phase, 'result' => $trial->result, 'why' => $trial->why, 'user' => $trial->user, 'was_on' => (bool) $trial->was_on, 'minutes' => (int) $trial->minutes,
            'asked_at' => (int) $trial->asked_at, 'began_at' => self::int($trial->began_at), 'up_at' => self::int($trial->up_at), 'ended_at' => self::int($trial->ended_at), 'took' => self::int($trial->took),
            'said' => $console ? $trial->said : null, 'log' => $console ? $trial->log : null, 'closed' => ! $console && $trial->log !== null,
            'command' => $trial->result === 'back' ? $place->names->fill(Front::bare($trial->command)) : null, 'raw' => $trial->result === 'back' ? self::pieces($place, $trial->command) : null, 'now' => time(),
        ];
    }

    /** @return list<string>|null what was tried, to go on from there */
    private static function pieces(Place $place, string $command): ?array
    {
        $line = Line::read(Front::bare($command));

        return $line->family === $place->line->family && $line->before === $place->line->before && $line->after === $place->line->after ? array_map(fn (Piece $one): string => $one->raw, $place->pieces($line)) : null;
    }

    private static function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    /** Switched off or removed while a trial runs: nobody would bring the old command back any more, so it goes back now. */
    public static function leave(): void
    {
        foreach (DB::table('startup_trials')->where('phase', '!=', 'over')->get() as $trial) {
            rescue(static function () use ($trial): void {
                $server = Server::query()->find($trial->server_id);
                if ($server !== null && $trial->phase !== 'back') {
                    self::restore($trial, $server);
                }
                DB::table('startup_trials')->where('id', $trial->id)->update(['phase' => 'over', 'result' => 'state', 'ended_at' => time()]);
            });
        }
    }
}
