<?php

// What every part of the tests needs: people, eggs, servers, a node that answers from a list, and a clock that can be turned.
declare(strict_types=1);

namespace Startup {
    /** The clock of the extension. A trial takes minutes; here they pass at once, and a slow computer does not count. */
    function time(): int
    {
        return $GLOBALS['began'] + $GLOBALS['later'];
    }
}

namespace {
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Http;
    use Illuminate\Support\Facades\Mail;
    use Illuminate\Support\Facades\Notification;
    use Illuminate\Support\Str;
    use Pterodactyl\Models\Server;
    use Pterodactyl\Models\User;
    use Startup\Refused;

    require __DIR__.'/base.php';
    Notification::fake();
    Mail::fake();

    [$began, $later] = [time(), 0];
    $node = (object) ['state' => 'offline', 'up' => 0, 'log' => [], 'files' => ['/' => ['server.jar', 'index.js', 'app.py']], 'dead' => false, 'signals' => [], 'asked' => 0, 'refuses' => false];
    Http::fake(function ($request) use ($node) {
        $node->asked++;
        if ($node->dead) {
            return Http::response('', 502);
        }
        $url = $request->url();
        if (str_ends_with($url, '/power')) {
            $node->signals[] = $request->data()['action'];

            return Http::response('', $node->refuses ? 500 : 202);
        }
        if (str_contains($url, '/logs')) {
            return Http::response(['data' => $node->log]);
        }
        if (str_contains($url, 'list-directory')) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $names = $node->files[$query['directory']] ?? null;

            return $names === null ? Http::response([], 404) : Http::response(array_map(fn (string $name): array => ['name' => $name, 'created' => '2026-01-01T00:00:00Z', 'modified' => '2026-01-01T00:00:00Z', 'mode' => '-rw-r--r--', 'mode_bits' => '644', 'size' => 1, 'directory' => false, 'file' => true, 'symlink' => false, 'mime' => 'x/y'], $names));
        }
        if (preg_match('~/api/servers/[0-9a-f-]{36}$~', $url) === 1) {
            return Http::response(['state' => $node->state, 'is_suspended' => false, 'utilization' => ['memory_bytes' => 1, 'cpu_absolute' => 0.5, 'disk_bytes' => 1, 'uptime' => $node->up, 'network' => ['rx_bytes' => 1, 'tx_bytes' => 1]]]);
        }

        return Http::response([]);
    });

    $asked = $wrong = 0;
    set_exception_handler(function (Throwable $trouble) use (&$asked): void {
        $here = collect($trouble->getTrace())->first(fn (array $step): bool => str_contains($step['file'] ?? '', '/tests/'));
        echo "STOPPED after $asked, at line ", $here['line'] ?? '?', ': ', $trouble::class, ' ', mb_substr($trouble->getMessage(), 0, 500), ' ', $trouble->getFile(), ':', $trouble->getLine(), "\n";
        exit(1);
    });
    $is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
        $asked++;
        if ($want !== $got) {
            $wrong++;
            echo "WRONG $what\n  want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n  got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
        }
    };
    $word = function (callable $do): ?string {
        try {
            $do();

            return null;
        } catch (Refused $no) {
            return $no->word;
        }
    };
    $person = function (string $name, bool $admin = false, string $language = 'en'): User {
        $user = new User;
        $user->forceFill(['uuid' => (string) Str::uuid(), 'username' => $name, 'email' => "$name@people.test", 'name_first' => $name, 'name_last' => 'x', 'password' => bcrypt('password'), 'language' => $language, 'root_admin' => $admin])->saveQuietly();

        return $user->fresh();
    };
    DB::table('locations')->insert(['id' => 1, 'short' => 'x', 'long' => 'x']);
    DB::table('nodes')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'public' => 1, 'name' => 'node', 'location_id' => 1, 'fqdn' => 'node.test', 'scheme' => 'http', 'behind_proxy' => 0, 'maintenance_mode' => 0, 'memory' => 1, 'memory_overallocate' => 0, 'disk' => 1, 'disk_overallocate' => 0, 'upload_size' => 100, 'daemon_token_id' => Str::random(16), 'daemon_token' => encrypt(Str::random(64)), 'daemonListen' => 8080, 'daemonSFTP' => 2022, 'daemonBase' => '/x']);
    DB::table('nests')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'author' => 'a@b.test', 'name' => 'n']);
    $egg = function (int $id, string $name, string $startup, array $images, array $variables = []): void {
        DB::table('eggs')->insert(['id' => $id, 'uuid' => (string) Str::uuid(), 'nest_id' => 1, 'author' => 'a@b.test', 'name' => $name, 'features' => null, 'docker_images' => json_encode($images), 'startup' => $startup, 'config_files' => '{}', 'config_startup' => '{}', 'config_stop' => 'stop', 'script_is_privileged' => 1, 'script_entry' => 'x', 'script_container' => 'x', 'script_install' => 'echo $INSTALL_TOKEN', 'force_outgoing_ip' => 0]);
        foreach ($variables as $env => [$default, $see, $edit, $rules]) {
            DB::table('egg_variables')->insert(['egg_id' => $id, 'name' => ucfirst(strtolower($env)), 'description' => '', 'env_variable' => $env, 'default_value' => $default, 'user_viewable' => $see, 'user_editable' => $edit, 'rules' => $rules, 'created_at' => now(), 'updated_at' => now()]);
        }
    };
    const JAVA = 'java -Xms128M -XX:MaxRAMPercentage=95.0 -jar {{SERVER_JARFILE}}';
    $images = ['Java 25' => 'ghcr.io/pterodactyl/yolks:java_25', 'Java 21' => 'ghcr.io/pterodactyl/yolks:java_21', 'Java 17' => 'ghcr.io/pterodactyl/yolks:java_17'];
    $egg(1, 'Paper', JAVA, $images, ['SERVER_JARFILE' => ['server.jar', 1, 1, 'required|regex:/^([\w\d._-]+)(\.jar)$/'], 'SECRET_KEY' => ['geheim-4711', 0, 0, 'nullable|string'], 'LEVEL' => ['3', 1, 1, 'required|integer'], 'MOTD' => ['Hi $(id)', 1, 1, 'nullable|string']]);
    $egg(2, 'Node', 'if [[ -d .git ]]; then git pull; fi; /usr/local/bin/node /home/container/{{JS_FILE}}', ['Node 22' => 'ghcr.io/ptero-eggs/yolks:nodejs_22'], ['JS_FILE' => ['index.js', 1, 1, 'required|string']]);
    $egg(3, 'Rust', './RustDedicated -batchmode +server.port {{SERVER_PORT}} +server.identity "rust" +server.hostname \"{{HOSTNAME}}\" +rcon.password \"{{RCON_PASS}}\" +server.saveinterval {{SAVEINTERVAL}}', ['Rust' => 'ghcr.io/ptero-eggs/games:rust'], ['HOSTNAME' => ['A Server', 1, 1, 'required|string'], 'RCON_PASS' => ['pw-hidden', 0, 0, 'required'], 'SAVEINTERVAL' => ['60', 1, 1, 'required|integer']]);
    $server = function (string $name, User $owner, int $egg = 1, int $memory = 4096): Server {
        static $port = 30000;
        $allocation = DB::table('allocations')->insertGetId(['node_id' => 1, 'ip' => '1.1.1.1', 'port' => ++$port]);
        $of = DB::table('eggs')->find($egg);
        $new = new Server;
        $new->forceFill(['uuid' => $id = (string) Str::uuid(), 'uuidShort' => substr($id, 0, 8), 'name' => $name, 'description' => '', 'owner_id' => $owner->id, 'node_id' => 1, 'allocation_id' => $allocation, 'egg_id' => $egg, 'memory' => $memory, 'swap' => 0, 'disk' => 1, 'io' => 500, 'cpu' => 0, 'startup' => $of->startup, 'image' => array_values(json_decode($of->docker_images, true))[0], 'allocation_limit' => 5, 'database_limit' => 5, 'backup_limit' => 5, 'skip_scripts' => 0, 'oom_disabled' => 1, 'status' => null, 'installed_at' => now()]);
        Server::withoutEvents(fn () => $new->save());
        DB::table('allocations')->where('id', $allocation)->update(['server_id' => $new->id]);

        return $new->fresh();
    };
    $guest = function (Server $server, User $user, array $rights): void {
        DB::table('subusers')->updateOrInsert(['server_id' => $server->id, 'user_id' => $user->id], ['permissions' => json_encode($rights), 'created_at' => now(), 'updated_at' => now()]);
    };
    // Startup starts closed; most parts are about what people may do once it is open.
    $opened = function (array $rules = [], int $egg = 0): void {
        Startup\Rules::save($egg, $rules + ['open' => true]);
    };
    $end = function () use (&$asked, &$wrong): never {
        echo basename($GLOBALS['argv'][0], '.php').": $asked asked, $wrong wrong\n";
        exit($wrong ? 1 : 0);
    };
}
