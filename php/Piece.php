<?php

declare(strict_types=1);

namespace Startup;

/** One building block of a command: one word, or two that belong together. `raw` is what stands in the command, to the letter. */
final class Piece
{
    /**
     * @param  string|null  $id  the name in the catalogue, one of Catalogue::SPECIAL, never null
     * @param  string  $zone  vm, main or args
     */
    public function __construct(public string $raw, public string $id, public ?string $value, public string $zone, public bool $on = true, public bool $hidden = false, public bool $acts = false) {}

    /**
     * @param  list<string>  $words  without the program
     * @return list<self>
     */
    public static function all(string $family, array $words, Names $names): array
    {
        $zone = in_array($family, ['java', 'node', 'python'], true) ? 'vm' : 'args';
        $all = [];
        for ($at = 0, $many = count($words); $at < $many; $at++) {
            $raw = $words[$at];
            $word = Line::bare($raw);
            $next = $words[$at + 1] ?? null;
            $hidden = $names->hides($raw);
            if (Line::acts($raw)) {
                // The shell decides here what stands there. Forge: the jar or its list of arguments.
                $main = $zone === 'vm' && preg_match('/-jar|args\.txt|\.jar|\.js|\.py/', $raw) === 1;
                $all[] = new self($raw, 'shell', null, $main ? 'main' : $zone, true, $hidden, true);
                $zone = $main ? 'args' : $zone;
                continue;
            }
            $known = Catalogue::find($family, $word, $next, $zone);
            if ($known !== null) {
                // "+map -console": the value is missing, and what follows is the next piece.
                if ($known['words'] === 2 && (preg_match('/^[-+]\D/', Line::bare((string) $next)) === 1 || Line::acts((string) $next))) {
                    [$known['words'], $known['value']] = [1, null];
                }
                $two = $known['words'] === 2;
                $where = Catalogue::piece($known['id'])[3];
                $all[] = new self($two ? "$raw $next" : $raw, $known['id'], $known['value'] === null ? null : Line::bare($known['value']), $where, $known['on'], $hidden || ($two && $names->hides((string) $next)));
                $at += $two ? 1 : 0;
                $zone = $where === 'main' ? 'args' : $zone;
                continue;
            }
            $dash = preg_match('/^[-+]/', $word) === 1;
            if (! $dash && preg_match('/^(?:\{\{\w+\}\}|\$\{\w+\}|\$\w+)$/', $word) === 1 && ! ($zone === 'vm' && $family !== 'java')) {
                // A variable alone. What the egg hides must not become the value of something else, so it stays with what stands before it.
                if ($hidden && $all !== []) {
                    $before = $all[count($all) - 1];
                    [$before->raw, $before->hidden] = ["$before->raw $raw", true];
                } else {
                    $all[] = new self($raw, 'variable', $word, $zone, true, $hidden);
                }
                continue;
            }
            if (! $dash && $zone === 'vm') {
                $all[] = new self($raw, 'main', $word, 'main', true, $hidden);
                $zone = 'args';
                continue;
            }
            // Not known. A word behind it that is no argument itself belongs to it.
            $two = $dash && $next !== null && $zone === 'args' && ! str_contains($word, '=') && preg_match('/^[-+]\D/', Line::bare($next)) === 0 && ! Line::acts($next);
            $all[] = new self($two ? "$raw $next" : $raw, 'unknown', $two ? Line::bare($next) : null, $zone, true, $hidden || ($two && $names->hides($next)));
            $at += $two ? 1 : 0;
        }

        return $all;
    }
}
