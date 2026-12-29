<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Throwable;

/** Variables a person made for a server, beside those of its egg. The values lie encrypted in the database. */
final class Own
{
    /** @return array<string, array{value: string, secret: bool, at: int}> */
    public static function of(Server $server): array
    {
        $all = [];
        foreach (DB::table('startup_variables')->where('server_id', $server->id)->orderBy('name')->get() as $row) {
            try {
                $all[$row->name] = ['value' => Crypt::decryptString($row->value), 'secret' => (bool) $row->secret, 'at' => (int) $row->at];
            } catch (Throwable $trouble) {
                // The key of the panel was changed. The server starts without it, as without every other secret of the panel.
                report($trouble);
            }
        }

        return $all;
    }

    /** Why a name cannot be taken on this server. Null: it can. */
    public static function barred(Server $server, string $name): ?string
    {
        if (! Safe::name($name)) {
            return 'name';
        }
        $server->loadMissing('egg');
        if ($server->egg?->variables()->where('env_variable', $name)->exists() || array_key_exists($name, (array) config('pterodactyl.environment_variables', []))) {
            return 'name_egg';
        }
        // What the install script or the egg's command read is theirs: a value of ours would be run there, in the script even as root.
        $reads = implode("\n", [(string) $server->egg?->copy_script_install, (string) $server->egg?->script_install, (string) $server->egg?->startup]);

        return preg_match('/(?<!\w)'.preg_quote($name, '/').'(?!\w)/', $reads) === 1 ? 'name_script' : null;
    }

    public static function put(Server $server, string $name, string $value, bool $secret): void
    {
        DB::table('startup_variables')->updateOrInsert(['server_id' => $server->id, 'name' => $name], ['value' => Crypt::encryptString($value), 'secret' => $secret, 'at' => time()]);
        StartupProvider::again($server->id);
    }

    public static function drop(Server $server, string $name): void
    {
        DB::table('startup_variables')->where(['server_id' => $server->id, 'name' => $name])->delete();
        StartupProvider::again($server->id);
    }
}
