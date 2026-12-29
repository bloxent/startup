<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Database\Query\Builder;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/**
 * What our other extensions put before the command of a server, to the letter. It is theirs: it stays in front whatever is changed here, and it does not
 * count when a command is compared with that of the egg. Every other line of a shell is part of the command.
 */
final class Front
{
    /** The id of the extension => its name, and what it writes (Palworld\Door::PREFIX, Factorio\Job::PREFIX). */
    public const array KNOWN = [
        'factorio' => ['Factorio', '[ -f .factorio/job.sh ] && exec bash .factorio/job.sh; '],
        'palworld' => ['Palworld', '[ -f .palworld/door.sh ] && bash .palworld/door.sh; '],
    ];

    /** @return array{0: list<string>, 1: string} whose pieces stand in front, in their order, and the command behind them */
    public static function split(string $command): array
    {
        $ids = [];
        while (($id = array_find_key(self::KNOWN, fn (array $one): bool => str_starts_with($command, $one[1]))) !== null) {
            $ids[] = $id;
            $command = substr($command, strlen(self::KNOWN[$id][1]));
        }

        return [array_values(array_unique($ids)), $command];
    }

    public static function bare(string $command): string
    {
        return self::split($command)[1];
    }

    /** @param list<string> $ids */
    public static function text(array $ids): string
    {
        return implode('', array_map(fn (string $id): string => self::KNOWN[$id][1], $ids));
    }

    /** The command $to, with everything in front that stands before $now. */
    public static function keep(string $now, string $to): string
    {
        [$ids, $bare] = self::split($to);

        return self::text(array_values(array_unique([...self::split($now)[0], ...$ids]))).$bare;
    }

    /** on, off, or gone from this panel */
    public static function state(string $id): string
    {
        $all = app(ExtensionRepository::class);

        // One that only failed to load is still meant to be there.
        return $all->configuredEnabled()->has($id) ? 'on' : ($all->discovered()->has($id) ? 'off' : 'gone');
    }

    /** @return list<array{id: string, title: string, raw: string, state: string}> */
    public static function show(string $command): array
    {
        return array_map(fn (string $id): array => ['id' => $id, 'title' => self::KNOWN[$id][0], 'raw' => rtrim(self::KNOWN[$id][1], '; '), 'state' => self::state($id)], self::split($command)[0]);
    }

    /** Servers that run something else than their egg says, or where something was left behind. The query has servers and eggs. */
    public static function others(Builder $query): Builder
    {
        $texts = array_column(self::KNOWN, 1);
        $bare = fn (string $column): string => str_repeat('replace(', count($texts)).$column.str_repeat(", ?, '')", count($texts));

        return $query->whereNotNull('eggs.startup')->where(function (Builder $any) use ($texts, $bare): void {
            $any->whereRaw($bare('servers.startup').' != '.$bare('eggs.startup'), [...$texts, ...$texts]);
            foreach (self::KNOWN as $id => [, $text]) {
                self::state($id) === 'on' || $any->orWhere('servers.startup', 'like', '%'.addcslashes($text, '%_\\').'%');
            }
        });
    }
}
