<?php

declare(strict_types=1);

namespace Startup;

use Pterodactyl\Models\Server;
use Pterodactyl\Services\Servers\EnvironmentService;
use Throwable;

/** The panel's list of variables for a server, and ours behind it. Whatever the panel or another extension says about a name counts more. */
final class Environment extends EnvironmentService
{
    public function __construct(private readonly EnvironmentService $inner) {}

    public function setEnvironmentKey(string $key, callable $closure): void
    {
        $this->inner->setEnvironmentKey($key, $closure);
    }

    public function forServer(Server $server): array
    {
        $all = $this->inner->forServer($server);
        // While the install script runs, as root, nothing of ours is there.
        if (! $server->isInstalled() || $server->isSuspended()) {
            return $all;
        }
        try {
            foreach (Own::of($server) as $name => $own) {
                if (! array_key_exists($name, $all) && Own::barred($server, $name) === null) {
                    $all[$name] = $own['value'];
                }
            }
        } catch (Throwable $trouble) {
            // A server has to start also when something is wrong with us.
            report($trouble);
        }

        return $all;
    }
}
