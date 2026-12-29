<?php

declare(strict_types=1);

namespace Startup;

/**
 * Decides whether a person may have this command. The page sends the pieces as texts. A text that stands in the command now, or in that of the egg, is
 * known and stays as it is, to the letter. Every other text has to be exactly one piece we know, with a value of the right kind, in plain signs. So
 * nothing that means something to a shell ever comes from a person.
 */
final class Judge
{
    /**
     * @param  list<string>  $draft
     * @param  bool  $above  an administrator: the rules for people do not count, those about signs do
     * @return list<string> the pieces, each where it belongs
     */
    public static function take(Place $place, array $draft, bool $above): array
    {
        if ($place->line->family === null) {
            throw new Refused('closed');
        }
        if (count($draft) > 300 || strlen(implode(' ', $draft)) > 8000) {
            throw new Refused('long');
        }
        $known = [];
        foreach ([...$place->pieces, ...$place->firsts] as $piece) {
            $known[$piece->raw] ??= $piece;
        }
        $count = fn (array $all): array => array_count_values(array_map(fn (Piece $one): string => $one->raw, $all));
        [$here, $there] = [$count($place->pieces), $count($place->firsts)];
        $used = [];
        $taken = [];
        foreach ($draft as $raw) {
            $piece = $known[$raw] ?? null;
            if ($piece === null) {
                $taken[] = self::fresh($place, $raw, $above);
                continue;
            }
            $used[$raw] = ($used[$raw] ?? 0) + 1;
            // Something with a hidden value or a shell's work in it cannot be doubled.
            if (($piece->hidden || $piece->acts) && $used[$raw] > max($here[$raw] ?? 0, $there[$raw] ?? 0)) {
                throw new Refused('twice', ['piece' => $raw]);
            }
            if (! $above && $used[$raw] > max(1, $here[$raw] ?? 0, $there[$raw] ?? 0) && $place->rules->piece($piece->id) === 'fixed') {
                throw new Refused('fixed', ['piece' => $raw]);
            }
            // Forbidden after it was there: it has to go, unless the egg itself has it.
            if (! $above && ! isset($there[$raw]) && ($place->rules->piece($piece->id) === 'never' || $place->rules->bars($raw))) {
                throw new Refused('never', ['piece' => $raw]);
            }
            $taken[] = $piece;
        }
        $above || self::stays($place, $taken);
        $mains = fn (array $all): bool => array_any($all, fn (Piece $one): bool => $one->zone === 'main');
        if ($mains($place->pieces) && ! $mains($taken)) {
            throw new Refused('no_main');
        }
        $raws = array_map(fn (Piece $one): string => $one->raw, self::order($taken));
        // Read once more as a whole: no piece may have become the value of its neighbour.
        $again = Piece::all((string) $place->line->family, Line::words(implode(' ', $raws)) ?? [], $place->names);
        if (array_map(fn (Piece $one): string => $one->raw, $again) !== $raws) {
            throw new Refused('joined');
        }

        return $raws;
    }

    /** A text nobody has seen here before. */
    private static function fresh(Place $place, string $raw, bool $above): Piece
    {
        $family = (string) $place->line->family;
        $refuse = fn (string $word): never => throw new Refused($word, ['piece' => mb_substr((string) preg_replace('/[\p{C}]/u', '', mb_scrub($raw)), 0, 80)]);
        [$plain, $quote] = [$raw, $place->quote()];
        // The one place where quotes are let in: the value of a text, written as the egg writes it.
        if ($quote !== null && preg_match('/^(\S+) '.preg_quote($quote, '/').'([^"\\\\]*)'.preg_quote($quote, '/').'$/D', $raw, $part) === 1) {
            $id = Catalogue::find($family, $part[1], $part[2], 'args')['id'] ?? null;
            if ($id === null || Catalogue::piece($id)[2] !== 'text' || ! self::text($place, $part[2])) {
                $refuse('signs');
            }
            $piece = new Piece($raw, $id, $part[2], 'args');
            self::may($place, $piece, $above, $refuse);

            return $piece;
        }
        foreach (Names::in($plain) as $name) {
            // A name somebody may not see, or whose value could be anything.
            $place->names->plain($name) || throw new Refused('name_closed', ['name' => $name]);
        }
        $bare = (string) preg_replace('/\{\{\w+\}\}/', '1', $plain);
        if (count($words = explode(' ', $bare)) > 2 || ! array_all($words, Safe::value(...))) {
            $refuse('signs');
        }
        foreach (['args', 'vm'] as $zone) {
            $real = explode(' ', $raw);
            $found = Catalogue::find($family, $real[0], $real[1] ?? null, $zone);
            if ($found !== null && $found['words'] === count($real)) {
                $piece = new Piece($raw, $found['id'], $found['value'], Catalogue::piece($found['id'])[3], $found['on']);
                break;
            }
        }
        // For a program that takes everything as arguments, or behind its file.
        $piece ??= new Piece($raw, 'unknown', null, self::zone($family, $raw));
        if ($piece->id === 'unknown') {
            $above || $place->rules->get('words') || $refuse('unknown');
            if (preg_match('/^[-+]/', $raw) === 0 && $piece->zone === 'vm' || str_starts_with($raw, '@') || self::sly($family, $raw)) {
                $refuse('hard');
            }
        } elseif ($piece->id === 'java.property' && self::sly($family, $raw)) {
            $refuse('hard');
        } elseif ($piece->id === 'java.property' && ! $above && $place->rules->piece('java.property') === 'fixed') {
            // Nobody can say what a setting does that we do not know.
            $refuse('unknown');
        } elseif (! self::fits(Catalogue::piece($piece->id)[2], $piece->value)) {
            $refuse('value');
        }
        self::may($place, $piece, $above, $refuse);

        return $piece;
    }

    private static function may(Place $place, Piece $piece, bool $above, callable $refuse): void
    {
        if (Catalogue::piece($piece->id)['hard'] ?? false) {
            $refuse('hard');
        }
        if ($above) {
            return;
        }
        match ($place->rules->piece($piece->id)) {
            'never' => $refuse('never'), 'fixed' => $refuse('fixed'), default => null,
        };
        $place->rules->bars($piece->raw) && $refuse('never');
    }

    private static function zone(string $family, string $raw): string
    {
        return match ($family) {
            'java' => preg_match('/^-(?:X|D|-add-|-enable-)/', $raw) === 1 ? 'vm' : 'args',
            // "--name" alone means something else before the file than behind it. Behind it the program's author decides.
            default => 'args',
        };
    }

    /** Arguments that run something, open a door, or read a file with more arguments. */
    private static function sly(string $family, string $raw): bool
    {
        $word = explode(' ', $raw)[0];

        return match ($family) {
            // A name before the "=" could become any of these later.
            'java' => self::zone('java', $raw) === 'vm' && (str_contains(explode('=', $word)[0], '{{') || preg_match('/^-(?:Xrun|Xdebug|Xbootclasspath|Xshare|XX:(?:On|Flags|VMOptions|[+-]?.*(?:JVMCI|Agent|Attach)|SharedArchive|AOT|.*(?:File|Path|Command))|D(?:java\.|jdk\.|javax\.|sun\.|com\.sun\.|log4j|logback|org\.slf4j|com\.mojang)|-(?:patch|upgrade|module|class|add-(?:opens|exports|modules)))/i', $word) === 1),
            default => false,
        };
    }

    public static function fits(string $type, ?string $value): bool
    {
        if ($type === '') {
            return $value === null;
        }
        if ($value === null || $value === '') {
            return false;
        }
        // The value of a name is looked at with the values, where also the numbers are checked.
        $free = preg_replace('/\{\{\w+\}\}/', '1', $value) ?? '';
        $names = $free !== $value;
        [$kind, $least, $most] = explode(':', $type) + ['', '', ''];

        return match ($kind) {
            'mem' => preg_match('/^\d{1,12}[kKmMgG]?$/D', $free) === 1,
            'pct' => preg_match('/^\d{1,3}(?:\.\d{1,4})?$/D', $free) === 1 && ($names || ((float) $free > 0 && (float) $free <= 100)),
            'int' => preg_match('/^\d{1,18}$/D', $free) === 1 && ($names || ((int) $free >= (int) $least && (int) $free <= (int) $most)),
            'port' => preg_match('/^\d{1,18}$/D', $free) === 1 && ($names || ((int) $free >= 1 && (int) $free <= 65535)),
            'word', 'text' => Safe::value($free) && preg_match('/^[-+@]/', $free) === 0,
            // Inside the server's own folder, and a file of that kind.
            'file' => Safe::value($free) && preg_match('~^(?![-+@/])(?!.*(?:^|/)\.\.?(?:/|$))[A-Za-z0-9_.+@/-]+\.'.preg_quote($least, '~').'$~D', $free) === 1,
            'prop' => preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]*(?:=[A-Za-z0-9_.,:=+@%\/-]*)?$/D', $free) === 1,
            default => in_array($value, explode('|', $type), true),
        };
    }

    private static function text(Place $place, string $text): bool
    {
        foreach (Names::in($text) as $name) {
            if (! $place->names->plain($name)) {
                return false;
            }
        }

        return Safe::text((string) preg_replace('/\{\{\w+\}\}/', '1', $text));
    }

    /**
     * What is fixed is still there, in the same order.
     *
     * @param  list<Piece>  $taken
     */
    private static function stays(Place $place, array $taken): void
    {
        $fixed = self::fixed($place);
        $at = 0;
        foreach ($taken as $piece) {
            if ($at < count($fixed) && $piece->raw === $fixed[$at]->raw) {
                $at++;
            }
        }
        if ($at < count($fixed)) {
            throw new Refused('stays', ['piece' => $place->names->fill($fixed[$at]->raw)]);
        }
    }

    /** @return list<Piece> */
    public static function fixed(Place $place): array
    {
        return array_values(array_filter($place->pieces, fn (Piece $one): bool => self::why($place, $one) !== null));
    }

    /** Why a person may not change a piece that stands there: hidden, shell, rule. Null: they may. */
    public static function why(Place $place, Piece $piece): ?string
    {
        return match (true) {
            $piece->acts => 'shell',
            $piece->hidden => 'hidden',
            // What is not allowed may be taken out, by anybody who may change something.
            $place->rules->piece($piece->id) === 'fixed' => 'rule',
            default => null,
        };
    }

    /**
     * First what is for Java, Node or Python itself, then the file, then what is for the game. Within these the order stays. A piece never changes its
     * side: "-e" behind the file is a word for the game, before it Node would run it.
     *
     * @param  list<Piece>  $all
     * @return list<Piece>
     */
    private static function order(array $all): array
    {
        $side = fn (string ...$zones): array => array_values(array_filter($all, fn (Piece $one): bool => in_array($one->zone, $zones, true)));

        return [...$side('vm'), ...$side('main'), ...$side('args')];
    }
}
