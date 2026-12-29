<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;

/** Sets of pieces: the well-known ones for Java, and those people and administrators keep. */
final class Presets
{
    /** From this much memory on ZGC is offered. Our own limit, the same as in Lag: it trades memory and processor for short pauses. */
    public const int ZGC_FROM = 8192;

    private const string PAPER = 'https://docs.papermc.io/paper/aikars-flags/';

    /** What PaperMC names today, for Java 25. */
    private const array NEW = ['-XX:+AlwaysPreTouch', '-XX:+DisableExplicitGC', '-XX:+PerfDisableSharedMem', '-XX:+UnlockExperimentalVMOptions', '-XX:+UseG1GC', '-XX:G1HeapRegionSize=8M', '-XX:G1MaxNewSizePercent=40', '-XX:G1MixedGCCountTarget=4',
        '-XX:G1MixedGCLiveThresholdPercent=90', '-XX:G1NewSizePercent=30', '-XX:G1RSetUpdatingPauseTimePercent=5', '-XX:G1ReservePercent=20', '-XX:InitiatingHeapOccupancyPercent=15', '-XX:MaxTenuringThreshold=1', '-XX:SurvivorRatio=32', '-XX:+UseCompactObjectHeaders'];

    /** The same set as it was for the versions before. */
    private const array OLD = ['-XX:+UseG1GC', '-XX:+ParallelRefProcEnabled', '-XX:MaxGCPauseMillis=200', '-XX:+UnlockExperimentalVMOptions', '-XX:+DisableExplicitGC', '-XX:+AlwaysPreTouch', '-XX:G1NewSizePercent=30', '-XX:G1MaxNewSizePercent=40', '-XX:G1HeapRegionSize=8M',
        '-XX:G1ReservePercent=20', '-XX:G1HeapWastePercent=5', '-XX:G1MixedGCCountTarget=4', '-XX:InitiatingHeapOccupancyPercent=15', '-XX:G1MixedGCLiveThresholdPercent=90', '-XX:G1RSetUpdatingPauseTimePercent=5', '-XX:SurvivorRatio=32', '-XX:+PerfDisableSharedMem', '-XX:MaxTenuringThreshold=1'];

    private const array PROXY = ['-XX:+UseG1GC', '-XX:G1HeapRegionSize=4M', '-XX:+UnlockExperimentalVMOptions', '-XX:+ParallelRefProcEnabled', '-XX:+AlwaysPreTouch', '-XX:MaxInlineLevel=15'];

    /** Before this one Java may not see the limit of a container on a Linux of today (cgroup v2), and takes the memory of the machine for it. */
    public const int SEES_LIMIT = 15;

    /**
     * How much of a limit the game itself should get, in MiB. PaperMC says to leave 1000 to 1500 MB of a machine; for small servers that would be half,
     * so there it is a sixth.
     */
    public static function heap(int $limit): int
    {
        return max(64, min((int) floor($limit * 0.95), $limit - (int) min(1536, max(128, round($limit / 6)))));
    }

    /**
     * The well-known ones, made for this server.
     *
     * @return list<array{id: string, pieces: list<string>, source: string|null, why: string|null, facts: array<string, int>}> why: what speaks against it here
     */
    public static function known(Place $place, string $image): array
    {
        if ($place->line->family !== 'java') {
            return [];
        }
        $limit = (int) $place->server->memory;
        $java = Place::java($image, $place->label($image));
        // As a part of the limit and not as a number: when somebody gives the server more memory, it is still right.
        $part = $limit > 0 ? number_format(min(95, 100 * self::heap($limit) / Place::room($limit)), 1, '.', '') : null;
        $heap = $part === null ? [] : ["-XX:InitialRAMPercentage=$part", "-XX:MaxRAMPercentage=$part"];
        $calm = $part === null ? [] : ["-XX:MaxRAMPercentage=$part"];
        if ($limit > 0 && $java !== null && $java < self::SEES_LIMIT) {
            $size = self::heap($limit);
            [$heap, $calm] = [["-Xms{$size}M", "-Xmx{$size}M"], ["-Xmx{$size}M"]];
        }
        $facts = ['heap' => $limit > 0 ? self::heap($limit) : 0, 'limit' => $limit, 'java' => $java ?? 0, 'from' => self::ZGC_FROM];
        $one = fn (string $id, array $pieces, ?string $source, ?string $why = null): array => ['id' => $id, 'pieces' => $pieces, 'source' => $source, 'why' => $why, 'facts' => $facts];

        return [
            $one('paper', [...$heap, ...($java !== null && $java >= 25 ? self::NEW : self::OLD)], self::PAPER, match (true) {
                $java === null => 'java_unknown', $limit > 0 && $limit < 2048 => 'small', default => null,
            }),
            $one('zgc', [...$heap, '-XX:+UseZGC', ...($java !== null && $java < 23 ? ['-XX:+ZGenerational'] : []), '-XX:+AlwaysPreTouch', '-XX:+DisableExplicitGC', '-XX:+PerfDisableSharedMem'], 'https://openjdk.org/jeps/439', match (true) {
                $java === null => 'java_unknown', $java < 21 => 'java_old', $limit > 0 && $limit < self::ZGC_FROM => 'memory', default => null,
            }),
            $one('proxy', [...$calm, ...self::PROXY], 'https://docs.papermc.io/velocity/tuning/'),
            $one('small', [...$calm, '-XX:+UseSerialGC'], null, $limit === 0 || $limit > 2048 ? 'large' : null),
            $one('plain', $calm === [] ? [] : (str_starts_with($calm[0], '-Xmx') ? $calm : ['-XX:MaxRAMPercentage=95.0']), null),
        ];
    }

    /**
     * The pieces of a server after a set was put in: a piece of the same kind is replaced, a set with a collector takes the old one with everything
     * that belongs to it.
     *
     * @param  list<string>  $raws
     * @param  list<string>  $set
     * @return list<string>
     */
    public static function apply(Place $place, array $raws, array $set, bool $clears, bool $above): array
    {
        $family = (string) $place->line->family;
        $read = fn (array $all): array => Piece::all($family, Line::words(implode(' ', $all)) ?? [], $place->names);
        $new = $read($set);
        $kind = fn (Piece $one): string => (string) (Catalogue::piece($one->id)['kind'] ?? '');
        $clears = $clears || array_any($new, fn (Piece $one): bool => $kind($one) === 'gc' && $one->on);
        $ids = array_map(fn (Piece $one): string => $one->id, $new);
        $memory = array_intersect($ids, ['java.xmx', 'java.max_percent']) !== [];
        $keep = array_filter($read($raws), function (Piece $one) use ($place, $clears, $ids, $memory, $kind, $above, $set): bool {
            if (in_array($one->raw, $set, true)) {
                return false;
            }
            if (! $above && Judge::why($place, $one) !== null) {
                return true;
            }

            return ! in_array($one->id, $ids, true) && ! ($clears && $kind($one) !== '') && ! ($memory && in_array($one->id, ['java.xmx', 'java.xms', 'java.max_percent', 'java.start_percent', 'java.min_percent'], true));
        });
        $all = array_map(fn (Piece $one): string => $one->raw, $keep);
        [$first, $last] = [[], []];
        foreach ($new as $one) {
            $one->zone === 'vm' ? $first[] = $one->raw : $last[] = $one->raw;
        }

        return array_values([...$first, ...$all, ...$last]);
    }

    /**
     * Kept ones this person can use here: their own, and those an administrator made for everybody or for this egg.
     *
     * @return list<array{id: int, name: string, about: string, pieces: list<string>, mine: bool, egg: int|null}>
     */
    public static function kept(User $user, ?int $egg, ?string $family): array
    {
        return DB::table('startup_presets')
            ->where(fn ($one) => $one->where('user_id', $user->id)->orWhere(fn ($all) => $all->whereNull('user_id')->where(fn ($for) => $for->whereNull('egg_id')->orWhere('egg_id', $egg))))
            ->when($family !== null, fn ($query) => $query->where('family', $family))->orderBy('name')->limit(200)->get()
            ->map(fn (object $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'about' => (string) $one->about, 'pieces' => json_decode($one->pieces, true), 'mine' => $one->user_id !== null, 'egg' => $one->egg_id === null ? null : (int) $one->egg_id])->all();
    }

    /**
     * What of a command can be kept for other servers: pieces we know, without names of this server and without anything fixed.
     *
     * @param  list<Piece>  $pieces
     * @return list<string>
     */
    public static function portable(array $pieces): array
    {
        return array_values(array_map(fn (Piece $one): string => $one->raw, array_filter($pieces, function (Piece $one): bool {
            $is = Catalogue::piece($one->id);

            return $is !== null && ! ($is['fixed'] ?? false) && ! ($is['hard'] ?? false) && $is[2] !== 'text' && $is[2] !== 'port' && ! $one->acts && ! $one->hidden && array_diff(Names::in($one->raw), ['SERVER_MEMORY', 'SERVER_PORT', 'SERVER_IP']) === [] && Judge::fits($is[2], $one->value);
        })));
    }
}
