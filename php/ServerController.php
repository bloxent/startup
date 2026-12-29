<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** The page of a server. Every address asks for the panel's own right; the panel itself has already refused suspended, installing and moving servers. */
final class ServerController
{
    use Answers;

    public function show(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');

        return $this->say(fn (): array => Page::whole(new Place($server), $request->user()));
    }

    public function shelf(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');

        return $this->say(fn (): array => ['pieces' => Page::shelf(new Place($server), $request->user())]);
    }

    /** Looks at a draft. Changes nothing. */
    public function check(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');
        $data = $this->draft($request);

        return $this->say(function () use ($request, $server, $data): array {
            $place = new Place($server);

            return Page::check($place, $request->user(), $data['pieces'], self::image($place, $data['image'] ?? null));
        });
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $data = $this->draft($request);

        return $this->done(fn () => Keep::alone($server, function () use ($request, $server, $data): void {
            [$place, $raws, $image] = $this->ready($request, $server, $data);
            if (! Rules::above($request->user()) && $place->rules->get('trial')) {
                throw new Refused('only_trial');
            }
            $command = $place->whole($raws);
            $command === $place->command && $image === null || Keep::put($server, $request->user(), $command, $image, 'saved');
        }));
    }

    public function trial(Request $request, Server $server): JsonResponse
    {
        $data = $this->draft($request) + $request->validate(['minutes' => ['required', 'integer', 'between:1,30']]);

        return $this->done(fn () => Keep::alone($server, function () use ($request, $server, $data): void {
            [$place, $raws, $image] = $this->ready($request, $server, $data);
            Allowed::limit($server, 'trial', true) || throw new Refused('plan_trial');
            Trial::start($place, $request->user(), $raws, $image, (int) $data['minutes']);
        }));
    }

    /** How the trial stands. An open page asks this every few seconds, and that is also what drives it on. */
    public function look(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');

        return $this->say(function () use ($request, $server): array {
            $trial = Trial::on($server->id);
            if ($trial !== null) {
                (int) $trial->user_id === $request->user()->id && DB::table('startup_trials')->where('id', $trial->id)->update(['seen_at' => time()]);
                time() - (int) $trial->looked_at >= 2 && Trial::look((int) $trial->id);
            }

            return ['trial' => Trial::show(new Place($server->refresh()), $request->user())];
        });
    }

    public function cancel(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.update');

        return $this->done(function () use ($request, $server): void {
            $trial = Trial::on($server->id);
            $trial === null || Trial::ends(new Place($server), $request->user()) || throw new Refused('rules');
            // It ends and starts the server.
            $request->user()->can($trial?->was_on ? 'control.restart' : 'control.stop', $server) || throw new Refused('power');
            Trial::cancel($server);
        });
    }

    /** The pieces of the egg's command, or of an earlier one, to look at before they are saved. */
    public function from(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');
        $data = $request->validate(['entry' => ['nullable', 'integer']]);

        return $this->say(function () use ($request, $server, $data): array {
            $place = new Place($server);
            $entry = isset($data['entry']) ? History::find($server, (int) $data['entry']) : null;
            if ($entry !== null && ((int) $entry->egg_id !== (int) $server->egg_id || $entry->command === null)) {
                throw new Refused('other_egg');
            }
            $line = $entry === null ? $place->first : Line::read(Front::bare($entry->command));
            if ($line->family === null || $line->family !== $place->line->family || $line->before !== $place->line->before || $line->after !== $place->line->after || $line->words[0] !== $place->line->words[0]) {
                // Around the program something else stands. Only the egg's own command can be put back as a whole.
                throw new Refused($entry === null ? 'whole' : 'other_shape');
            }
            $raws = array_map(fn (Piece $one): string => $one->raw, $place->pieces($line));
            $image = $entry?->image;

            return ['pieces' => Judge::take($place, $raws, Rules::above($request->user())), 'image' => $image !== null && in_array($image, (array) $server->egg?->docker_images, true) ? $image : null];
        });
    }

    /** The egg's command, to the letter. */
    public function original(Request $request, Server $server): JsonResponse
    {
        $data = $request->validate(['seen' => ['required', 'string', 'size:40']]);

        return $this->done(fn () => Keep::alone($server, function () use ($request, $server, $data): void {
            $place = $this->place($request, $server, $data['seen'], false);
            $place->original === '' && throw new Refused('gone');
            Keep::put($server, $request->user(), $place->origin(), null, 'original');
        }));
    }

    /** The administrator changed the command of the egg, and this server is to stay as it is. */
    public function stay(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.update');

        return $this->done(function () use ($request, $server): void {
            $place = new Place($server);
            $place->rules->lets($request->user()) || throw new Refused('rules');
            $place->row !== null && Keep::row($server->id, ['original' => $place->original]);
        });
    }

    public function history(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');
        $data = $request->validate(['before' => ['nullable', 'integer']]);

        return $this->say(fn (): array => History::read(new Place($server), isset($data['before']) ? (int) $data['before'] : null));
    }

    public function variables(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');

        return $this->say(function () use ($server): array {
            $place = new Place($server);
            $all = [];
            foreach (Own::of($server) as $name => $one) {
                $all[] = ['name' => $name, 'value' => $one['secret'] ? null : $one['value'], 'secret' => $one['secret'], 'at' => $one['at'], 'used' => in_array($name, Names::in($place->command), true), 'why' => Own::barred($server, $name)];
            }

            return ['variables' => $all];
        });
    }

    public function variable(Request $request, Server $server): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'value' => ['present', 'nullable', 'string', 'max:2000'], 'secret' => ['required', 'boolean'], 'new' => ['required', 'boolean']]);

        return $this->done(fn () => Keep::alone($server, function () use ($request, $server, $data): void {
            $place = $this->owns($request, $server);
            [$name, $value, $secret] = [$data['name'], (string) $data['value'], (bool) $data['secret']];
            $has = Own::of($server);
            $data['new'] && isset($has[$name]) && throw new Refused('name_there');
            ! $data['new'] && ! isset($has[$name]) && throw new Refused('gone');
            if (! isset($has[$name])) {
                $why = Own::barred($server, $name);
                $why === null || throw new Refused($why, ['name' => $name]);
                count($has) < (int) Allowed::limit($server, 'variables', 30) || throw new Refused('plan_variables');
            }
            Safe::variable($value) || throw new Refused('variable_signs');
            $used = in_array($name, Names::in($place->command), true);
            if ($used) {
                // It stands in the command, so it has to be a plain word that anybody may see there.
                $secret && throw new Refused('used_secret');
                Safe::value($value) && preg_match('/^[-+@]/', $value) === 0 || throw new Refused('used_signs');
            }
            DB::transaction(function () use ($server, $name, $value, $secret, $used, $place): void {
                Own::put($server, $name, $value, $secret);
                $used && Keep::again($server, $place->command);
            });
            $this->noted($request->user(), $server, isset($has[$name]) ? 'variable' : 'variable_new', $name);
        }));
    }

    public function drop(Request $request, Server $server, string $name): JsonResponse
    {
        return $this->done(fn () => Keep::alone($server, function () use ($request, $server, $name): void {
            $place = $this->owns($request, $server);
            isset(Own::of($server)[$name]) || throw new Refused('gone');
            in_array($name, Names::in($place->command), true) && throw new Refused('used');
            Own::drop($server, $name);
            $this->noted($request->user(), $server, 'variable_gone', $name);
        }));
    }

    public function presets(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');

        return $this->say(function () use ($request, $server): array {
            $place = new Place($server);
            $image = self::image($place, $request->query('image'));

            return ['known' => Presets::known($place, $image ?? $server->image), 'kept' => Presets::kept($request->user(), $server->egg_id, (string) $place->line->family), 'keeps' => count(Presets::portable($place->pieces))];
        });
    }

    /** A set put into a draft. Nothing is saved. */
    public function apply(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');
        $data = $this->draft($request) + $request->validate(['set' => ['required', 'string', 'max:40']]);

        return $this->say(function () use ($request, $server, $data): array {
            $place = new Place($server);
            $above = Rules::above($request->user());
            $known = array_find(Presets::known($place, self::image($place, $data['image'] ?? null) ?? $server->image), fn (array $one): bool => $one['id'] === $data['set']);
            $set = $known['pieces'] ?? array_find(Presets::kept($request->user(), $server->egg_id, (string) $place->line->family), fn (array $one): bool => (string) $one['id'] === $data['set'])['pieces'] ?? throw new Refused('gone');

            return ['pieces' => Judge::take($place, Presets::apply($place, Judge::take($place, $data['pieces'], $above), $set, $data['set'] === 'plain', $above), $above)];
        });
    }

    /** Keeps the pieces of the command for other servers of this person. */
    public function keep(Request $request, Server $server): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');
        $data = $this->draft($request) + $request->validate(['name' => ['required', 'string', 'max:60', 'regex:/^[^\p{C}]*\S[^\p{C}]*$/u']]);

        return $this->done(function () use ($request, $server, $data): void {
            $place = new Place($server);
            $raws = Judge::take($place, $data['pieces'], Rules::above($request->user()));
            $pieces = Presets::portable(Piece::all((string) $place->line->family, Line::words(implode(' ', $raws)) ?? [], $place->names));
            $pieces === [] && throw new Refused('preset_empty');
            DB::table('startup_presets')->where('user_id', $request->user()->id)->count() < 50 || throw new Refused('preset_full');
            DB::table('startup_presets')->insert(['user_id' => $request->user()->id, 'egg_id' => null, 'family' => $place->line->family, 'name' => trim($data['name']), 'pieces' => json_encode($pieces, JSON_THROW_ON_ERROR), 'at' => time()]);
        });
    }

    public function forget(Request $request, Server $server, int $preset): JsonResponse
    {
        $this->needs($request, $server, 'startup.read');

        return $this->done(fn () => DB::table('startup_presets')->where(['id' => $preset, 'user_id' => $request->user()->id])->delete() || throw new Refused('gone'));
    }

    private function needs(Request $request, Server $server, string $right): void
    {
        abort_unless($request->user()->can($right, $server), 403);
    }

    /** @return array{pieces: list<string>, image?: string|null, seen?: string|null} */
    private function draft(Request $request): array
    {
        return $request->validate(['pieces' => ['present', 'array', 'list', 'max:300'], 'pieces.*' => ['required', 'string', 'max:4000'], 'image' => ['nullable', 'string', 'max:191'], 'seen' => ['nullable', 'string', 'size:40']]);
    }

    /** An image of the egg, and only when that is another one than now. */
    private static function image(Place $place, mixed $image): ?string
    {
        return is_string($image) && $image !== $place->server->image && in_array($image, (array) $place->server->egg?->docker_images, true) ? $image : null;
    }

    /** Everything that has to be right before a command is changed. The row is read anew: what the page saw may be old. */
    private function place(Request $request, Server $server, ?string $seen, bool $pieces = true): Place
    {
        $this->needs($request, $server, 'startup.update');
        Allowed::open($server) || throw new Refused('plan');
        $no = Keep::busy($server->refresh());
        $no === null || throw $no;
        $place = new Place($server);
        $place->rules->lets($request->user()) || throw new Refused('rules');
        $pieces && $place->line->family === null && throw new Refused('closed');
        $seen === $place->seen || throw new Refused('changed');

        return $place;
    }

    /** @param array<string, mixed> $data @return array{0: Place, 1: list<string>, 2: string|null} */
    private function ready(Request $request, Server $server, array $data): array
    {
        $place = $this->place($request, $server, $data['seen'] ?? null);
        $image = self::image($place, $data['image'] ?? null);
        if ($image !== null) {
            $this->needs($request, $server, 'startup.docker-image');
            in_array($server->image, (array) $server->egg?->docker_images, true) || throw new Refused('image_own');
            $place->rules->lets($request->user(), 'images') || throw new Refused('rules');
        } elseif (is_string($data['image'] ?? null) && $data['image'] !== $server->image) {
            throw new Refused('image');
        }

        return [$place, Judge::take($place, $data['pieces'], Rules::above($request->user())), $image];
    }

    private function owns(Request $request, Server $server): Place
    {
        $this->needs($request, $server, 'startup.update');
        Allowed::open($server) || throw new Refused('plan');
        $no = Keep::busy($server->refresh());
        $no === null || throw $no;
        $place = new Place($server);
        $place->rules->lets($request->user(), 'own') || throw new Refused('rules');

        return $place;
    }

    /** Never the value. */
    private function noted(User $by, Server $server, string $what, string $name): void
    {
        History::add($server, $by, $what, null, null, ['name' => $name]);
        \Pterodactyl\Facades\Activity::event('server:start-command.'.str_replace('_', '-', $what))->subject($server)->property(['name' => $name])->log();
    }
}
