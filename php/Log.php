<?php

declare(strict_types=1);

namespace Startup;

use Pterodactyl\Contracts\Servers\ReadsServerLogs;
use Pterodactyl\Models\Server;

/** What the console said when a server did not start, and what that means. */
final class Log
{
    /** The word for a sentence => what stands in the log. The first that fits. */
    private const array SAYS = [
        'flag' => '/Unrecognized (?:VM )?option|must be enabled via -XX:\+Unlock|Improperly specified VM option/i',
        'collectors' => '/Conflicting collector combinations|Multiple garbage collectors selected/i',
        'heap_first' => '/Initial heap size set to a larger value than the maximum/i',
        'heap' => '/Invalid (?:maximum|initial) heap size|Too small (?:maximum|initial) heap|Could not reserve enough space|insufficient memory for the Java Runtime/i',
        'java_old' => '/UnsupportedClassVersionError|has been compiled by a more recent version|requires (?:running the server with )?Java \d+|Unsupported Java detected/i',
        'jar' => '/Unable to access jarfile|Could not find or load main class|Invalid or corrupt jarfile|no main manifest attribute/i',
        'module' => '/Cannot find module|MODULE_NOT_FOUND|ModuleNotFoundError|No module named/i',
        'file' => "/can't open file|No such file or directory|cannot access|not found$/im",
        'eula' => '/You need to agree to the EULA/i',
        'port' => '/Address already in use|EADDRINUSE|FAILED TO BIND TO PORT|Failed to open socket|Couldn.t (?:allocate|bind)/i',
        'memory' => '/OutOfMemoryError|heap out of memory|Out of memory: true|Killed process/i',
        'argument' => '/is not a recognized option|bad option|unknown option|unrecognized arguments|UnrecognizedOptionException/i',
        'syntax' => '/syntax error|bad substitution|command not found|unexpected EOF/i',
        'image' => '/manifest unknown|pull access denied|No such image/i',
        'right' => '/Permission denied/i',
    ];

    public static function read(Server $server): string
    {
        $lines = app(ReadsServerLogs::class)->read($server);

        return self::clean($server, implode("\n", array_slice($lines, -80)));
    }

    /** Without colours, and without what must not be read here: hidden values of the egg and secret ones made here. */
    public static function clean(Server $server, string $text): string
    {
        $text = mb_scrub($text);
        $text = (string) preg_replace('/\e\[[0-9;?]*[ -\/]*[@-~]|\e\][^\x07]*(?:\x07|\e\\\\)|\e./', '', $text);
        $text = (string) preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r", "\n", $text));
        $secrets = [];
        foreach (Names::of($server)->all as $one) {
            if (! $one['visible'] && strlen((string) $one['value']) >= 3) {
                $secrets[] = (string) $one['value'];
            }
        }
        // The longest first: one may stand inside another.
        usort($secrets, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return mb_substr(str_replace($secrets, '[hidden]', $text), -12000);
    }

    public static function says(string $log): ?string
    {
        return array_find_key(self::SAYS, fn (string $is): bool => preg_match($is, $log) === 1);
    }

    /** @return list<string> */
    public static function words(): array
    {
        return array_keys(self::SAYS);
    }
}
