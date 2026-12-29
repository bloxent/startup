<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** What the pages show, for exactly this person. */
final class Page
{
    /** @return array<string, mixed> */
    public static function whole(Place $place, User $user): array
    {
        $server = $place->server;
        $above = Rules::above($user);
        $open = Allowed::open($server);
        $barred = Keep::busy($server);
        $images = (array) $server->egg?->docker_images;
        $names = [];
        foreach ($place->names->all as $name => $one) {
            // Hidden ones only where they stand in the command: that much the panel shows as well.
            if ($one['visible'] || $one['kind'] === 'own') {
                $names[] = ['name' => $name, 'kind' => $one['kind'], 'label' => $one['name'], 'value' => $one['visible'] ? $one['value'] : null, 'plain' => $place->names->plain($name), 'editable' => $one['kind'] === 'egg' && $one['editable']];
            }
        }
        $moved = $place->row?->original !== null && $place->row->original !== $place->original;

        return [
            'seen' => $place->seen,
            'family' => $place->line->family,
            'can' => [
                // No: only administrators change something here, and the page says so.
                'opened' => $place->rules->lets($user),
                'stop' => Trial::ends($place, $user),
                'change' => $open && $place->rules->lets($user) && $user->can('startup.update', $server) && $place->line->family !== null,
                'original' => $open && $place->rules->lets($user) && $user->can('startup.update', $server),
                'image' => $open && $place->rules->lets($user, 'images') && $user->can('startup.docker-image', $server) && in_array($server->image, $images, true) && count($images) > 1,
                'own' => $open && $place->rules->lets($user, 'own') && $user->can('startup.update', $server),
                'power' => $user->can('control.start', $server) && $user->can('control.restart', $server),
                'files' => $user->can('file.read', $server),
                'words' => $above || $place->rules->get('words'),
                'save' => $above || ! $place->rules->get('trial'),
                'trial' => (bool) Allowed::limit($server, 'trial', true),
            ],
            'stops' => $barred === null ? null : ['word' => $barred->word, 'text' => $barred->getMessage()],
            'id' => (int) $server->id,
            'fronts' => array_map(fn (array $one): array => $one + ['out' => $above && $one['state'] !== 'on'], Front::show($place->command)),
            'line' => self::line($place, $place->line, $place->pieces, $above),
            'original' => self::line($place, $place->first, $place->firsts, $above) + ['same' => Front::bare($place->command) === Front::bare($place->original), 'moved' => $moved],
            'memory' => (int) $server->memory,
            'heap' => Presets::heap((int) $server->memory),
            'java' => Place::java($server->image, $place->label($server->image)),
            'image' => $server->image,
            'images' => array_map(fn (string $label, string $image): array => ['label' => $label, 'image' => $image, 'java' => Place::java($image, $label)], array_map(strval(...), array_keys($images)), array_values($images)),
            'names' => $names,
            'ports' => $server->allocations()->orderBy('port')->limit(200)->pluck('port')->map(intval(...))->unique()->values()->all(),
            'minutes' => (int) Options::get('minutes'),
            'variables' => ['most' => (int) Allowed::limit($server, 'variables', 30)],
            'trial' => Trial::show($place, $user),
            'now' => time(),
        ];
    }

    /**
     * @param  list<Piece>  $pieces
     * @return array<string, mixed>
     */
    private static function line(Place $place, Line $line, array $pieces, bool $above): array
    {
        return [
            'before' => $place->names->fill($line->before), 'after' => $place->names->fill($line->after), 'program' => $line->words[0] ?? null,
            'pieces' => array_map(fn (Piece $one): array => self::piece($place, $one, $above), $pieces),
            'text' => $place->names->fill($line->family === null ? $line->before : $line->with($line->words)),
        ];
    }

    /** @return array<string, mixed> */
    public static function piece(Place $place, Piece $one, bool $above): array
    {
        $is = Catalogue::piece($one->id);
        $why = Judge::why($place, $one);
        $program = $one->id === 'java.jar' || $one->id === 'main';

        return [
            'raw' => $one->raw, 'id' => $one->id, 'zone' => $one->zone, 'on' => $one->on, 'text' => Words::piece($one->id), 'shown' => $place->names->fill($one->raw),
            'value' => $one->hidden || $one->value === null ? null : $one->value, 'shape' => $is[1] ?? null, 'type' => $is[2] ?? '', 'start' => $is === null ? null : $is[0],
            // An administrator is held by nothing but what the shell does there.
            'fixed' => $above ? ($one->acts ? 'shell' : null) : $why, 'main' => $program,
            'names' => array_values(array_filter(Names::in($one->raw), fn (string $name): bool => isset($place->names->all[$name]))),
        ];
    }

    /**
     * A draft, looked at: each piece in words, what is wrong with it, how the whole line reads.
     *
     * @param  list<string>  $draft
     * @return array<string, mixed>
     */
    public static function check(Place $place, User $user, array $draft, ?string $image): array
    {
        $above = Rules::above($user);
        $raws = Judge::take($place, $draft, $above);
        $pieces = Piece::all((string) $place->line->family, Line::words(implode(' ', $raws)) ?? [], $place->names);
        $has = $user->can('file.read', $place->server) ? self::files($place->server) : null;
        $found = Checks::run($place, $raws, $image, $has);

        return [
            'pieces' => array_map(fn (Piece $one): array => self::piece($place, $one, $above), $pieces),
            'text' => $place->names->fill($place->whole($raws)),
            'found' => array_map(fn (array $one): array => ['level' => $one['level'], 'word' => $one['word'], 'text' => Words::warn($one['word'], $one['facts']), 'at' => $one['at'], 'fix' => $one['fix'] === null ? null : self::allowed($place, $one['fix'], $above)], $found),
        ];
    }

    /** A repair is only offered when this person may do it. @param list<string> $fix @return list<string>|null */
    private static function allowed(Place $place, array $fix, bool $above): ?array
    {
        try {
            return Judge::take($place, $fix, $above);
        } catch (Refused) {
            return null;
        }
    }

    /** @return callable(string): ?bool one question to the node for each folder; it knows nothing when the node does not answer */
    public static function files(Server $server): callable
    {
        $seen = [];

        return function (string $path) use ($server, &$seen): ?bool {
            $folder = '';
            foreach (explode('/', $path) as $part) {
                $names = $seen[$folder] ??= self::folder($server, $folder);
                if ($names === null) {
                    return null;
                }
                if (! in_array($part, $names, true)) {
                    return false;
                }
                $folder = ltrim("$folder/$part", '/');
            }

            return true;
        };
    }

    /** @return list<string>|null */
    private static function folder(Server $server, string $folder): ?array
    {
        // An open page asks with every change; the node is asked at most every ten seconds.
        return cache()->remember("startup:files:$server->uuid:".sha1($folder), 10, function () use ($server, $folder): ?array {
            try {
                return array_values(array_filter(array_column(Daemon::server($server)->files()->getDirectory("/$folder"), 'name'), is_string(...)));
            } catch (Throwable) {
                return null;
            }
        });
    }

    /** Every piece that can be put in here, in words. @return list<array<string, mixed>> */
    public static function shelf(Place $place, User $user): array
    {
        $above = Rules::above($user);
        $all = [];
        foreach (Catalogue::of($place->line->family) as $id => $is) {
            if (($is['hard'] ?? false) || $is[2] === 'prop' || (! $above && $place->rules->piece($id) !== 'open')) {
                continue;
            }
            $java = $place->line->family === 'java' ? Place::java($place->server->image, $place->label($place->server->image)) : null;
            if ($java !== null && ($java < ($is['from'] ?? 0) || $java >= min($is['idle'] ?? 999, $is['gone'] ?? 999))) {
                continue;
            }
            // Words with spaces need a place the egg has made for them.
            $all[] = ['id' => $id, 'start' => $is[0], 'shape' => $is[1], 'type' => $is[2], 'zone' => $is[3], 'kind' => $is['kind'] ?? null, 'text' => Words::piece($id), 'quote' => $is[2] === 'text' ? $place->quote() : null];
        }

        return $all;
    }

    /**
     * For administrators: servers that run something else than their egg says.
     *
     * @return array<string, mixed>
     */
    public static function others(string $search, int $egg, int $page): array
    {
        $rows = Front::others(DB::table('servers')->join('eggs', 'eggs.id', '=', 'servers.egg_id')->leftJoin('users', 'users.id', '=', 'servers.owner_id')->leftJoin('startup_servers', 'startup_servers.server_id', '=', 'servers.id'))
            ->when($egg > 0, fn ($query) => $query->where('eggs.id', $egg))
            ->when($search !== '', fn ($query) => $query->where(fn ($any) => $any->where('servers.name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('users.username', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('servers.uuid', 'like', addcslashes($search, '%_\\').'%')));
        $count = (clone $rows)->count();
        $list = $rows->orderBy('servers.name')->orderBy('servers.id')->forPage($page, 25)->get(['servers.id', 'servers.uuid', 'servers.uuidShort', 'servers.name', 'servers.startup', 'servers.image', 'eggs.id as egg_id', 'eggs.name as egg', 'eggs.startup as original', 'users.username', 'startup_servers.written']);
        $last = DB::table('startup_history')->whereIn('id', DB::table('startup_history')->whereIn('server_id', $list->pluck('id'))->groupBy('server_id')->selectRaw('max(id)'))->get()->keyBy('server_id');

        return ['count' => $count, 'page' => $page, 'rows' => $list->map(fn (object $one): array => [
            'id' => (int) $one->id, 'uuid' => $one->uuid, 'short' => $one->uuidShort, 'name' => $one->name, 'owner' => $one->username, 'egg' => $one->egg, 'command' => $one->startup, 'original' => Front::keep($one->startup, $one->original),
            // Left behind by an extension that is switched off or gone.
            'left' => array_values(array_filter(Front::show($one->startup), fn (array $front): bool => $front['state'] !== 'on')),
            // Changed here, or by an administrator in the panel or by a program.
            'here' => $one->written !== null && Front::bare($one->written) === Front::bare($one->startup), 'by' => $last[$one->id]->user ?? null, 'at' => isset($last[$one->id]) ? (int) $last[$one->id]->at : null, 'what' => $last[$one->id]->what ?? null,
        ])->all()];
    }
}
