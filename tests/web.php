<?php

// The addresses: who may ask what, what is refused, what never stands in an answer.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Startup\Own;
use Startup\Rules;

require __DIR__.'/tools.php';
$ask = function (?User $who, string $method, string $path, array $data = []): array {
    app('session')->driver()->flush();
    Auth::forgetGuards();
    app()->forgetScopedInstances();
    $who === null || Auth::guard('web')->setUser($who->fresh());
    $request = Request::create($path, $method, $method === 'GET' ? $data : [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_REFERER' => 'http://panel.test/', 'HTTP_HOST' => 'panel.test'], $method === 'GET' ? null : json_encode($data));
    $answer = app(Kernel::class)->handle($request);

    return [$answer->getStatusCode(), json_decode($answer->getContent(), true), $answer->getContent()];
};
[$anna, $ben, $eve, $root] = [$person('anna'), $person('ben'), $person('eve'), $person('root', true)];
$one = $server('one', $anna);
$at = "/api/client/servers/$one->uuid/extensions/startup";
$admin = '/api/admin/extensions/startup';
$fresh = fn (): Server => Server::query()->findOrFail($one->id);
// As it is after it was installed: people look, administrators change.
[$code, $shut] = $ask($anna, 'GET', $at);
$tries = [['PUT', '', ['pieces' => ['-jar {{SERVER_JARFILE}}'], 'seen' => $shut['seen']]], ['POST', '/trial', ['pieces' => ['-jar {{SERVER_JARFILE}}'], 'seen' => $shut['seen'], 'minutes' => 2]], ['POST', '/original', ['seen' => $shut['seen']]], ['POST', '/stay', []], ['PUT', '/variables', ['name' => 'A_B', 'value' => '1', 'secret' => false, 'new' => true]]];
$is('closed at first, for the owner too', [200, false, false, false, false, false, false], [$code, ...array_values(array_intersect_key($shut['can'], array_flip(['opened', 'stop', 'change', 'original', 'image', 'own'])))]);
$is('nothing goes through', [['rules', 'rules', 'rules', 'rules', 'rules'], JAVA, []], [array_map(fn (array $one): ?string => $ask($anna, $one[0], $at.$one[1], $one[2])[1]['word'] ?? null, $tries), $fresh()->startup, $node->signals]);
$is('but all of it can be looked at', [200, 200, 200, 200, 200], [$ask($anna, 'POST', "$at/check", ['pieces' => ['-Xmx9G', '-jar {{SERVER_JARFILE}}']])[0], $ask($anna, 'POST', "$at/from")[0], $ask($anna, 'GET', "$at/history")[0], $ask($anna, 'GET', "$at/presets")[0], $ask($anna, 'GET', "$at/variables")[0]]);
$is('an administrator changes it', [true, 200], [$ask($root, 'GET', $at)[1]['can']['change'], $ask($root, 'PUT', $at, $tries[0][2])[0]]);
$is('a trial of an administrator is not ended by others', [200, 'rules', 200], [$ask($root, 'POST', "$at/trial", ['seen' => $ask($root, 'GET', $at)[1]['seen']] + $tries[1][2])[0], $ask($anna, 'DELETE', "$at/trial")[1]['word'] ?? null, $ask($root, 'DELETE', "$at/trial")[0]]);
$is('the administrators see that it is closed', false, $ask($root, 'GET', $admin)[1]['open']);
$later += 100;
Startup\Trial::minute();
$is('it is over', 0, DB::table('startup_trials')->where('phase', '!=', 'over')->count());
foreach (['trials', 'history', 'servers'] as $table) {
    DB::table("startup_$table")->delete();
}
DB::table('servers')->where('id', $one->id)->update(['startup' => JAVA]);
$node->signals = [];
$opened([], 1);
$is('one switch, for this egg only', [true, false], [$ask($anna, 'GET', $at)[1]['can']['change'], Rules::for(3)->get('open')]);
DB::table('startup_rules')->delete();
$opened();

$draft = fn (array $more = []): array => $more + ['pieces' => ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-XX:+UseG1GC', '-jar {{SERVER_JARFILE}}'], 'image' => null, 'seen' => $ask($anna, 'GET', $at)[1]['seen'] ?? null];

$is('nobody without signing in', [401, 401, 401], [$ask(null, 'GET', $at)[0], $ask(null, 'PUT', $at)[0], $ask(null, 'GET', $admin)[0]]);
[$code, $page, $raw] = $ask($anna, 'GET', $at);
$is('the page', [200, 'java', 3, true, true], [$code, $page['family'] ?? $raw, count($page['line']['pieces'] ?? []), $page['can']['change'] ?? null, $page['original']['same'] ?? null]);
$is('a stranger sees nothing', true, in_array($ask($eve, 'GET', $at)[0], [403, 404], true));
$all = [['GET', '', []], ['GET', '/shelf', []], ['POST', '/check', $draft()], ['POST', '/from', []], ['GET', '/history', []], ['GET', '/trial', []], ['GET', '/variables', []], ['GET', '/presets', []]];
$changes = [['PUT', '', $draft()], ['POST', '/original', ['seen' => $page['seen']]], ['POST', '/stay', []], ['POST', '/trial', $draft(['minutes' => 2])], ['DELETE', '/trial', []], ['PUT', '/variables', ['name' => 'A_B', 'value' => '1', 'secret' => false, 'new' => true]], ['DELETE', '/variables/A_B', []]];
$codes = fn (User $who, array $all): array => array_values(array_unique(array_map(fn (array $one): int => $ask($who, $one[0], $at.$one[1], $one[2])[0], $all)));
$is('all of it closed to a stranger', [], array_diff($codes($eve, [...$all, ...$changes]), [403, 404]));
$guest($one, $ben, ['control.console']);
$is('to a guest without the right too', [[403], [403]], [$codes($ben, $all), $codes($ben, $changes)]);
$guest($one, $ben, ['startup.read']);
$is('who may read, may look and change nothing', [[200], [403]], [$codes($ben, $all), $codes($ben, $changes)]);
$is('a guest who may not see files is not told about them', false, $ask($ben, 'GET', $at)[1]['can']['files']);
$is('nothing was changed by all this', [JAVA, 0], [$fresh()->startup, DB::table('startup_history')->count()]);

// Change it.
$guest($one, $ben, ['startup.read', 'startup.update']);
$answer = $ask($ben, 'PUT', $at, $draft());
$is('saved', [200, 'java -Xms128M -XX:MaxRAMPercentage=95.0 -XX:+UseG1GC -jar {{SERVER_JARFILE}}'], [$answer[0], $fresh()->startup]);
[$code, $said] = $ask($anna, 'PUT', $at, $draft(['seen' => $page['seen']]));
$is('two at once: the second one is told', [409, 'changed'], [$code === 422 ? 409 : $code, $said['word'] ?? $said]);
$is('an image needs its own right', 403, $ask($ben, 'PUT', $at, $draft(['image' => 'ghcr.io/pterodactyl/yolks:java_21']))[0]);
$is('an image that is not of the egg', ['image', 'ghcr.io/pterodactyl/yolks:java_25'], [$ask($anna, 'PUT', $at, $draft(['image' => 'evil/image:1']))[1]['word'] ?? null, $fresh()->image]);
$is('one that is', [200, 'ghcr.io/pterodactyl/yolks:java_21'], [$ask($anna, 'PUT', $at, $draft(['image' => 'ghcr.io/pterodactyl/yolks:java_21']))[0], $fresh()->image]);
$before = $fresh()->startup;
$got = [];
foreach (['-Xmx1G; id', '-Xmx$(id)', '`id`', "-Xmx1G\nid", '{{SECRET_KEY}}', '-javaagent:x.jar', '-XX:OnError=id', '"', '${HOME}', '-Dx={{MOTD}}', "-Xmx1\u{0}G"] as $bad) {
    foreach (['PUT' => '', 'POST' => '/check'] as $method => $path) {
        [$code, $said, $raw] = $ask($ben, $method, $at.$path, $draft(['pieces' => ['-Xms128M', '-XX:MaxRAMPercentage=95.0', $bad, '-jar {{SERVER_JARFILE}}']]));
        ($method === 'PUT' ? $code >= 400 && $code < 500 : ! str_contains($raw, 'geheim')) || $got[] = "$method $bad $code";
    }
}
$is('nothing dangerous through the address', [[], $before], [$got, $fresh()->startup]);
$is('no odd shapes either', [422, 422, 422], [$ask($ben, 'PUT', $at, $draft(['pieces' => 'x']))[0], $ask($ben, 'PUT', $at, $draft(['pieces' => [['x']]]))[0], $ask($ben, 'PUT', $at, $draft(['pieces' => ['a' => 'x']]))[0]]);
[$code, $check, $raw] = $ask($anna, 'POST', "$at/check", $draft(['pieces' => ['-Xmx9G', '-XX:+UseConcMarkSweepGC', '-jar {{SERVER_JARFILE}}']]));
$is('a look says what is wrong, before the start', [200, true, true], [$code, str_contains($raw, 'heap_over'), str_contains($raw, 'java_gone') || str_contains($raw, 'java_')]);
$is('and changes nothing', $before, $fresh()->startup);

// Rules.
$opened(['trial' => true, 'own' => false], 1);
$is('only as a trial', 'only_trial', $ask($ben, 'PUT', $at, $draft(['pieces' => ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-jar {{SERVER_JARFILE}}']]))[1]['word'] ?? null);
$is('no variables of one\'s own', 'rules', $ask($ben, 'PUT', "$at/variables", ['name' => 'A_B', 'value' => '1', 'secret' => false, 'new' => true])[1]['word'] ?? null);
Rules::save(1, ['open' => false]);
$is('closed', ['rules', false], [$ask($ben, 'PUT', $at, $draft())[1]['word'] ?? null, $ask($ben, 'GET', $at)[1]['can']['change']]);
Rules::save(1, null);

// The trial.
$is('a trial needs the right to start', 'power', $ask($ben, 'POST', "$at/trial", $draft(['minutes' => 2]))[1]['word'] ?? null);
$is('no longer than half an hour', 422, $ask($anna, 'POST', "$at/trial", $draft(['minutes' => 31]))[0]);
$is('a trial', [200, ['start']], [$ask($anna, 'POST', "$at/trial", $draft(['pieces' => ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-jar {{SERVER_JARFILE}}'], 'minutes' => 2]))[0], $node->signals]);
$is('meanwhile nothing else', ['trial_on', 'trial_on'], [$ask($anna, 'PUT', $at, $draft())[1]['word'] ?? null, $ask($anna, 'POST', "$at/original", ['seen' => $draft()['seen']])[1]['word'] ?? null]);
$node->log = ['secret things of the console'];
$is('it can be looked at', 200, $ask($ben, 'GET', "$at/trial")[0]);
$is('ended only with the right to stop it', 'power', $ask($ben, 'DELETE', "$at/trial")[1]['word'] ?? null);
$is('ended', [200, $before], [$ask($anna, 'DELETE', "$at/trial")[0], $fresh()->startup]);
$is('the console only for those who may see it', [false, true], [str_contains($ask($ben, 'GET', $at)[2], 'secret things'), str_contains($ask($anna, 'GET', $at)[2], 'secret things')]);
$later += 100;
Startup\Trial::minute();

// The way back.
[$code, $list] = $ask($anna, 'GET', "$at/history");
$entries = $list['rows'] ?? [];
$is('the record', [200, true], [$code, count($entries) >= 4]);
$first = DB::table('startup_history')->where(['server_id' => $one->id, 'what' => 'first'])->value('id');
$is('an earlier one, to look at first', [200, ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-jar {{SERVER_JARFILE}}']], [($got = $ask($ben, 'POST', "$at/from", ['entry' => $first]))[0], $got[1]['pieces'] ?? $got[1]]);
$other = $server('other', $eve);
DB::table('startup_history')->insert(['server_id' => $other->id, 'egg_id' => 1, 'what' => 'first', 'command' => 'java -Dpw=of-eve -jar x.jar', 'facts' => '[]', 'at' => 1]);
$got = $ask($anna, 'POST', "$at/from", ['entry' => DB::table('startup_history')->max('id')]);
$is('never one of another server', [true, false], [$got[0] >= 400, str_contains($got[2], 'of-eve')]);
$is('the original', [200, JAVA], [$ask($ben, 'POST', "$at/original", ['seen' => $draft()['seen']])[0], $fresh()->startup]);

// Variables.
$put = fn (User $who, array $more): mixed => ($got = $ask($who, 'PUT', "$at/variables", $more + ['value' => 'v', 'secret' => false, 'new' => true]))[0] === 200 ? 200 : ($got[1]['word'] ?? $got[0]);
$is('variables', [200, 200, 'name_there', 'name', 'name_egg', 'name', 'variable_signs'], [$put($ben, ['name' => 'MY_ONE']), $put($ben, ['name' => 'MY_KEY', 'value' => 'streng-geheim', 'secret' => true]), $put($ben, ['name' => 'MY_ONE']), $put($ben, ['name' => 'LD_PRELOAD']), $put($ben, ['name' => 'SECRET_KEY']), $put($ben, ['name' => 'a;b']), $put($ben, ['name' => 'LINE_S', 'value' => "a\nb"])]);
$is('a secret one is never shown again', false, str_contains($ask($anna, 'GET', "$at/variables")[2].$ask($anna, 'GET', $at)[2].$ask($root, 'GET', $at)[2].$ask($anna, 'GET', "$at/history")[2], 'streng-geheim'));
$is('in the command only a plain one', ['name_closed', 200], [$ask($ben, 'PUT', $at, $draft(['pieces' => ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-jar {{SERVER_JARFILE}}', '--world {{MY_KEY}}']]))[1]['word'] ?? null, $ask($ben, 'PUT', $at, $draft(['pieces' => ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-jar {{SERVER_JARFILE}}', '--world {{MY_ONE}}']]))[0]]);
$is('there it is a word', JAVA.' --world v', $fresh()->startup);
$is('used: no sign gets in through its value, it cannot become secret or go', ['used_signs', 'used_signs', 'used_secret', 'used'], [$put($ben, ['name' => 'MY_ONE', 'value' => 'a; id', 'new' => false]), $put($ben, ['name' => 'MY_ONE', 'value' => '-x', 'new' => false]), $put($ben, ['name' => 'MY_ONE', 'secret' => true, 'new' => false]), $ask($ben, 'DELETE', "$at/variables/MY_ONE")[1]['word'] ?? null]);
$is('a new value goes into the command', [200, JAVA.' --world w'], [$put($ben, ['name' => 'MY_ONE', 'value' => 'w', 'new' => false]), $fresh()->startup]);
$is('gone', [200, ['MY_ONE']], [$ask($ben, 'DELETE', "$at/variables/MY_KEY")[0], array_keys(Own::of($one))]);

// Presets.
[$code, $sets] = $ask($anna, 'GET', "$at/presets");
$is('sets', 200, $code);
$is('one of one\'s own', 200, ($got = $ask($anna, 'POST', "$at/presets", $draft(['name' => 'Mine'])))[0] === 200 ? 200 : $got[2]);
$mine = (int) DB::table('startup_presets')->value('id');
$is('nobody else sees or takes it', [false, true], [str_contains($ask($ben, 'GET', "$at/presets")[2], 'Mine'), $ask($ben, 'DELETE', "$at/presets/$mine")[0] >= 400]);
$set = fn (string $text, string $name = 'Ours'): array => ['name' => $name, 'about' => 'For all', 'family' => 'java', 'egg' => null, 'text' => $text];
$is('for all, from administrators only', [403, 200, 'preset_piece', 'preset_piece'], [$ask($anna, 'POST', "$admin/presets", $set('-XX:+UseG1GC'))[0], $ask($root, 'POST', "$admin/presets", $set('-XX:+UseG1GC -Xss1M'))[0], $ask($root, 'POST', "$admin/presets", $set('$(id)'))[1]['word'] ?? null, $ask($root, 'POST', "$admin/presets", $set('-javaagent:x.jar'))[1]['word'] ?? null]);
$is('people see it', true, str_contains($ask($ben, 'GET', "$at/presets")[2], 'Ours'));

// States, and the panel's own word about them.
foreach (['suspended', 'installing', 'install_failed'] as $state) {
    DB::table('servers')->where('id', $one->id)->update(['status' => $state] + ($state === 'suspended' ? [] : ['installed_at' => null]));
    $is("$state: no change", true, $ask($anna, 'PUT', $at, $draft())[0] >= 400);
}
DB::table('servers')->where('id', $one->id)->update(['status' => null, 'installed_at' => now()]);

// Administrators.
$paths = [['GET', ''], ['GET', '/servers'], ['GET', '/eggs/1'], ['GET', '/presets'], ['PUT', '/options'], ['PUT', '/eggs/1'], ['DELETE', '/eggs/1'], ['POST', "/servers/$one->id/original"], ['POST', '/presets']];
$is('closed to people', [403], array_values(array_unique(array_map(fn (array $path): int => $ask($anna, $path[0], $admin.$path[1])[0], $paths))));
[$code, , $raw] = $ask($root, 'GET', "$admin/servers");
$is('who runs something else', [200, true, false], [$code, str_contains($raw, $one->name), str_contains($raw, 'geheim-4711')]);
$rules = ['open' => true, 'trial' => false, 'words' => true, 'images' => true, 'own' => true, 'rest' => 'fixed', 'pieces' => ['java.xmx' => 'open', 'nonsense' => 'open'], 'never' => ['-Dbad']];
$is('rules', [200, ['java.xmx' => 'open'], 'fixed'], [$ask($root, 'PUT', "$admin/eggs/1", $rules)[0], Rules::for(1)->get('pieces'), Rules::for(1)->get('rest')]);
$is('bad rules', [422, 422], [$ask($root, 'PUT', "$admin/eggs/1", ['rest' => 'x'] + $rules)[0], $ask($root, 'PUT', "$admin/eggs/1", ['never' => ['a b']] + $rules)[0]]);
$is('general ones', [200, 200, false], [$ask($root, 'PUT', "$admin/eggs/0", $rules)[0], $ask($root, 'DELETE', "$admin/eggs/1")[0], Rules::for(1)->own]);
DB::table('startup_rules')->delete();
$opened();
$is('put back by an administrator, only what was seen', ['changed', 200, JAVA], [$ask($root, 'POST', "$admin/servers/$one->id/original", ['command' => 'x'])[1]['word'] ?? null, $ask($root, 'POST', "$admin/servers/$one->id/original", ['command' => $fresh()->startup])[0], $fresh()->startup]);
// Left behind by an extension that is gone.
$doors = Startup\Front::KNOWN['palworld'][1];
DB::table('servers')->where('id', $one->id)->update(['startup' => $doors.JAVA]);
$row = array_values(array_filter($ask($root, 'GET', "$admin/servers")[1]['rows'], fn (array $row): bool => $row['id'] === $one->id))[0] ?? null;
$is('the list says so', [['palworld'], 'gone', true], [array_column($row['left'] ?? [], 'id'), $row['left'][0]['state'] ?? null, ($row['command'] ?? 1) === ($row['original'] ?? 2)]);
$is('the page too, and only administrators take it out', [false, true, 403, $doors.JAVA], [$ask($anna, 'GET', $at)[1]['fronts'][0]['out'], $ask($root, 'GET', $at)[1]['fronts'][0]['out'], $ask($anna, 'DELETE', "$admin/servers/$one->id/front/palworld")[0], $fresh()->startup]);
$is('back to the egg leaves it', [200, $doors.JAVA], [$ask($anna, 'POST', "$at/original", ['seen' => $draft()['seen']])[0], $fresh()->startup]);
$is('taken out', [200, JAVA, 'gone'], [$ask($root, 'DELETE', "$admin/servers/$one->id/front/palworld")[0], $fresh()->startup, $ask($root, 'DELETE', "$admin/servers/$one->id/front/palworld")[1]['word'] ?? null]);
$is('options', [200, 422], [$ask($root, 'PUT', "$admin/options", ['minutes' => 3, 'keep' => 30, 'removed' => 'keep'])[0], $ask($root, 'PUT', "$admin/options", ['minutes' => 0, 'keep' => 30, 'removed' => 'x'])[0]]);
DB::table('users')->where('id', $anna->id)->update(['language' => 'ar']);
$is('answers in the language of the person', 1, preg_match('/\p{Arabic}/u', json_encode($ask($anna, 'GET', $at)[1], JSON_UNESCAPED_UNICODE)));
$end();
