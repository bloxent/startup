<?php

declare(strict_types=1);

namespace Startup;

/** Our words outside of the pages: refusals, letters, names of things. */
final class Words
{
    /** A whole address of the panel. From the settings and never from the request: whoever asks can write any name into it. */
    public static function page(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    public const array LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'];

    /** Our name for a language. "zh", "zh-CN" and "zh-Hans" are the same to us. */
    public static function known(?string $language): string
    {
        return array_find(self::LANGUAGES, fn (string $one): bool => substr($one, 0, 2) === strtolower(substr((string) $language, 0, 2))) ?? 'en';
    }

    /** The language of whoever asks. The panel sets it only for its pages, not where its programs ask for data. */
    public static function language(?string $language = null): string
    {
        return self::known($language ?? auth()->user()?->language ?? app()->getLocale());
    }

    /** @param array<string, string|int> $names */
    public static function say(string $key, array $names = [], ?string $language = null, string $group = 'say'): string
    {
        $language = self::language($language);
        if ($language === 'ar') {
            // Commands and names keep their own direction inside an Arabic sentence.
            $names = array_map(fn (string|int $one): string|int => is_string($one) && ! ctype_digit($one) ? "\u{2068}$one\u{2069}" : $one, $names);
        }

        return (string) trans("ext-startup::$group.$key", $names, $language);
    }

    /** "3 Jan 2027", in the language of the reader and the time zone of the panel. */
    public static function day(int $at, ?string $language = null, bool $clock = false): string
    {
        $language = self::language($language);
        $zone = (string) config('app.timezone', 'UTC');
        if (! class_exists(\IntlDateFormatter::class)) {
            return (new \DateTimeImmutable("@$at"))->setTimezone(new \DateTimeZone($zone))->format($clock ? 'Y-m-d H:i' : 'Y-m-d');
        }

        return (string) (new \IntlDateFormatter($language === 'en' ? 'en-GB' : $language, \IntlDateFormatter::MEDIUM, $clock ? \IntlDateFormatter::SHORT : \IntlDateFormatter::NONE, $zone))->format($at);
    }

    /** What a piece does, in one sentence. Dots in its name are levels in the file. */
    public static function piece(string $id): string
    {
        return self::say(str_replace('.', '_', $id), [], null, 'pieces');
    }

    /** @param array<string, string|int> $facts Memory is written as on the rest of the page: "2,560". */
    public static function warn(string $word, array $facts): string
    {
        $language = self::language(null);
        $amount = class_exists(\NumberFormatter::class) ? new \NumberFormatter(['en' => 'en-GB', 'ar' => 'ar@numbers=latn'][$language] ?? $language, \NumberFormatter::DECIMAL) : null;

        foreach (['heap', 'limit', 'first', 'from'] as $name) {
            if ($amount !== null && is_int($facts[$name] ?? null)) {
                $facts[$name] = (string) $amount->format($facts[$name]);
            }
        }

        return self::say($word, array_map(strval(...), $facts), null, 'warn');
    }
}
