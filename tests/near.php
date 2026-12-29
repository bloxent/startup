<?php

// Beside our other extensions, for real: Plans, Planner, Hooks, Roost, Palworld and Factorio are loaded by the same panel.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Startup\Allowed;
use Startup\Keep;
use Startup\Place;
use Startup\Trial;

require __DIR__.'/tools.php';
$is('all of them are there', ['factorio', 'hooks', 'palworld', 'planner', 'plans', 'roost', 'startup'], app(ExtensionRepository::class)->enabled()->keys()->sort()->values()->all());
[$anna, $ben] = [$person('anna'), $person('ben')];
[$one, $two] = [$server('one', $anna), $server('two', $anna)];
$opened();
$ask = function (User $who, string $method, string $path, array $data = []): array {
    app('session')->driver()->flush();
    Auth::forgetGuards();
    app()->forgetScopedInstances();
    Auth::guard('web')->setUser($who->fresh());
    $answer = app(Kernel::class)->handle(Request::create($path, $method, $method === 'GET' ? $data : [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_REFERER' => 'http://panel.test/', 'HTTP_HOST' => 'panel.test'], $method === 'GET' ? null : json_encode($data)));

    return [$answer->getStatusCode(), json_decode($answer->getContent(), true)];
};
$at = fn (Server $server): string => "/api/client/servers/$server->uuid/extensions/startup";
$raws = ['-Xmx2G', '-jar {{SERVER_JARFILE}}'];
$body = fn (Server $server): array => ['pieces' => ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-jar {{SERVER_JARFILE}}', 'nogui'], 'image' => null, 'seen' => (new Place($server->fresh()))->seen];

// Plans
$plan = function (array $for): void {
    DB::table('plansx_books')->updateOrInsert(['name' => 'startup'], ['version' => 1, 'data' => json_encode(['servers' => $for])]);
    Illuminate\Support\Facades\Cache::flush();
    (new ReflectionProperty(Plans\Plans::class, 'memory'))->setValue(null, null);
};
$plan([$one->id => ['mode' => 'closed'], $two->id => ['mode' => 'open', 'limits' => ['variables' => 1, 'trial' => false]]]);
$is('Plans closes it here and not there', [false, true], [Allowed::open($one), Allowed::open($two)]);
$is('closed: nothing is changed', [true, JAVA], [$ask($anna, 'PUT', $at($one), $body($one))[0] >= 400, $one->fresh()->startup]);
$is('no trial in this plan', 'plan_trial', $ask($anna, 'POST', $at($two).'/trial', $body($two) + ['minutes' => 2])[1]['word'] ?? null);
$is('but it can be saved', 200, $ask($anna, 'PUT', $at($two), $body($two))[0]);
$new = fn (string $name): array => $ask($anna, 'PUT', $at($two).'/variables', ['name' => $name, 'value' => '1', 'secret' => false, 'new' => true]);
$is('one variable only', [200, 'plan_variables'], [$new('MY_A')[0], $new('MY_B')[1]['word'] ?? null]);
$plan([]);
$is('open again', true, Allowed::open($one));

// Planner
$node->state = 'offline';
Trial::start(new Place($one->fresh()), $anna, $raws, null, 5);
[$later, $node->state] = [5, 'starting'];
Trial::minute();
$entries = new Planner\Entries(null, time(), time() + 86400, fn (): bool => true);
event('planner.entries', $entries);
$is('the end of a trial stands in the plan', 1, count(array_filter((new ReflectionProperty($entries, 'all'))->getValue($entries), fn ($entry): bool => str_contains(json_encode($entry), 'startup'))));

// Hooks
$offers = app(Hooks\Offers::class);
event('hooks.offers', $offers);
$text = print_r($offers, true);
$is('Hooks takes what we offer', [], array_values(array_filter(['saved', 'trial', 'original', 'back', 'trial-good', 'trial-back'], fn (string $kind): bool => ! str_contains($text, "startup:$kind"))));

// Palworld and Factorio
$is('they write exactly what we know', array_column(Startup\Front::KNOWN, 1), [Factorio\Job::PREFIX, Palworld\Door::PREFIX]);
$is('both are switched on', ['on', 'on'], array_map(Startup\Front::state(...), ['factorio', 'palworld']));
$root = $person('root', true);
DB::table('servers')->where('id', $two->id)->update(['startup' => Palworld\Door::PREFIX.JAVA]);
$is('what is needed is not taken out', ['front_on', Palworld\Door::PREFIX.JAVA], [$ask($root, 'DELETE', "/api/admin/extensions/startup/servers/$two->id/front/palworld")[1]['word'] ?? null, $two->fresh()->startup]);
$is('and such a server is not on the list of others', false, in_array($two->id, array_column($ask($root, 'GET', '/api/admin/extensions/startup/servers')[1]['rows'], 'id'), true));
DB::table('servers')->where('id', $two->id)->update(['startup' => Factorio\Job::PREFIX.JAVA]);
$is('while Factorio works on a map, nobody changes the command', 'working', Keep::busy($two->fresh())?->word);
$end();
