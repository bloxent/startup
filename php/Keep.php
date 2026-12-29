<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pterodactyl\Contracts\Servers\UpdatesServerDockerImage;
use Pterodactyl\Contracts\Servers\UpdatesServerStartup;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Writes a command into the panel, always the panel's own way: other extensions around that way are asked, and Wings gets it as ever. */
final class Keep
{
    /** While we write: the panel tells everybody about a changed server, us too. */
    public static bool $writing = false;

    /** One after the other for one server, also for other extensions that ask before they begin (docs/shared.md of Bloxent). */
    public static function alone(Server $server, callable $work): mixed
    {
        try {
            return Cache::lock("byteprint:working:$server->uuid", 20)->block(8, $work);
        } catch (LockTimeoutException) {
            throw new Refused('busy');
        }
    }

    /** Why nobody can change a server now. Null: they can. */
    public static function busy(Server $server): ?Refused
    {
        if ($server->status !== null || $server->transfer()->exists()) {
            return new Refused('state');
        }
        $trial = Trial::on($server->id);
        if ($trial !== null) {
            return new Refused('trial_on', ['user' => $trial->user]);
        }
        // Apps and Tools for Factorio put a line of their own there for a moment and take it back.
        // Is that extension gone, nobody takes it back any more, and it must be possible to put it right here.
        foreach (['apps' => ['Apps', 'appsx-done:'], 'factorio' => Front::KNOWN['factorio']] as $id => [$title, $text]) {
            if (str_contains((string) $server->startup, $text) && Front::state($id) === 'on') {
                return new Refused('working', ['title' => $title]);
            }
        }
        foreach (Event::dispatch('byteprint.working', [$server, 'startup']) ?? [] as $all) {
            foreach (is_array($all) ? $all : [] as $one) {
                if (is_array($one) && ($one['extension'] ?? 'startup') !== 'startup') {
                    return new Refused('working', ['title' => (string) ($one['title'] ?? $one['extension'])]);
                }
            }
        }

        return null;
    }

    /**
     * @param  string  $command  with the names of own variables
     * @param  string  $what  the word for the record: saved, trial, back, original
     * @param  array<string, mixed>  $facts
     */
    public static function put(Server $server, ?User $by, string $command, ?string $image, string $what, array $facts = []): void
    {
        DB::transaction(function () use ($server, $by, $command, $image, $what, $facts): void {
            $now = Server::query()->lockForUpdate()->findOrFail($server->id);
            $place = new Place($now);
            // What was there before the first change of ours is kept too: that is the way back.
            if (! DB::table('startup_history')->where(['server_id' => $now->id, 'what' => 'first'])->exists()) {
                History::add($now, null, 'first', $place->command, $now->image);
            }
            $written = $place->written($command);
            self::write($now, $written, $image);
            self::row($now->id, ['template' => $command === $written ? null : $command, 'written' => $written, 'original' => $place->original]);
            History::add($now, $by, $what, $command, $image ?? $now->image, $facts);
        });
        // The command itself is not told to anybody: it may hold a password somebody wrote there.
        $entry = Activity::event("server:start-command.$what")->subject($server);
        ($by === null ? $entry->anonymous() : $entry->actor($by))->log();
        in_array($what, ['saved', 'trial', 'back', 'original'], true) && Hooked::tell("startup:$what", $server, $by === null ? [] : ['user' => $by->username]);
        // A trial is told when it is over, with how it ended.
        in_array($what, ['saved', 'original'], true) && Zrzur::event($what, $server, ['server' => $server->name, 'user' => (string) $by?->username], Words::page("/server/$server->uuidShort/start-command"));
        $server->refresh();
    }

    public static function write(Server $server, string $written, ?string $image): void
    {
        self::$writing = true;
        try {
            if ($written !== $server->startup) {
                $server = app(UpdatesServerStartup::class)->update($server, ['startup' => $written, 'skip_scripts' => (bool) $server->skip_scripts, 'environment' => []], User::USER_LEVEL_ADMIN);
            }
            if ($image !== null && $image !== $server->image) {
                app(UpdatesServerDockerImage::class)->update($server, $image);
            }
        } finally {
            self::$writing = false;
        }
    }

    /** @param array<string, mixed> $values */
    public static function row(int $server, array $values): void
    {
        DB::table('startup_servers')->updateOrInsert(['server_id' => $server], $values);
    }

    /**
     * A value of an own variable was changed: the command that uses it is written again.
     */
    public static function again(Server $server, string $command): void
    {
        $place = new Place($server->refresh());
        $written = $place->written($command);
        self::write($server, $written, null);
        self::row($server->id, ['template' => $command === $written ? null : $command, 'written' => $written, 'original' => $place->original]);
    }
}
