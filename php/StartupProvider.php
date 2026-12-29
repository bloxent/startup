<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\Extensions\ExtensionDisabled;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Events\Extensions\ExtensionRemoving;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Servers\EnvironmentService;

final class StartupProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // What the activity log says. The panel reads its own words from files, so ours are files beside them.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // Own variables go to the node with the panel's.
        $this->app->extend(EnvironmentService::class, static fn (EnvironmentService $inner): EnvironmentService => new Environment($inner));
        $this->registerSchedule(static function (Schedule $schedule): void {
            // Without a trial nothing runs.
            $schedule->call(Trial::minute(...))->name('startup:trials')->everyMinute()->withoutOverlapping(5)->when(Trial::waits(...));
            $schedule->call(static fn () => DB::table('startup_history')->where('what', '!=', 'first')->where('at', '<', time() - 86400 * (int) Options::get('keep'))->delete())->name('startup:old')->daily();
        });

        // Somebody else wrote another command: an administrator in the panel, or an extension by the panel's own way.
        Server::updated(static function (Server $server): void {
            if (Keep::$writing || ! $server->wasChanged('startup') && ! $server->wasChanged('image')) {
                return;
            }
            rescue(static function () use ($server): void {
                $before = $server->getPrevious();
                // Another extension put its piece in front, or took it away. The command is the same.
                if (! $server->wasChanged('image') && isset($before['startup']) && Front::bare((string) $before['startup']) === Front::bare((string) $server->startup)) {
                    return;
                }
                // Only for servers that have a record: the others were never changed here.
                if (DB::table('startup_history')->where('server_id', $server->id)->exists()) {
                    $by = auth()->user();
                    History::add($server, $by instanceof User ? $by : null, $server->wasChanged('startup') ? 'outside' : 'image', (string) $server->startup, $server->image, ['before' => $before['image'] ?? null]);
                }
            });
        });
        ServerVariable::saved(static fn (ServerVariable $one) => rescue(static fn () => self::again((int) $one->server_id)));
        Server::deleted(static fn (Server $server) => rescue(static function () use ($server): void {
            foreach (['servers', 'variables', 'history', 'trials'] as $table) {
                DB::table("startup_$table")->where('server_id', $server->id)->delete();
            }
        }));
        User::deleted(static fn (User $user) => rescue(static fn () => DB::table('startup_presets')->where('user_id', $user->id)->delete()));

        // The menu, the panel's own page and the console know at once what there is to say; the node is not asked for it.
        Along::with('startup', self::said(...));

        $this->neighbours();
        $this->leave();
    }

    /** @return array{bad: int, trial: string|null}|null */
    public static function said(User $user, Server $server): ?array
    {
        if (! $user->can('startup.read', $server) || ! Allowed::open($server)) {
            return null;
        }
        $trial = DB::table('startup_trials')->where('server_id', $server->id)->orderByDesc('id')->first(['phase', 'result', 'ended_at']);
        // Looked at once a minute for the same command, image and memory: this is asked with every page of a server. The rules do not count, they change nothing about what is wrong.
        $bad = Cache::remember(self::key($server->id).sha1("$server->startup|$server->image|$server->memory|$server->egg_id"), 60, static function () use ($server): int {
            $place = new Place($server);

            return count(array_filter(Checks::run($place, array_map(static fn (Piece $one): string => $one->raw, $place->pieces)), static fn (array $one): bool => $one['level'] === 'bad'));
        });

        return ['bad' => $bad, 'trial' => match (true) {
            $trial === null => null, $trial->phase !== 'over' => 'runs', $trial->result === 'back' && time() - (int) $trial->ended_at < 3600 => 'back', default => null,
        }];
    }

    /** Another one after each change of a variable of the server, so that what was found before does not count any more. */
    private static function key(int $server): string
    {
        return "startup:bad:$server:".Cache::get("startup:turn:$server", 0).':';
    }

    public static function again(int $server): void
    {
        Cache::put("startup:turn:$server", hrtime(true), 120);
    }

    /** What our other extensions ask and hear. None of them has to be there. */
    private function neighbours(): void
    {
        Hooked::offer(static function (object $offers): void {
            foreach (['saved', 'trial', 'original', 'back', 'trial-good', 'trial-back'] as $kind) {
                $texts = collect(Words::LANGUAGES)->mapWithKeys(fn (string $one): array => [$one => Words::say("hooks.$kind", [], $one)])->all();
                $offers->add('startup', $kind, $texts, $kind === 'back' ? [] : ['user' => 'maya'], true);
            }
        });
        Event::listen('planner.entries', static function (object $entries): void {
            foreach (DB::table('startup_trials')->where('phase', '!=', 'over')->whereNotNull('began_at')->whereRaw('began_at + minutes * 60 between ? and ?', [$entries->from(), $entries->to() - 1])
                ->when($entries->servers() !== null, fn ($query) => $query->whereIn('server_id', $entries->servers()))->limit(500)->get() as $trial) {
                $entries->add('startup', "trial-$trial->id", (int) $trial->server_id, Words::say('planned'), (int) $trial->began_at + 60 * (int) $trial->minutes, right: 'startup.read');
            }
        });
        // docs/shared.md of Bloxent: who is at work on a server, and how to stop it.
        Event::listen('byteprint.working', static function (Server $server, string $asker): array {
            $trial = $asker === 'startup' ? null : Trial::on($server->id);

            return $trial === null ? [] : [['extension' => 'startup', 'title' => Words::say('trial'), 'since' => (int) $trial->asked_at, 'job' => "trial-$trial->id"]];
        });
        Event::listen('byteprint.cancel', static function (string $extension, string $job, User $user): ?bool {
            if ($extension !== 'startup' || preg_match('/^trial-(\d+)$/D', $job, $is) !== 1) {
                return null;
            }
            $trial = DB::table('startup_trials')->where('id', (int) $is[1])->where('phase', '!=', 'over')->first();
            $server = Server::query()->find($trial?->server_id);
            if ($server === null || ! Trial::ends(new Place($server), $user) || ! $user->can($trial->was_on ? 'control.restart' : 'control.stop', $server)) {
                return false;
            }
            Trial::cancel($server);

            return true;
        });
    }

    /** Switched off, or removed. When the panel says "removed" our files are gone already: everything that clears up is read before. */
    private function leave(): void
    {
        Event::listen(static function (ExtensionDisabled $disabled): void {
            $disabled->manifest->id === 'startup' && rescue(Leaving::off(...));
        });
        $folder = $this->extensionPath('php');
        Event::listen(static function (ExtensionRemoving $removing) use ($folder): void {
            if ($removing->manifest->id === 'startup') {
                foreach (glob("$folder/*.php") ?: [] as $file) {
                    $class = __NAMESPACE__.'\\'.basename($file, '.php');
                    class_exists($class) || trait_exists($class);
                }
            }
        });
        Event::listen(static function (ExtensionRemoved $removed): void {
            $removed->identifier === 'startup' && Leaving::gone();
        });
    }
}
