<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;

/** What administrators let people change, for all eggs (egg 0) or for one. What stands for an egg counts instead of the general rules, not beside them. */
final class Rules
{
    public const array START = [
        // May people change the command at all? Closed until an administrator opens it: the panel itself lets only administrators do that.
        'open' => false,
        // A change goes out only as a trial start.
        'trial' => false,
        // Arguments we do not know, typed by hand.
        'words' => false,
        // The Docker image, among those of the egg.
        'images' => true,
        // Variables of their own.
        'own' => true,
        // Every piece that is not named below: "open" or "fixed".
        'rest' => 'open',
        // One piece: "open", "fixed" or "never".
        'pieces' => [],
        // Beginnings of words that are never let in, with the help of nothing else.
        'never' => [],
    ];

    /** @param array<string, mixed> $all */
    private function __construct(public readonly array $all, public readonly bool $own) {}

    public static function for(int $egg): self
    {
        $rows = DB::table('startup_rules')->whereIn('egg_id', [0, $egg])->pluck('value', 'egg_id');
        $row = json_decode((string) ($rows[$egg] ?? $rows[0] ?? ''), true) ?: [];

        return new self(array_intersect_key($row, self::START) + self::START, isset($rows[$egg]) && $egg !== 0);
    }

    /** @param array<string, mixed>|null $value null: the general rules count again */
    public static function save(int $egg, ?array $value): void
    {
        if ($value === null) {
            DB::table('startup_rules')->where('egg_id', $egg)->delete();
        } else {
            DB::table('startup_rules')->updateOrInsert(['egg_id' => $egg], ['value' => json_encode(array_intersect_key($value, self::START) + self::START, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function get(string $key): mixed
    {
        return $this->all[$key];
    }

    /** Whether somebody who is no administrator may change anything here. The other switches count only then. */
    public function lets(User $user, string $what = 'open'): bool
    {
        return self::above($user) || ($this->all['open'] && $this->all[$what]);
    }

    /** open, fixed or never */
    public function piece(string $id): string
    {
        if (in_array($id, ['shell', 'program'], true)) {
            return 'fixed';
        }
        if ($id === 'unknown') {
            return $this->all['words'] ? 'open' : 'fixed';
        }
        $said = $this->all['pieces'][$id] ?? null;
        $piece = Catalogue::piece($id);
        if ($said !== null) {
            return $said;
        }
        // "-Dany.thing=…" is a word of one's own like any other.
        if ($id === 'java.property') {
            return $this->all['words'] ? 'open' : 'fixed';
        }

        // The file that is started, and names and passwords from the egg: only where somebody opened them.
        return ($piece['fixed'] ?? false) || in_array($id, ['main', 'variable'], true) ? 'fixed' : $this->all['rest'];
    }

    /** Whether one of the words stands on the list of what is never let in. */
    public function bars(string $raw): bool
    {
        return array_any(explode(' ', $raw), fn (string $word): bool => array_any($this->all['never'], fn (string $start): bool => $start !== '' && stripos(Line::bare($word), $start) === 0));
    }

    /** An administrator set these rules and is not held by them. */
    public static function above(User $user): bool
    {
        return (bool) $user->root_admin;
    }
}
