<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Every command a server had since it was first changed here, and who changed what. */
final class History
{
    /** The most entries for one server. The first one, from before all changes, always stays. */
    private const int MOST = 200;

    /** @param array<string, mixed> $facts */
    public static function add(Server $server, ?User $by, string $what, ?string $command, ?string $image, array $facts = []): int
    {
        $id = (int) DB::table('startup_history')->insertGetId([
            'server_id' => $server->id, 'egg_id' => $server->egg_id, 'user_id' => $by?->id, 'user' => $by?->username, 'what' => $what, 'command' => $command, 'image' => $image,
            'facts' => json_encode($facts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'at' => time(),
        ]);
        $old = DB::table('startup_history')->where('server_id', $server->id)->orderByDesc('id')->skip(self::MOST)->value('id');
        $old && DB::table('startup_history')->where('server_id', $server->id)->where('id', '<=', $old)->where('what', '!=', 'first')->delete();

        return $id;
    }

    /** @return array{rows: list<array<string, mixed>>, more: int|null} */
    public static function read(Place $place, ?int $before = null): array
    {
        $rows = DB::table('startup_history')->where('server_id', $place->server->id)->when($before !== null, fn ($query) => $query->where('id', '<', $before))->orderByDesc('id')->limit(31)->get();

        return [
            'rows' => $rows->take(30)->map(fn (object $row): array => [
                'id' => (int) $row->id, 'at' => (int) $row->at, 'user' => $row->user, 'what' => $row->what, 'facts' => json_decode((string) $row->facts, true) ?: (object) [],
                'command' => $row->command === null ? null : $place->names->fill(Front::bare($row->command)), 'raw' => $row->command === null ? null : Front::bare($row->command), 'image' => $row->image,
                // Another egg: its command is for another program.
                'other' => (int) $row->egg_id !== (int) $place->server->egg_id,
                'now' => $row->command !== null && Front::bare($row->command) === Front::bare($place->command),
            ])->values()->all(),
            'more' => $rows->count() > 30 ? (int) $rows[29]->id : null,
        ];
    }

    public static function find(Server $server, int $id): object
    {
        return DB::table('startup_history')->where(['id' => $id, 'server_id' => $server->id])->first() ?? throw new Refused('gone');
    }
}
