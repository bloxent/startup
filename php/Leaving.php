<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Server;

/**
 * What becomes of the servers when Startup is switched off or removed. The panel's own row always has a command that works without us, because the
 * values of own variables were written into it. Only a trial that is running has to be ended.
 */
final class Leaving
{
    public static function off(): void
    {
        Trial::leave();
    }

    public static function gone(): void
    {
        rescue(self::off(...));
        if (rescue(static fn (): bool => Options::get('removed') === 'original', false)) {
            DB::table('startup_servers')->join('servers', 'servers.id', '=', 'startup_servers.server_id')->join('eggs', 'eggs.id', '=', 'servers.egg_id')
                ->whereNotNull('eggs.startup')->whereNotNull('startup_servers.written')->orderBy('servers.id')->get(['servers.id', 'servers.startup as now', 'startup_servers.written', 'eggs.startup'])
                // What our other extensions put in front stays there, and so does a command somebody wrote by hand.
                ->filter(static fn (object $one): bool => Front::bare((string) $one->now) === Front::bare((string) $one->written))
                ->each(static fn (object $one) => rescue(static fn () => Keep::write(Server::query()->findOrFail($one->id), Front::keep((string) $one->now, (string) $one->startup), null)));
        }
        foreach (['trials', 'history', 'variables', 'presets', 'rules', 'servers', 'options'] as $table) {
            Schema::dropIfExists("startup_$table");
        }
        DB::table('migrations')->where('migration', '2026_12_28_210000_create_startup_tables')->delete();
        Options::forget();
    }
}
