<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;

/** For administrators; the panel has asked who it is. */
final class AdminController
{
    use Answers;

    public function show(): JsonResponse
    {
        $other = Front::others(DB::table('servers')->join('eggs', 'eggs.id', '=', 'servers.egg_id'))->groupBy('eggs.id')->selectRaw('eggs.id, count(*) as many')->pluck('many', 'id');
        $all = DB::table('servers')->groupBy('egg_id')->selectRaw('egg_id, count(*) as many')->pluck('many', 'egg_id');
        $rules = DB::table('startup_rules')->pluck('egg_id')->all();

        return $this->say(fn (): array => [
            'eggs' => DB::table('eggs')->orderBy('name')->get(['id', 'name', 'startup'])->map(fn (object $egg): array => [
                'id' => (int) $egg->id, 'name' => (string) $egg->name, 'family' => Line::read((string) $egg->startup)->family, 'servers' => (int) ($all[$egg->id] ?? 0), 'other' => (int) ($other[$egg->id] ?? 0), 'own' => in_array($egg->id, $rules),
            ])->all(),
            'open' => (bool) Rules::for(0)->get('open'),
            'other' => (int) $other->sum(),
            'trials' => DB::table('startup_trials')->where('phase', '!=', 'over')->count(),
            'options' => array_intersect_key(Options::all(), Options::START),
        ]);
    }

    public function servers(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'egg' => ['nullable', 'integer', 'min:0'], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return $this->say(fn (): array => Page::others(trim((string) ($data['search'] ?? '')), (int) ($data['egg'] ?? 0), (int) ($data['page'] ?? 1)));
    }

    public function original(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['command' => ['required', 'string']]);
        $server = Server::query()->findOrFail($id);

        return $this->done(fn () => Keep::alone($server, function () use ($request, $server, $data): void {
            $no = Keep::busy($server->refresh());
            $no === null || throw $no;
            $server->startup === $data['command'] || throw new Refused('changed');
            $original = (string) $server->egg?->startup;
            $original === '' && throw new Refused('gone');
            Keep::put($server, $request->user(), Front::keep($server->startup, $original), null, 'original');
        }));
    }

    /** Takes out what an extension left before the command, when it is switched off or gone. */
    public function front(Request $request, int $id, string $front): JsonResponse
    {
        $server = Server::query()->findOrFail($id);

        return $this->done(fn () => Keep::alone($server, function () use ($request, $server, $front): void {
            $no = Keep::busy($server->refresh());
            $no === null || throw $no;
            $place = new Place($server);
            in_array($front, $place->fronts, true) || throw new Refused('gone');
            Front::state($front) === 'on' && throw new Refused('front_on', ['title' => Front::KNOWN[$front][0]]);
            Keep::put($server, $request->user(), Front::text(array_values(array_diff($place->fronts, [$front]))).Front::bare($place->command), null, 'front', ['name' => Front::KNOWN[$front][0]]);
        }));
    }

    /** The rules of one egg, or with 0 those for all. */
    public function egg(int $egg): JsonResponse
    {
        $one = $egg === 0 ? null : Egg::query()->findOrFail($egg);
        $line = Line::read((string) $one?->startup);
        $rules = Rules::for($egg);
        $families = $one === null ? Catalogue::FAMILIES : [(string) $line->family];

        return $this->say(fn (): array => [
            'id' => $egg, 'name' => $one?->name, 'startup' => $one?->startup, 'family' => $line->family, 'own' => $rules->own, 'rules' => $rules->all,
            'pieces' => array_values(array_filter(array_map(fn (string $family): array => ['family' => $family, 'all' => array_map(fn (string $id): array => [
                'id' => $id, 'start' => Catalogue::piece($id)[0], 'shape' => Catalogue::piece($id)[1], 'text' => Words::piece($id), 'fixed' => (bool) (Catalogue::piece($id)['fixed'] ?? false),
            ], array_keys(array_filter(Catalogue::of($family), fn (array $is): bool => ! ($is['hard'] ?? false))))], $families), fn (array $one): bool => $one['all'] !== [])),
        ]);
    }

    public function rules(Request $request, int $egg): JsonResponse
    {
        $egg === 0 || Egg::query()->findOrFail($egg);
        $data = $request->validate([
            'open' => ['required', 'boolean'], 'trial' => ['required', 'boolean'], 'words' => ['required', 'boolean'], 'images' => ['required', 'boolean'], 'own' => ['required', 'boolean'],
            'rest' => ['required', Rule::in(['open', 'fixed'])], 'pieces' => ['present', 'array', 'max:400'], 'pieces.*' => [Rule::in(['open', 'fixed', 'never'])],
            'never' => ['present', 'array', 'list', 'max:100'], 'never.*' => ['required', 'string', 'min:2', 'max:100', 'regex:/^\S+$/D'],
        ]);
        $known = [...Catalogue::ids(), 'main', 'variable'];
        $data['pieces'] = array_filter($data['pieces'], fn (string|int $id): bool => in_array($id, $known, true), ARRAY_FILTER_USE_KEY);

        return $this->done(function () use ($egg, $data): void {
            Rules::save($egg, $data);
            $this->noted('rules', $egg);
        });
    }

    public function general(int $egg): JsonResponse
    {
        return $this->done(function () use ($egg): void {
            Rules::save($egg, null);
            $this->noted('rules', $egg);
        });
    }

    public function presets(): JsonResponse
    {
        return $this->say(fn (): array => ['presets' => DB::table('startup_presets')->leftJoin('eggs', 'eggs.id', '=', 'startup_presets.egg_id')->whereNull('startup_presets.user_id')->orderBy('startup_presets.name')->limit(500)
            ->get(['startup_presets.*', 'eggs.name as egg'])->map(fn (object $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'about' => (string) $one->about, 'family' => $one->family, 'egg' => $one->egg_id === null ? null : (int) $one->egg_id, 'egg_name' => $one->egg, 'pieces' => json_decode($one->pieces, true)])->all()]);
    }

    /** For everybody. Also what an administrator writes has to be pieces we know. */
    public function preset(Request $request, ?int $preset = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'regex:/^[^\p{C}]*\S[^\p{C}]*$/u'], 'about' => ['nullable', 'string', 'max:300', 'regex:/^[^\p{C}]*$/u'],
            'family' => ['required', Rule::in(array_diff(Catalogue::FAMILIES, ['other']))], 'egg' => ['nullable', 'integer', 'exists:eggs,id'], 'text' => ['required', 'string', 'max:6000'],
        ]);

        return $this->done(function () use ($data, $preset): void {
            $row = ['name' => trim($data['name']), 'about' => trim((string) ($data['about'] ?? '')) ?: null, 'family' => $data['family'], 'egg_id' => $data['egg'] ?? null, 'pieces' => json_encode(self::pieces($data['family'], $data['text']), JSON_THROW_ON_ERROR), 'at' => time()];
            if ($preset === null) {
                DB::table('startup_presets')->insert(['user_id' => null] + $row);
            } else {
                DB::table('startup_presets')->where('id', $preset)->whereNull('user_id')->update($row) || throw new Refused('gone');
            }
        });
    }

    /** @return list<string> */
    private static function pieces(string $family, string $text): array
    {
        $all = [];
        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        for ($at = 0; $at < count($words); $at++) {
            $found = Catalogue::find($family, $words[$at], $words[$at + 1] ?? null, 'vm') ?? Catalogue::find($family, $words[$at], $words[$at + 1] ?? null, 'args');
            $is = $found === null ? null : Catalogue::piece($found['id']);
            $raw = implode(' ', array_slice($words, $at, $found['words'] ?? 1));
            // Memory and ports of the panel may stand in a set; other names belong to one egg.
            $plain = array_all(Names::in($raw), fn (string $name): bool => in_array($name, ['SERVER_MEMORY', 'SERVER_PORT', 'SERVER_IP'], true)) && array_all(explode(' ', (string) preg_replace('/\{\{\w+\}\}/', '1', $raw)), Safe::value(...));
            if ($is === null || ($is['hard'] ?? false) || ! $plain || ! Judge::fits($is[2], $found['value'])) {
                throw new Refused('preset_piece', ['piece' => mb_substr($raw, 0, 80)]);
            }
            $all[] = $raw;
            $at += $found['words'] - 1;
        }

        return array_values(array_unique($all));
    }

    public function forget(int $preset): JsonResponse
    {
        return $this->done(fn () => DB::table('startup_presets')->where('id', $preset)->whereNull('user_id')->delete() || throw new Refused('gone'));
    }

    public function options(Request $request): JsonResponse
    {
        $data = $request->validate(['minutes' => ['required', 'integer', 'between:1,30'], 'keep' => ['required', 'integer', 'between:7,3650'], 'removed' => ['required', Rule::in(['keep', 'original'])]]);

        return $this->done(function () use ($data): void {
            Options::save($data);
            $this->noted('options');
        });
    }

    private function noted(string $what, ?int $egg = null): void
    {
        $entry = Activity::event("admin:start-command.$what");
        $egg !== null && $entry->property(['egg' => $egg === 0 ? '*' : (string) DB::table('eggs')->where('id', $egg)->value('name')]);
        $entry->log();
    }
}
