<?php

// The extension at work on a panel of its own, with a node that answers from a list: saving, the trial and its ways back, own variables, neighbours, leaving.
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Servers\EnvironmentService;
use Startup\Keep;
use Startup\Leaving;
use Startup\Names;
use Startup\Options;
use Startup\Own;
use Startup\Page;
use Startup\Place;
use Startup\Trial;

require __DIR__.'/tools.php';
[$anna, $ben, $root] = [$person('anna'), $person('ben', false, 'ar'), $person('root', true)];
$one = $server('one', $anna);
$fresh = fn (): Server => Server::query()->findOrFail($one->id);
$place = fn (): Place => new Place($fresh());
$raws = ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-XX:+UseG1GC', '-jar {{SERVER_JARFILE}}'];
$new = 'java -Xms128M -XX:MaxRAMPercentage=95.0 -XX:+UseG1GC -jar {{SERVER_JARFILE}}';
$last = fn (): object => DB::table('startup_trials')->orderByDesc('id')->first();
$what = fn (): array => DB::table('startup_history')->where('server_id', $one->id)->orderBy('id')->pluck('what')->all();
$heard = [];
Event::listen('byteprint.job', function (array $job) use (&$heard): void {
    $heard[] = $job;
});
/** Turns the clock and looks. */
$pass = function (int $seconds, ?string $state = null, ?int $up = null) use (&$later, $node, $last): ?object {
    $later += $seconds;
    [$node->state, $node->up] = [$state ?? $node->state, $up ?? match (true) {
        $state === 'starting' => 1000,
        in_array($state ?? $node->state, ['running', 'starting'], true) => $node->up + $seconds * 1000,
        default => 0,
    }];
    Trial::minute();

    return $last();
};

// Saving.
$is('nothing kept for a server nobody touched', [null, 0], [$place()->row, DB::table('startup_history')->count()]);
Keep::put($fresh(), $anna, $new, null, 'saved');
$is('the panel has it, and the first is kept', [$new, ['first', 'saved']], [$fresh()->startup, $what()]);
$is('the variables of the egg are as they were', 0, DB::table('server_variables')->where('server_id', $one->id)->where('variable_value', '!=', '')->whereNotIn('variable_value', ['server.jar', '3', 'Hi $(id)', 'geheim-4711'])->count());
$is('the activity has it without the command', [1, false], [DB::table('activity_logs')->where('event', 'server:start-command.saved')->count(), str_contains((string) DB::table('activity_logs')->where('event', 'server:start-command.saved')->value('properties'), 'java')]);
Keep::put($fresh(), $anna, JAVA, null, 'original');
$is('and back', [JAVA, true], [$fresh()->startup, $place()->command === $place()->original]);
$is('its image too', 'ghcr.io/pterodactyl/yolks:java_21', (function () use ($fresh, $anna, $new): string {
    Keep::put($fresh(), $anna, $new, 'ghcr.io/pterodactyl/yolks:java_21', 'saved');

    return $fresh()->image;
})());
Keep::put($fresh(), $anna, JAVA, 'ghcr.io/pterodactyl/yolks:java_25', 'saved');

// A trial that goes well.
$node->state = 'offline';
$id = Trial::start($place(), $anna, $raws, null, 2);
$is('begun: the command is in, the server was started', [$new, ['start'], 'begin'], [$fresh()->startup, $node->signals, $last()->phase]);
$is('meanwhile nobody changes anything', 'trial_on', Keep::busy($fresh())?->word);
$is('and other extensions are told that we work', ['startup'], array_column(array_merge(...array_filter(Event::dispatch('byteprint.working', [$fresh(), 'apps']) ?? [], is_array(...))), 'extension'));
$is('a second trial waits', 'trial_on', $word(fn () => Keep::alone($fresh(), fn () => Keep::busy($fresh()) !== null && throw Keep::busy($fresh()))));
$is('starting', 'starting', $pass(3, 'starting')->phase);
$is('up, but not yet good', 'up', $pass(30, 'running', 0)->phase);
$is('not before it held', 'up', $pass(10)->phase);
$end1 = $pass(15);
$is('good, and the command stays', ['over', 'good', $new], [$end1->phase, $end1->result, $fresh()->startup]);
$is('how long it took', true, $end1->took >= 28 && $end1->took <= 32);
$is('no signal but the start', ['start'], $node->signals);

// One that falls: the log is kept, the old command is back, the server runs with it.
$bad = [...array_slice($raws, 0, 3), '-XX:+AlwaysPreTouch', $raws[3]];
$node->signals = [];
[$node->state, $node->up] = ['running', 9000000];
Trial::start($place(), $anna, $bad, null, 2);
$is('a running server is started anew', ['restart'], $node->signals);
$is('the old process does not count as up', 'begin', $pass(5, 'running', 9005000)->phase);
$pass(3, 'stopping');
$pass(3, 'starting');
$node->log = ['[init] x', "Unrecognized VM option 'AlwaysPreTouch'", 'Error: Could not create the Java Virtual Machine.'];
$is('off once is not enough: Wings starts it once more by itself', 'starting', $pass(3, 'offline')->phase);
$pass(5, 'offline');
$is('the old command is back, and the start waits for a Stop we may not have heard of', ['back', $new, ['restart']], [$last()->phase, $fresh()->startup, $node->signals]);
$is('not too early', 'back', $pass(40, 'offline')->phase);
$gone = $pass(40, 'offline');
$is('back: the command that worked, and started', ['over', 'back', 'ended', $new, ['restart', 'start']], [$gone->phase, $gone->result, $gone->why, $fresh()->startup, $node->signals]);
$is('the log says why', ['flag', true], [$gone->said, str_contains($gone->log, 'AlwaysPreTouch')]);
$is('the record', ['trial', 'back'], array_slice($what(), -2));
$shown = Trial::show($place(), $anna);
$is('the page shows it, to people who may not see the console without the log', [true, null], [str_contains((string) $shown['log'], 'Unrecognized'), (function () use ($guest, $fresh, $ben, $place): ?string {
    $guest($fresh(), $ben, ['startup.read']);

    return Trial::show($place(), $ben)['log'];
})()]);

// Up, and down again before it held.
[$node->signals, $node->state] = [[], 'offline'];
Trial::start($place(), $anna, $bad, null, 5);
$pass(5, 'starting');
$pass(5, 'running', 0);
$pass(5, 'offline');
$is('up and down again', ['back', 'ended', $new], [$pass(5, 'offline')->result, $last()->why, $fresh()->startup]);
$is('a server that was off stays off', ['start'], $node->signals);

// Never up in time.
[$node->signals, $node->state] = [[], 'offline'];
Trial::start($place(), $anna, $bad, null, 1);
$pass(5, 'starting', 0);
$is('the node fetches the image for four minutes: that is not its time', ['starting', null], [$pass(240, 'starting', 0)->phase, $last()->why]);
$pass(5, 'starting', 900);
$is('it has its time', 'starting', $pass(50)->phase);
$is('then the command is back first, and the server is asked to stop', ['back', 'time', $new, ['start', 'stop']], [$pass(15)->phase, $last()->why, $fresh()->startup, $node->signals]);
$pass(30);
$is('not yet ended by force', ['start', 'stop'], $node->signals);
$pass(40);
$is('then by force', ['start', 'stop', 'kill'], $node->signals);
$is('over', ['over', 'back'], [$pass(5, 'offline')->phase, $last()->result]);

// Somebody presses Stop.
[$node->signals, $node->state] = [[], 'running'];
$node->up = 5000000;
Trial::start($place(), $anna, $bad, null, 5);
$pass(5, 'starting', 0);
DB::table('activity_logs')->insert(['event' => 'server:power.stop', 'ip' => '1.1.1.1', 'properties' => '[]', 'timestamp' => \Illuminate\Support\Carbon::createFromTimestamp($began + $later)]);
DB::table('activity_log_subjects')->insert(['activity_log_id' => DB::table('activity_logs')->max('id'), 'subject_id' => $one->id, 'subject_type' => $one->getMorphClass()]);
$pass(5, 'offline');
$pass(5, 'offline');
$is('stopped by hand: the old command, and not started again', ['stopped', 'stopped', $new, ['restart']], [$last()->why, $last()->result, $fresh()->startup, $node->signals]);
DB::table('activity_log_subjects')->delete();
$log = function (string $event, int $at) use ($one): void {
    DB::table('activity_logs')->insert(['event' => $event, 'ip' => '1.1.1.1', 'properties' => '[]', 'timestamp' => \Illuminate\Support\Carbon::createFromTimestamp($at)]);
    DB::table('activity_log_subjects')->insert(['activity_log_id' => DB::table('activity_logs')->max('id'), 'subject_id' => $one->id, 'subject_type' => $one->getMorphClass()]);
};
$late = function () use ($began, &$later, $node, $place, $anna, $bad, $pass): int {
    [$node->signals, $node->state, $node->up] = [[], 'running', 5000000];
    Trial::start($place(), $anna, $bad, null, 5);
    $pass(5, 'starting', 0);
    $pass(5, 'offline');
    $pass(5, 'offline');

    return $began + $later - 8;
};
$pressed = $late();
$is('off, and nobody knows of a Stop', 'back', $pass(30, 'offline')->phase);
$log('server:power.stop', $pressed);
$is('Wings tells of the Stop only now: not started again', ['stopped', 'stopped', $new, ['restart']], [$pass(5, 'offline')->result, $last()->why, $fresh()->startup, $node->signals]);
DB::table('activity_log_subjects')->delete();
$pressed = $late();
$log('server:power.stop', $pressed);
$log('server:power.start', $pressed + 3);
$is('stopped, and then started again by hand: that one counts', ['over', 'back', ['restart']], [$pass(5, 'running', 1000)->phase, $last()->result, $node->signals]);
DB::table('activity_log_subjects')->delete();
$late();
$is('Wings starts it by itself after a crash: left alone', ['over', 'back', ['restart']], [$pass(20, 'starting', 0)->phase, $last()->result, $node->signals]);

// The node.
$node->dead = true;
$count = DB::table('startup_trials')->count();
$is('a node that does not answer: nothing was changed', ['node', $new, $count], [$word(fn () => Trial::start($place(), $anna, $bad, null, 2)), $fresh()->startup, DB::table('startup_trials')->count()]);
$node->dead = false;
$node->state = 'starting';
$is('a server between two states', 'moving', $word(fn () => Trial::start($place(), $anna, $bad, null, 2)));
$node->state = 'offline';
$is('somebody who may not start it', 'power', $word(fn () => Trial::start($place(), $ben, $bad, null, 2)));
Trial::start($place(), $anna, $bad, null, 1);
$node->dead = true;
$is('the node goes away meanwhile: it is waited for', 'begin', $pass(30)->phase);
$is('in the end the command is right again', ['back', $new], [$pass(700)->phase, $fresh()->startup]);
$node->dead = false;
$is('and when the node is there again, so is the end', 'over', $pass(60, 'offline')->phase);
[$node->signals, $node->state, $node->refuses] = [[], 'offline', true];
Trial::start($place(), $anna, $bad, null, 1);
$node->refuses = false;
$is('Wings refuses the start: back at once', [$new, 'power'], [$fresh()->startup, $last()->why]);
$pass(1, 'offline');
$is('and over', 'over', $last()->phase);

// Other people meanwhile.
$node->state = 'offline';
Trial::start($place(), $anna, $bad, null, 2);
$pass(3, 'starting');
DB::table('servers')->where('id', $one->id)->update(['startup' => 'java -jar by-hand.jar']);
$is('an administrator wrote another command meanwhile: it is left', ['outside', 'java -jar by-hand.jar'], [$pass(3)->result, $fresh()->startup]);
DB::table('servers')->where('id', $one->id)->update(['startup' => $new]);
$node->state = 'offline';
Trial::start($place(), $anna, $bad, null, 2);
DB::table('servers')->where('id', $one->id)->update(['status' => 'suspended']);
$is('suspended meanwhile: the command is right again, no start', ['state', $new], [$pass(3)->result, $fresh()->startup]);
DB::table('servers')->where('id', $one->id)->update(['status' => null]);
Trial::start($place(), $anna, $bad, null, 2);
$pass(3, 'starting');
Trial::cancel($fresh());
$is('ended by hand', ['hand', $new], [$last()->why, $fresh()->startup]);
$pass(5, 'offline');
$is('an image is tried and goes back with it', ['ghcr.io/pterodactyl/yolks:java_17', 'ghcr.io/pterodactyl/yolks:java_25'], (function () use ($place, $anna, $raws, $fresh, $pass): array {
    Trial::start($place(), $anna, $raws, 'ghcr.io/pterodactyl/yolks:java_17', 2);
    $with = $fresh()->image;
    $pass(3, 'starting');
    $pass(3, 'offline');
    $pass(5, 'offline');

    return [$with, $fresh()->image];
})());
$is('nothing is left open', 0, DB::table('startup_trials')->where('phase', '!=', 'over')->count());
$before = $node->asked;
Trial::minute();
$is('no trial, no question to any node', $before, $node->asked);

// Two at once.
$is('another extension works on it', 'busy', $word(function () use ($one): void {
    $lock = Cache::lock("byteprint:working:$one->uuid", 60);
    $lock->get();
    try {
        Keep::alone($one, fn () => null);
    } finally {
        $lock->release();
    }
}));

// Variables of one's own.
Own::put($one, 'MAP_NAME', 'island', false);
Own::put($one, 'TOKEN', 'sehr geheim $(x)', true);
$env = fn (): array => app(EnvironmentService::class)->forServer($fresh());
$is('the program gets them, beside those of the egg', ['island', 'sehr geheim $(x)', 'server.jar'], [$env()['MAP_NAME'] ?? null, $env()['TOKEN'] ?? null, $env()['SERVER_JARFILE'] ?? null]);
Keep::put($fresh(), $anna, "$new --world {{MAP_NAME}}", null, 'saved');
$is('in the command stands the value, on the page the name', ["$new --world island", "$new --world {{MAP_NAME}}"], [$fresh()->startup, $place()->command]);
Own::put($one, 'MAP_NAME', 'desert', false);
Keep::again($fresh(), $place()->command);
$is('a new value', ["$new --world desert", "$new --world {{MAP_NAME}}"], [$fresh()->startup, $place()->command]);
DB::table('servers')->where('id', $one->id)->update(['startup' => "$new --world other"]);
$is('changed outside: what the panel has counts', "$new --world other", $place()->command);
DB::table('servers')->where('id', $one->id)->update(['startup' => "$new --world desert"]);
DB::table('egg_variables')->insert(['egg_id' => 1, 'name' => 'Map', 'description' => '', 'env_variable' => 'MAP_NAME', 'default_value' => 'of-the-egg', 'user_viewable' => 1, 'user_editable' => 1, 'rules' => 'string', 'created_at' => now(), 'updated_at' => now()]);
$is('the egg gets a variable of that name: the egg counts', 'of-the-egg', $env()['MAP_NAME'] ?? null);
DB::table('egg_variables')->where('env_variable', 'MAP_NAME')->delete();
$is('kept locked in the database', false, str_contains((string) DB::table('startup_variables')->where('name', 'TOKEN')->value('value'), 'geheim'));
$page = json_encode(Page::whole($place(), $root), JSON_UNESCAPED_UNICODE);
$is('never in an answer: secret ones, and what the egg hides, not for administrators either', [false, false], [str_contains($page, 'sehr geheim'), str_contains($page, 'geheim-4711')]);
$is('the names the panel and the egg use are taken', ['name', 'name_egg', 'name_script'], [Own::barred($fresh(), 'STARTUP'), Own::barred($fresh(), 'LEVEL'), Own::barred($fresh(), 'INSTALL_TOKEN')]);

// What the panel says with every page of a server: remembered for a minute, and never an old answer after a change.
$said = fn (): int => Startup\StartupProvider::said($anna, $fresh())['bad'];
$line = $fresh()->startup;
$is('nothing wrong', 0, $said());
DB::table('servers')->where('id', $one->id)->update(['startup' => 'java -Xmx9G -jar {{SERVER_JARFILE}}']);
$is('a command that cannot start', 1, $said());
DB::enableQueryLog();
DB::flushQueryLog();
$said();
$is('the second time hardly anything is asked', true, count(DB::getQueryLog()) <= 4);
DB::disableQueryLog();
DB::table('servers')->where('id', $one->id)->update(['startup' => 'java -Xmx3G -jar {{SERVER_JARFILE}} --port {{MY_PORT}}']);
$is('a name nobody knows', 1, $said());
Own::put($one, 'MY_PORT', '30001', false);
$is('known at once, not after a minute', 0, $said());
Own::drop($one, 'MY_PORT');
DB::table('servers')->where('id', $one->id)->update(['startup' => $line]);

// The egg.
DB::table('eggs')->where('id', 1)->update(['startup' => JAVA.' nogui']);
$is('the administrator changed the egg: the page says so, the server keeps its command', [true, "$new --world desert"], [Page::whole($place(), $anna)['original']['moved'], $fresh()->startup]);
Keep::row($one->id, ['original' => $place()->original]);
$is('seen', false, Page::whole($place(), $anna)['original']['moved']);
DB::table('eggs')->where('id', 1)->update(['startup' => JAVA]);
DB::table('servers')->where('id', $one->id)->update(['egg_id' => 3, 'startup' => DB::table('eggs')->where('id', 3)->value('startup')]);
$is('another egg: its pieces', 'rust', $place()->line->family);
DB::table('servers')->where('id', $one->id)->update(['egg_id' => 1, 'startup' => $new]);

// What another extension put in front.
[$doors, $jobs] = array_column(array_reverse(Startup\Front::KNOWN), 1);
$is('neither of them is on this panel', ['gone', 'gone'], [Startup\Front::state('palworld'), Startup\Front::state('factorio')]);
Keep::put($fresh(), $anna, $new, null, 'saved');
$count = DB::table('startup_history')->where('server_id', $one->id)->count();
$panel = $fresh();
app(Pterodactyl\Contracts\Servers\UpdatesServerStartup::class)->update($panel, ['startup' => $doors.$new, 'skip_scripts' => false, 'environment' => []], Pterodactyl\Models\User::USER_LEVEL_ADMIN);
$is('it is no change of the command', $count, DB::table('startup_history')->where('server_id', $one->id)->count());
Keep::put($fresh(), $anna, $place()->origin(), null, 'original');
$is('back to the egg: it stays', [$doors.JAVA, true], [$fresh()->startup, Page::whole($place(), $anna)['original']['same']]);
$node->state = 'offline';
Trial::start($place(), $anna, $bad, null, 2);
$is('a trial has it in front', true, str_starts_with($fresh()->startup, $doors.'java'));
DB::table('servers')->where('id', $one->id)->update(['startup' => Startup\Front::bare($fresh()->startup)]);
$is('taken away in the middle of a trial: the trial goes on', 'starting', $pass(3, 'starting')->phase);
Trial::cancel($fresh());
$pass(5, 'offline');
$is('and what comes back has it neither', JAVA, $fresh()->startup);
DB::table('servers')->where('id', $one->id)->update(['startup' => $jobs.$new]);
$is('a picture of a map that nobody is there to end holds nothing up', null, Keep::busy($fresh())?->word);
DB::table('servers')->where('id', $one->id)->update(['startup' => $new]);

// A server and a person that go.
$two = $server('two', $anna);
Keep::put($two, $anna, $new, null, 'saved');
Own::put($two, 'X_Y', '1', false);
event('eloquent.deleted: '.Server::class, $two);
$is('a deleted server leaves nothing', [0, 0, 0], [DB::table('startup_history')->where('server_id', $two->id)->count(), DB::table('startup_variables')->where('server_id', $two->id)->count(), DB::table('startup_servers')->where('server_id', $two->id)->count()]);
DB::table('servers')->where('id', $two->id)->delete();

// Every word of a trial, in every language.
$bare = [];
app()->setLocale('en');
$is('memory with its comma, a port without', ['92,160 MB is more than the 2,560 MB of this server. It will be ended as soon as it uses them.', true],
    [Startup\Words::warn('heap_over', ['heap' => 92160, 'limit' => 2560]), str_contains(Startup\Words::warn('range', ['least' => 1, 'most' => 65535]), '65535')]);
foreach (Startup\Words::LANGUAGES as $language) {
    foreach (DB::table('startup_trials')->distinct()->pluck('why')->filter()->all() as $why) {
        str_contains((string) file_get_contents(dirname(__DIR__)."/resources/lang/$language/ui.php"), $why) ?: $bare[] = "$language $why";
    }
}
$is('each reason has its words', [], $bare);

// Away with it.
$node->state = 'offline';
Trial::start($place(), $anna, $bad, null, 5);
Leaving::off();
$is('switched off in the middle of a trial: the command that worked', [$new, 0], [$fresh()->startup, DB::table('startup_trials')->where('phase', '!=', 'over')->count()]);
$three = $server('three', $anna);
Keep::put($three, $anna, $new, null, 'saved');
DB::table('servers')->where('id', $three->id)->update(['startup' => 'java -jar mine.jar']);
$four = $server('four', $anna);
Keep::put($four, $anna, $new, null, 'saved');
DB::table('servers')->where('id', $four->id)->update(['startup' => $doors.$new]);
Keep::put($fresh(), $anna, "$new --world {{MAP_NAME}}", null, 'saved');
$copy = json_encode(DB::table('startup_servers')->get());
Options::save(['removed' => 'keep'] + array_intersect_key(Options::all(), Options::START));
Leaving::gone();
$is('removed: the command stays and has no name of ours in it', "$new --world desert", $fresh()->startup);
$is('nothing of ours is left', [], array_values(array_filter(['trials', 'history', 'variables', 'presets', 'rules', 'servers', 'options'], fn (string $table): bool => Schema::hasTable("startup_$table"))));
(require glob(dirname(__DIR__).'/database/migrations/*.php')[0])->up();
Options::save(['minutes' => 5, 'keep' => 365, 'removed' => 'original']);
foreach (json_decode($copy, true) as $row) {
    DB::table('startup_servers')->insert($row);
}
Leaving::gone();
$is('or the original comes back, but not over what somebody wrote by hand', [JAVA, 'java -jar mine.jar', $doors.JAVA], [$fresh()->startup, Server::query()->findOrFail($three->id)->startup, Server::query()->findOrFail($four->id)->startup]);
$end();
