<?php

declare(strict_types=1);

namespace Startup;

/**
 * A start command, cut into its words as a shell would do it, without running or changing anything. Only one part of it is the program with its
 * arguments: `before` and `after` are everything around that (loops, "cd", "if"), kept to the letter. What cannot be cut for certain is not cut.
 */
final readonly class Line
{
    /** The program that says which game or language it is. The name of the file, whatever folder it is in. */
    private const array PROGRAMS = [
        'java' => '/^java$/', 'node' => '/^(?:node|nodejs|ts-node|bun)$/', 'python' => '/^python(?:\d(?:\.\d+)?)?$/', 'rust' => '/^RustDedicated$/',
        'source' => '/^(?:srcds_run(?:_64)?|srcds_linux(?:64)?|cs2(?:\.sh)?)$/', 'ark' => '/^(?:ShooterGameServer|ArkAscendedServer\.exe)$/',
        'valheim' => '/^valheim_server(?:\.x86_64)?$/', 'palworld' => '/^PalServer(?:\.sh|-Linux-(?:Shipping|Test))$/', 'terraria' => '/^TerrariaServer(?:\.bin\.x86(?:_64)?|\.exe)?$/',
    ];

    /** Words that may stand in front of a program and are no program themselves. */
    private const array AHEAD = ['exec', 'env', 'nohup', 'then', 'else', 'do', 'time', '{', '!'];

    /** Programs that only name another one, for example to copy it. */
    private const array ASIDE = ['echo', 'printf', 'cd', 'cp', 'mv', 'rm', 'ln', 'ls', 'cat', 'chmod', 'chown', 'export', 'test', '[', '[[', 'if', 'elif', 'while', 'until', 'for', 'case', 'trap', 'mkdir', 'which', 'command', 'kill', 'pkill', 'wait', 'sleep', 'grep', 'sed', 'curl', 'wget', 'git', 'tar', 'unzip', 'npm', 'pip', 'pip3', 'yarn'];

    /**
     * @param  list<string>  $words  the program first, to the letter
     * @param  string|null  $family  null: closed, nothing of it can be told apart
     */
    private function __construct(public string $before, public array $words, public string $after, public ?string $family) {}

    public static function read(string $command): self
    {
        $closed = new self($command, [], '', null);
        $parts = self::parts($command);
        if ($parts === null) {
            return $closed;
        }
        $found = null;
        foreach ($parts as $part) {
            if ($part === [] || in_array($part[0][0], self::ASIDE, true)) {
                continue;
            }
            foreach ($part as $at => [$word]) {
                $family = array_find_key(self::PROGRAMS, fn (string $is): bool => preg_match($is, basename(self::bare($word))) === 1);
                if ($family !== null) {
                    $found = [array_slice($part, $at), $family];
                    break;
                }
            }
        }
        if ($found === null && count($parts) === 1) {
            $at = 0;
            while (isset($parts[0][$at]) && (in_array($parts[0][$at][0], self::AHEAD, true) || preg_match('/^\w+=/', $parts[0][$at][0]) === 1)) {
                $at++;
            }
            $word = $parts[0][$at][0] ?? '';
            // An unknown program: its words can be told apart, nothing more is known about them.
            $found = $word === '' || in_array($word, self::ASIDE, true) || self::acts($word) ? null : [array_slice($parts[0], $at), 'other'];
        }
        if ($found === null) {
            return $closed;
        }
        [$words, $family] = $found;
        [$last, $place] = $words[count($words) - 1];

        return new self(substr($command, 0, $words[0][1]), array_column($words, 0), substr($command, $place + strlen($last)), $family);
    }

    /**
     * The words of a text that is one plain command.
     *
     * @return list<string>|null
     */
    public static function words(string $text): ?array
    {
        $parts = self::parts($text);

        return $parts === null || count($parts) > 1 ? null : array_column($parts[0] ?? [], 0);
    }

    /** @param list<string> $words */
    public function with(array $words): string
    {
        return $this->before.implode(' ', $words).$this->after;
    }

    /** The word without the signs around it: "x", 'x' and \"x\" are x. */
    public static function bare(string $word): string
    {
        return preg_match('/^(\\\\?["\'])(.*)\1$/s', $word, $in) === 1 ? $in[2] : $word;
    }

    /** Whether a word makes the shell do something: run a command, or reckon with a variable. Only putting in a variable does not count. */
    public static function acts(string $word): bool
    {
        return preg_match('/\$\(|`|\$\{(?!\w+\})|\$[^\w{]/', $word) === 1;
    }

    /**
     * The commands of a line, each as its words with their places. A redirection ends a command as far as we are concerned.
     *
     * @return list<list<array{0: string, 1: int}>>|null null when a sign that belongs in pairs stands alone
     */
    private static function parts(string $text): ?array
    {
        $all = [];
        $now = [];
        $over = false;
        $long = strlen($text);
        for ($at = 0; $at < $long;) {
            $sign = $text[$at];
            if ($sign === ' ' || $sign === "\t" || $sign === "\r") {
                $at++;
            } elseif (str_contains(";&|\n()", $sign)) {
                $now === [] || $all[] = $now;
                [$now, $over] = [[], false];
                $at++;
            } elseif ($sign === '<' || $sign === '>') {
                // "2>&1": the figure belongs to the sign.
                if (! $over && $now !== [] && ($last = $now[count($now) - 1]) && ctype_digit($last[0]) && $last[1] + strlen($last[0]) === $at) {
                    array_pop($now);
                }
                $over = true;
                $at += ($text[$at + 1] ?? '') === '&' ? 2 : 1;
            } elseif ($sign === '#') {
                return null;
            } else {
                $end = self::word($text, $at);
                if ($end === null) {
                    return null;
                }
                $over || $now[] = [substr($text, $at, $end - $at), $at];
                $at = $end;
            }
        }
        $now === [] || $all[] = $now;

        return $all;
    }

    /** Where the word that begins at $at ends. */
    private static function word(string $text, int $at): ?int
    {
        for ($long = strlen($text); $at < $long;) {
            // \"two words\": the image reads the command a second time, and only then the signs mean something.
            if (preg_match('/\G\\\\"[^"\\\\;&|<>()`\n#]*\\\\"/', $text, $said, 0, $at) === 1) {
                $at += strlen($said[0]);
                continue;
            }
            if (preg_match('/\G\{\{[^{}]*\}\}/', $text, $name, 0, $at) === 1) {
                $at += strlen($name[0]);
                continue;
            }
            if (str_contains(" \t\r\n;&|<>()", $text[$at])) {
                return $at;
            }
            $next = self::unit($text, $at);
            if ($next === null) {
                return null;
            }
            $at = $next;
        }

        return $at;
    }

    /** One sign, or everything between a pair. */
    private static function unit(string $text, int $at): ?int
    {
        $long = strlen($text);
        $two = substr($text, $at, 2);
        if ($text[$at] === '\\') {
            return $at + 2 <= $long ? $at + 2 : null;
        }
        if ($text[$at] === "'") {
            $end = strpos($text, "'", $at + 1);

            return $end === false ? null : $end + 1;
        }
        [$close, $skip] = match (true) {
            $text[$at] === '"' => ['"', 1], $text[$at] === '`' => ['`', 1], $two === '$(' => [')', 2], $two === '${' => ['}', 2], default => [null, 1],
        };
        if ($close === null) {
            return $at + 1;
        }
        for ($at += $skip; $at < $long;) {
            if ($text[$at] === $close) {
                return $at + 1;
            }
            if ($close === ')' && $text[$at] === '(') {
                // A group inside: walk to its end as if it were one of ours.
                $deep = self::unit(substr_replace($text, '$', $at, 0), $at);
                if ($deep === null) {
                    return null;
                }
                $at = $deep - 1;
                continue;
            }
            // Inside "…" a ' is only a sign.
            $next = $close === '"' && $text[$at] === "'" ? $at + 1 : self::unit($text, $at);
            if ($next === null) {
                return null;
            }
            $at = $next;
        }

        return null;
    }
}
