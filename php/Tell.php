<?php

declare(strict_types=1);

namespace Startup;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** Tells a person how a trial ended that they are not looking at. */
final class Tell
{
    public static function person(User $user, Server $server, string $kind): void
    {
        try {
            $facts = ['server' => (string) $server->name];
            $url = Words::page("/server/$server->uuidShort/start-command");
            // Whoever has lost the server since then is told nothing about it.
            if (! $user->can('startup.read', $server) || Zrzur::person($user, $kind, $facts, $url)) {
                return;
            }
            $user->notify(new Letter($kind, Words::known($user->language), $facts, $url));
        } catch (Throwable $trouble) {
            report($trouble);
        }
    }
}
