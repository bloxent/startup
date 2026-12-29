<?php

declare(strict_types=1);

namespace Startup;

/**
 * What is wrong with a command, or could be, before it is started. "bad": it will not start, or not work. "look": it starts, but not as somebody would
 * expect. Each says to which pieces it belongs, and where there is one clear way to repair it, how the pieces are after that.
 */
final class Checks
{
    /** @var list<array{level: string, word: string, facts: array<string, string|int>, at: list<int>, fix: list<string>|null}> */
    private array $found = [];

    /** @param list<Piece> $all */
    private function __construct(private readonly Place $place, private readonly array $all, private readonly ?int $java) {}

    /**
     * @param  list<string>  $raws
     * @param  (callable(string): ?bool)|null  $has  whether a file is there; null when that is not known
     * @return list<array{level: string, word: string, facts: array<string, string|int>, at: list<int>, fix: list<string>|null}>
     */
    public static function run(Place $place, array $raws, ?string $image = null, ?callable $has = null): array
    {
        $family = $place->line->family;
        if ($family === null) {
            return [];
        }
        $image ??= (string) $place->server->image;
        $checks = new self($place, Piece::all($family, Line::words(implode(' ', $raws)) ?? [], $place->names), $family === 'java' ? Place::java($image, $place->label($image)) : null);
        $checks->names();
        $checks->values();
        $checks->twice();
        $family === 'java' && $checks->java();
        $family === 'node' && $checks->node();
        $has !== null && $checks->files($has);

        return $checks->found;
    }

    /**
     * @param  list<int>  $at
     * @param  list<string>|null  $fix
     * @param  array<string, string|int>  $facts
     */
    private function say(string $level, string $word, array $at, array $facts = [], ?array $fix = null): void
    {
        $this->found[] = compact('level', 'word', 'facts', 'at', 'fix');
    }

    /**
     * The pieces, some taken out and some put in the place of another.
     *
     * @param  array<int, string|null>  $change
     * @return list<string>
     */
    private function changed(array $change, ?string $first = null): array
    {
        $raws = array_map(fn (Piece $one): string => $one->raw, $this->all);

        return array_values(array_filter([$first, ...array_replace($raws, $change)], fn (?string $one): bool => $one !== null));
    }

    private function value(Piece $piece): string
    {
        return $this->place->names->fill((string) $piece->value, true);
    }

    /** @return array<int, Piece> */
    private function are(string ...$ids): array
    {
        return array_filter($this->all, fn (Piece $one): bool => in_array($one->id, $ids, true) && $one->on);
    }

    private function names(): void
    {
        $where = $this->all;
        foreach ($where as $at => $piece) {
            foreach (Names::in($piece->raw) as $name) {
                if (! $this->place->names->known($name)) {
                    // Inside work of the shell a name may be made there.
                    $piece->acts || $this->say('bad', 'name_unknown', [$at], ['name' => $name]);
                } elseif ($piece->id !== 'variable' && ! $piece->acts && ($this->place->names->all[$name]['value'] ?? '?') === '' && Line::bare($piece->raw) === $piece->raw) {
                    $this->say($piece->zone === 'main' ? 'bad' : 'look', 'name_empty', [$at], ['name' => $name]);
                }
            }
            if (preg_match('/\{\{\s+\w+\s*\}\}|\{\{\w+\s+\}\}/', $piece->raw) === 1) {
                $this->say('bad', 'name_spaces', [$at]);
            }
        }
    }

    private function values(): void
    {
        $ports = null;
        foreach ($this->all as $at => $piece) {
            $type = (string) (Catalogue::piece($piece->id)[2] ?? '');
            if ($type === '' || $piece->acts) {
                continue;
            }
            if ($piece->value === null) {
                $this->say('bad', 'no_value', [$at], ['piece' => $piece->raw]);
                continue;
            }
            $value = $this->value($piece);
            [$kind, $least, $most] = explode(':', $type) + ['', '', ''];
            if ($kind === 'int' && preg_match('/^\d+$/D', $value) === 1 && ((int) $value < (int) $least || (int) $value > (int) $most)) {
                $this->say('bad', 'range', [$at], ['least' => (int) $least, 'most' => (int) $most]);
            }
            if ($piece->id === 'java.xss' && (self::mib($value) ?? 1) < 0.25) {
                $this->say('bad', 'range', [$at], ['least' => '256K', 'most' => '1024M']);
            }
            if ($kind === 'mem' && $value !== '' && self::mib($value) === null) {
                $this->say('bad', 'size_written', [$at], ['value' => $piece->hidden ? '' : $value]);
            }
            if ($kind === 'port' && ctype_digit($value) && ! $piece->hidden) {
                $ports ??= $this->place->server->allocations()->pluck('port')->map(intval(...))->all();
                in_array((int) $value, $ports, true) || $this->say('look', 'port', [$at], ['port' => $value]);
            }
        }
    }

    private function twice(): void
    {
        $by = [];
        foreach ($this->all as $at => $piece) {
            if (Catalogue::piece($piece->id) !== null && ! in_array($piece->id, ['java.property', 'java.jmx', 'java.agent', 'node.require', 'node.require_short', 'node.import', 'source.cfg', 'python.option', 'python.warn', 'java.argfile'], true)) {
                $by[$piece->id][] = $at;
            }
        }
        foreach ($by as $places) {
            if (count($places) > 1) {
                $last = array_pop($places);
                $free = array_all($places, fn (int $at): bool => ! $this->all[$at]->hidden && ! $this->all[$at]->acts);
                $this->say('look', $this->all[$last]->raw === $this->all[$places[0]]->raw ? 'twice' : 'twice_other', [...$places, $last], ['piece' => $this->place->names->fill($this->all[$last]->raw)], $free ? $this->changed(array_fill_keys($places, null)) : null);
            }
        }
    }

    /** "4G" in MiB. Null: Java does not read it. */
    public static function mib(string $size): ?float
    {
        if (preg_match('/^(\d+)([kKmMgGtT]?)$/D', $size, $part) !== 1) {
            return null;
        }

        return (float) $part[1] * ['' => 1 / 1048576, 'k' => 1 / 1024, 'm' => 1, 'g' => 1024, 't' => 1048576][strtolower($part[2])];
    }

    private function java(): void
    {
        $limit = (int) $this->place->server->memory;
        $last = function (string $id): ?array {
            $all = $this->are($id);

            return $all === [] ? null : [array_key_last($all), end($all)];
        };
        $size = fn (?array $one): ?float => $one === null ? null : self::mib($this->value($one[1]));
        [$most, $least, $percent, $begin] = [$last('java.xmx'), $last('java.xms'), $last('java.max_percent'), $last('java.start_percent')];
        [$heap, $first] = [$size($most), $size($least)];
        $share = $percent === null ? null : (float) $this->value($percent[1]);
        $good = Presets::heap($limit);
        $blind = $this->java !== null && $this->java < Presets::SEES_LIMIT;
        if ($heap !== null) {
            if ($heap < 2) {
                $this->say('bad', 'heap_none', [$most[0]], ['value' => $this->value($most[1])], $limit > 0 ? $this->changed([$most[0] => "-Xmx{$good}M"]) : null);
            } elseif ($limit > 0 && $heap > $limit) {
                $this->say('bad', 'heap_over', [$most[0]], ['heap' => (int) $heap, 'limit' => $limit], $this->changed([$most[0] => "-Xmx{$good}M"] + ($first !== null && $first > $good ? [$least[0] => "-Xms{$good}M"] : [])));
            } elseif ($limit > 0 && $heap > $limit * 0.95) {
                $this->say('look', 'heap_tight', [$most[0]], ['heap' => (int) $heap, 'limit' => $limit], $this->changed([$most[0] => "-Xmx{$good}M"] + ($first !== null && $first > $good ? [$least[0] => "-Xms{$good}M"] : [])));
            }
            if ($percent !== null) {
                $this->say('look', 'heap_both', [$most[0], $percent[0]], ['piece' => $percent[1]->raw], $percent[1]->hidden ? null : $this->changed([$percent[0] => null]));
            }
            if ($first !== null && $first > $heap) {
                $this->say('bad', 'heap_first', [$least[0], $most[0]], ['first' => (int) $first, 'heap' => (int) $heap], $this->changed([$least[0] => '-Xms'.$most[1]->value]));
            }
        } elseif ($share !== null) {
            $limit <= 0 && $this->say('look', 'percent_free', [$percent[0]]);
            if ($limit > 0 && $blind) {
                $this->say('look', 'percent_blind', [$percent[0]], ['java' => $this->java], $percent[1]->hidden ? null : $this->changed([$percent[0] => "-Xmx{$good}M"] + ($begin === null ? [] : [$begin[0] => null])));
            }
            if ($share > 95) {
                $this->say('look', 'percent_tight', [$percent[0]], ['percent' => $this->value($percent[1])], $this->changed([$percent[0] => '-XX:MaxRAMPercentage=95.0']));
            }
            if ($begin !== null && (float) $this->value($begin[1]) > $share) {
                $this->say('look', 'percent_first', [$begin[0], $percent[0]], [], $this->changed([$begin[0] => "-XX:InitialRAMPercentage={$percent[1]->value}"]));
            }
            if ($first !== null && $limit > 0 && $first > Place::room($limit) * $share / 100) {
                $this->say('bad', 'heap_first', [$least[0], $percent[0]], ['first' => (int) $first, 'heap' => (int) (Place::room($limit) * $share / 100)], $this->changed([$least[0] => null]));
            }
        } elseif (! array_any($this->all, fn (Piece $one): bool => $one->zone === 'vm' && in_array($one->id, ['variable', 'java.own_flags', 'shell'], true))) {
            $this->say('look', 'heap_unsaid', [], [], $limit > 0 ? $this->changed([], $blind ? "-Xmx{$good}M" : '-XX:MaxRAMPercentage=95.0') : null);
        }

        $collectors = array_keys(array_filter($this->all, fn (Piece $one): bool => $one->on && (Catalogue::piece($one->id)['kind'] ?? '') === 'gc'));
        if (count(array_unique(array_map(fn (int $at): string => $this->all[$at]->id, $collectors))) > 1) {
            $this->say('bad', 'collectors', $collectors, ['pieces' => implode(', ', array_map(fn (int $at): string => $this->all[$at]->raw, $collectors))], $this->changed(array_fill_keys(array_slice($collectors, 1), null)));
        }
        $this->versions();

        $main = array_find_key($this->all, fn (Piece $one): bool => $one->zone === 'main');
        if ($main === null) {
            $this->say('bad', 'no_jar', []);
        } else {
            foreach ($this->all as $at => $piece) {
                if ($at > $main && preg_match('/^-(?:X[a-zX]|D\w)/', $piece->raw) === 1) {
                    $raws = array_map(fn (Piece $one): string => $one->raw, $this->all);
                    unset($raws[$at]);
                    array_splice($raws, $main, 0, [$piece->raw]);
                    $this->say('look', 'behind_jar', [$at], ['piece' => $piece->raw], $piece->hidden ? null : array_values($raws));
                }
            }
        }
        $zgc = array_key_first($this->are('java.zgc'));
        if ($zgc !== null && $limit > 0 && $limit < Presets::ZGC_FROM) {
            $this->say('look', 'zgc_small', [$zgc], ['limit' => $limit, 'from' => Presets::ZGC_FROM]);
        }
    }

    private function versions(): void
    {
        if ($this->are('java.ignore') !== []) {
            return;
        }
        $unlock = array_key_first($this->are('java.unlock'));
        $locked = [];
        foreach ($this->all as $at => $piece) {
            $is = Catalogue::piece($piece->id);
            if ($is === null || $is[3] !== 'vm') {
                continue;
            }
            $lock = $is['lock'] ?? false;
            if ($lock === true || (is_int($lock) && $this->java !== null && $this->java < $lock)) {
                $locked[] = $at;
            }
            if ($this->java === null) {
                continue;
            }
            $say = ['piece' => $piece->raw, 'java' => $this->java];
            $out = $piece->hidden ? null : $this->changed([$at => null]);
            match (true) {
                isset($is['from']) && $this->java < $is['from'] => $this->say('bad', 'java_young', [$at], $say + ['from' => $is['from']], $out),
                isset($is['gone']) && $this->java >= $is['gone'] => $this->say('bad', 'java_gone', [$at], $say, $out),
                isset($is['idle']) && $this->java >= $is['idle'] => $this->say('look', 'java_idle', [$at], $say, $out),
                default => null,
            };
        }
        if ($locked !== [] && ($unlock === null || $unlock > $locked[0])) {
            $this->say('bad', $unlock === null ? 'locked' : 'locked_late', $locked, ['piece' => $this->all[$locked[0]]->raw], $this->changed($unlock === null ? [] : [$unlock => null], '-XX:+UnlockExperimentalVMOptions'));
        }
    }

    private function node(): void
    {
        $limit = (int) $this->place->server->memory;
        foreach ($this->are('node.memory') as $at => $piece) {
            $heap = $this->value($piece);
            if ($limit > 0 && ctype_digit($heap) && (int) $heap > $limit) {
                $this->say('bad', 'heap_over', [$at], ['heap' => (int) $heap, 'limit' => $limit], $this->changed([$at => '--max-old-space-size='.Presets::heap($limit)]));
            }
        }
        array_any($this->all, fn (Piece $one): bool => in_array($one->id, ['main', 'shell', 'variable', 'node.eval'], true)) || $this->say('bad', 'no_file', []);
    }

    /** @param callable(string): ?bool $has */
    private function files(callable $has): void
    {
        foreach ($this->all as $at => $piece) {
            if ($piece->hidden || $piece->acts || ! ($piece->id === 'main' || str_starts_with((string) (Catalogue::piece($piece->id)[2] ?? ''), 'file'))) {
                continue;
            }
            // The configs of Source games lie in the folder of the game, whose name differs.
            $path = preg_replace('~^(?:/home/container/|\./)~', '', $this->value($piece));
            if ($piece->id !== 'source.cfg' && $path !== '' && Safe::value((string) $path) && $has((string) $path) === false) {
                $this->say('bad', 'file', [$at], ['file' => (string) $path]);
            }
        }
    }
}
