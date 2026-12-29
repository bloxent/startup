<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Support\Facades\DB;

/** What administrators set, in one row. */
final class Options
{
    public const array START = [
        // How long a server on trial gets to be up, in minutes, when nobody says otherwise.
        'minutes' => 5,
        // How long the record is kept, in days. The first entry of a server always stays.
        'keep' => 365,
        // What becomes of the commands when Startup is removed: "keep" them, or put the "original" of the egg back.
        'removed' => 'keep',
    ];

    /** @var array<string, mixed>|null */
    private static ?array $read = null;

    private static float $at = 0;

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$read === null || microtime(true) - self::$at > 2) {
            $row = json_decode((string) DB::table('startup_options')->where('id', 1)->value('value'), true) ?: [];
            self::$read = array_intersect_key($row, self::START) + self::START;
            self::$at = microtime(true);
        }

        return self::$read;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    /** @param array<string, mixed> $new */
    public static function save(array $new): void
    {
        DB::transaction(function () use ($new): void {
            $now = json_decode((string) DB::table('startup_options')->where('id', 1)->lockForUpdate()->value('value'), true) ?: [];
            DB::table('startup_options')->where('id', 1)->update(['value' => json_encode(array_intersect_key($new, self::START) + $now, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        });
        self::$read = null;
    }

    public static function forget(): void
    {
        self::$read = null;
    }
}
