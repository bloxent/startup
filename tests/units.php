<?php

// The command taken apart and judged, without any address: reading, words, attacks, checks against what Java really said.
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Startup\Catalogue;
use Startup\Checks;
use Startup\Judge;
use Startup\Keep;
use Startup\Line;
use Startup\Log;
use Startup\Piece;
use Startup\Place;
use Startup\Presets;
use Startup\Rules;
use Startup\Safe;
use Startup\Words;

require __DIR__.'/tools.php';
$anna = $person('anna');
$one = $server('one', $anna);
$place = new Place($one);

// Nothing is lost while a command is taken apart: before + pieces + after is the command.
$real = [
    JAVA, 'java -Xmx{{SERVER_MEMORY}}M -Dterminal.jline=false -jar server.jar nogui',
    'java -Xms128M -XX:MaxRAMPercentage=95.0 -Dterminal.jline=false -Dterminal.ansi=true $( [[ ! -f unix_args.txt ]] && printf %s "-jar {{SERVER_JARFILE}}" || printf %s "@unix_args.txt" )',
    'if [[ -d .git ]] && [[ {{AUTO_UPDATE}} == "1" ]]; then git pull; fi; if [[ ! -z ${NODE_PACKAGES} ]]; then /usr/local/bin/npm install ${NODE_PACKAGES}; fi; /usr/local/bin/node /home/container/{{JS_FILE}} ${NODE_ARGS}',
    'if [[ -d .git ]] && [[ "{{AUTO_UPDATE}}" == "1" ]]; then git pull; fi; if [[ ! -z "{{PY_PACKAGES}}" ]]; then pip install -U --prefix .local {{PY_PACKAGES}}; fi; /usr/local/bin/python /home/container/{{PY_FILE}}',
    './RustDedicated -batchmode +server.port {{SERVER_PORT}} +server.hostname \"{{HOSTNAME}}\" +server.level \"{{LEVEL}}\" $( [ -z ${MAP_URL} ] && printf %s "+server.worldsize \"{{WORLD_SIZE}}\"" )',
    './srcds_run -game garrysmod -console -port {{SERVER_PORT}} +ip 0.0.0.0 +map {{SRCDS_MAP}} -strictportbind -norestart',
    './ShooterGame/Binaries/Linux/ShooterGameServer {{SERVER_MAP}}?listen?SessionName="{{SESSION_NAME}}"?Port={{SERVER_PORT}} -server -log & until echo "x"; do sleep 1; done; rcon -a 127.0.0.1',
    'export LD_LIBRARY_PATH="./linux64"; ./valheim_server.x86_64 -nographics -batchmode -name "{{SERVER_NAME}}" -port {{SERVER_PORT}} -world "{{WORLD}}" -password "{{PASSWORD}}" -public {{PUBLIC_SERVER}}',
    './TerrariaServer.bin.x86_64 -config serverconfig.txt', '/home/container/Pal/Binaries/Linux/PalServer-Linux-Shipping Pal -port={{SERVER_PORT}} -players=32 -useperfthreads',
    './bedrock_server', 'node index.js', 'echo "a b" && ls', "java\t-Xmx1G   -jar a.jar", 'java -jar "my server.jar"', '', '   ', 'java', "java -jar 'x", '$(cat start)', 'python3 -u main.py --a "b c"',
];
foreach ($real as $command) {
    $line = Line::read($command);
    $whole = $line->family === null ? $line->before : $line->with($line->words);
    $is('nothing lost: '.mb_substr($command, 0, 60), preg_replace('/\s+/', ' ', trim($command)), preg_replace('/\s+/', ' ', trim($whole)));
    $line->family === null || $is('read again it is the same: '.mb_substr($command, 0, 50), [$line->words, $line->before, $line->after], [($two = Line::read($whole))->words, $two->before, $two->after]);
}
$is('programs', ['java', 'java', 'java', 'node', 'python', 'rust', 'source', 'ark', 'valheim', 'terraria', 'palworld'], array_map(fn (string $one): ?string => Line::read($one)->family, array_slice($real, 0, 11)));

// Every name has a sentence, in every language, and no sentence is a name.
$bare = [];
foreach (Words::LANGUAGES as $language) {
    foreach ([...Catalogue::ids(), ...Catalogue::SPECIAL] as $id) {
        $said = Words::say(str_replace('.', '_', $id), [], $language, 'pieces');
        str_contains($said, 'ext-startup') || str_contains($said, 'pieces.') ? $bare[] = "$language $id" : null;
    }
    $php = implode('', array_map(file_get_contents(...), glob(dirname(__DIR__).'/php/*.php')));
    preg_match_all("/new Refused\\('(\\w+)'/", $php, $no);
    preg_match_all("/refuse\\('(\\w+)'/", $php, $more);
    foreach (array_unique([...$no[1], ...$more[1], 'name', 'name_egg', 'name_script']) as $key) {
        str_starts_with(Words::say("no.$key", [], $language), 'ext-startup') ? $bare[] = "$language no.$key" : null;
    }
    preg_match_all("/say\\('(?:bad|look)', '(\\w+)'/", $php, $warn);
    foreach (array_unique([...$warn[1], 'twice', 'twice_other', 'locked', 'locked_late']) as $key) {
        str_starts_with(Words::say($key, [], $language, 'warn'), 'ext-startup') ? $bare[] = "$language warn $key" : null;
    }
}
$is('every word has its sentence', [], $bare);

// What nobody gets into a command.
$raws = array_map(fn (Piece $one): string => $one->raw, $place->pieces);
$is('the pieces of Paper', ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-jar {{SERVER_JARFILE}}'], $raws);
$is('as it is, it may stay', $raws, Judge::take($place, $raws, false));
DB::table('startup_rules')->insert(['egg_id' => 1, 'value' => json_encode(['words' => true, 'pieces' => array_fill_keys([...Catalogue::ids(), 'main', 'variable'], 'open')])]);
$open = new Place($one);
$attacks = ['; id', '-Xmx1G; id', '-Xmx1G;id', '-Xmx$(id)', '-Xmx`id`', "-Xmx1G\nid", "-Xmx1G\r", "-Xmx1G\0", '-Xmx1G && id', '-Xmx1G|id', '-Xmx1G>x', '-Xmx1G<x', '-Xmx1G&', '"-Xmx1G"', "'-Xmx1G'", '\"', '-Xmx1G\\', '${PATH}', '$PATH', '-Xmx${IFS}1G', '{{SECRET_KEY}}',
    '-Dx={{SECRET_KEY}}', '-Dx=${SECRET_KEY}', '-Dx=$SECRET_KEY', '{{MOTD}}', '-Dx={{MOTD}}', '{{NOBODY}}', '-Dx={{ SECRET_KEY }}', '-Dx={{SECRET_KEY', '{{server.build.env.SECRET_KEY}}', '-Dx={{P_SERVER_UUID}}{{SECRET_KEY}}', '*', '-Dx=*', '~', '-Dx=~', '-Dx=a#b', '# x', '-Dx=!!', '-Dx=[a]', '-Dx={a,b}', '(id)',
    "-Dx=a\u{00A0}b", "-Dx=\u{202E}x", "-Dx=\u{FF1B}id", "-Dx=\u{2028}x", '-Dx=ä', "-Xmx1G\t-Xms1G", '-Xmx1G  ', ' -Xmx1G', '', ' ', '-Xmx1G -Xms1G', str_repeat('a', 501), '-Dx=%0aid;', "-XX:OnError='id'", '-XX:OnError=id', '-XX:OnOutOfMemoryError=id', '-javaagent:x.jar', '-agentlib:x', '-agentpath:/x', '@evil.txt', '-cp x', '-classpath x', '-Dcom.sun.management.jmxremote',
    '-XX:+UseG1GC id', '-XX:Flags=x', '-XX:VMOptionsFile=x', '-Xmx1G.5', '-Xmx-1G', '-XX:MaxRAMPercentage=101', '-XX:MaxRAMPercentage=0', '-XX:SurvivorRatio=0', '-Djava.library.path=/x -version', '-D{{LEVEL}}', '-XX:{{LEVEL}}', '-X{{LEVEL}}=1'];
$through = [];
foreach ($attacks as $bad) {
    $no = $word(fn () => Judge::take($open, [...$raws, $bad], false));
    $no === null && $through[] = $bad;
    $no = $word(fn () => Judge::take($open, [...$raws, $bad], true));
    $no === null && $through[] = "administrator: $bad";
}
$is('with everything open, nothing of this gets in', [], $through);
// Whatever gets through is plain to any shell: put together at random out of dangerous and plain parts.
mt_srand(7);
$parts = ['-Xmx', '1G', '-D', 'x=', '{{', '}}', 'SERVER_PORT', 'SECRET_KEY', 'LEVEL', '$', '(', ')', '`', ';', ' ', "\n", '"', "'", '\\', '-XX:+', 'UseG1GC', '|', '&', 'nogui', '@', '--', 'a', '9', '{', '}', '*', '#', "\u{200B}"];
$count = $leak = 0;
for ($turn = 0; $turn < 20000; $turn++) {
    $raw = '';
    for ($i = mt_rand(1, 5); $i > 0; $i--) {
        $raw .= $parts[mt_rand(0, count($parts) - 1)];
    }
    try {
        $took = Judge::take($open, [...$raws, $raw], $turn % 2 === 0);
    } catch (Startup\Refused) {
        continue;
    }
    $count++;
    $rest = preg_replace('/\{\{(?:SERVER_PORT|LEVEL)\}\}/', '1', $raw);
    preg_match('/^[A-Za-z0-9_.,:=+@%\/ -]+$/D', $rest) === 1 && count($took) === count($raws) + 1 || in_array($raw, $raws, true) || $leak++;
}
$is('20000 at random: some get through, all of them plain', [true, 0], [$count > 50, $leak]);
$is('the file cannot be taken out', 'no_main', $word(fn () => Judge::take($open, ['-Xms128M'], true)));
$is('something that is fixed not twice', true, $word(fn () => Judge::take($place, [...$raws, '-jar {{SERVER_JARFILE}}'], false)) !== null);
DB::table('startup_rules')->delete();
$is('a word of one\'s own only where it is open', 'unknown', $word(fn () => Judge::take($place, [...$raws, '--mine'], false)));
$is('the file only where it is open', ['fixed', null], [$word(fn () => Judge::take($place, ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-jar other.jar'], false)), $word(fn () => Judge::take($place, ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-jar other.jar'], true))]);
$is('what belongs before the file goes before it', ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-XX:+UseG1GC', '-jar {{SERVER_JARFILE}}', '--port 25565', 'nogui'], Judge::take($place, [...$raws, '--port 25565', '-XX:+UseG1GC', 'nogui'], false));
Rules::save(1, ['words' => true, 'pieces' => ['java.touch' => 'never', 'java.xms' => 'fixed'], 'never' => ['-Dcom']]);
$held = new Place($one);
$is('rules for single pieces', ['never', 'stays', 'never', null], [
    $word(fn () => Judge::take($held, [...$raws, '-XX:+AlwaysPreTouch'], false)), $word(fn () => Judge::take($held, array_slice($raws, 1), false)),
    $word(fn () => Judge::take($held, [...$raws, '-Dcom.x=1'], false)), $word(fn () => Judge::take($held, [...$raws, '-XX:+AlwaysPreTouch'], true)),
]);
Rules::save(1, ['rest' => 'fixed', 'pieces' => ['java.xmx' => 'open']]);
$held = new Place($one);
Rules::save(1, ['words' => true]);
$mine = new Place($one);
$is('settings of one\'s own only where that is open', [null, 'unknown', 'hard'], [$word(fn () => Judge::take($mine, [...$raws, '-Dmine.x=1'], false)), $word(fn () => Judge::take($place, [...$raws, '-Dmine.x=1'], false)), $word(fn () => Judge::take($mine, [...$raws, '-Djava.x=1'], false))]);
$is('all fixed but one', [null, 'fixed'], [$word(fn () => Judge::take($held, [...$raws, '-Xmx1G'], false)), $word(fn () => Judge::take($held, [...$raws, '-XX:+UseG1GC'], false))]);
DB::table('startup_rules')->delete();

// What hides stays hidden.
$rust = new Place($server('rust', $anna, 3));
$shown = implode(' ', array_map(fn (Piece $one): string => $rust->names->fill($one->raw), $rust->pieces));
$is('a hidden value is not shown, a seen one is', [false, true, true], [str_contains($shown, 'pw-hidden'), str_contains($shown, '[hidden]'), str_contains($shown, 'A Server')]);
$name = array_find($rust->pieces, fn (Piece $one): bool => $one->id === 'rust.name');
$given = fn (string $text): ?string => $word(fn () => Judge::take($rust, array_map(fn (Piece $one): string => $one === $name ? "+server.hostname {$rust->quote()}$text{$rust->quote()}" : $one->raw, $rust->pieces), false));
$is('words with spaces only where the egg has quotes, and never an argument in them', [null, 'signs', 'signs', 'signs'], [$given('My good Server'), $given('x\" -a \"'), $given('x $(id)'), $given('x`id`')]);
$is('an argument inside a name', true, $given('x +rcon.password y') !== null);

// Names for variables.
$is('names nobody gets', [], array_values(array_filter(['PATH', 'LD_PRELOAD', 'JAVA_TOOL_OPTIONS', '_JAVA_OPTIONS', 'JDK_JAVA_OPTIONS', 'NODE_OPTIONS', 'PYTHONPATH', 'PYTHONSTARTUP', 'BASH_ENV', 'ENV', 'IFS', 'HOME', 'SHELL', 'STARTUP', 'P_SERVER_UUID', 'SERVER_MEMORY', 'SERVER_PORT', 'GIT_SSH_COMMAND', 'PERL5OPT', 'RUBYOPT', 'a', 'x y', 'X-Y', "X\n", 'BASH_FUNC_x%%', 'PROMPT_COMMAND', '1X', 'LC_ALL;'], fn (string $one): bool => Safe::name($one) && ! in_array($one, Startup\Names::PANEL, true))));
$is('names anybody gets', [true, true, true], [Safe::name('MAP_NAME'), Safe::name('TOKEN'), Safe::name('NODE_ENV')]);

// The checks against what Java itself said (tests/java.txt was written by the real Java 11, 17, 21 and 25).
$wrongs = [];
$tried = 0;
foreach (file(__DIR__.'/java.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $row) {
    if ($row[0] === '#') {
        continue;
    }
    [$java, $starts, $flags] = explode('|', $row);
    $image = "x:java_$java";
    $found = array_filter(Checks::run($place, [$flags, '-jar x.jar'], $image), fn (array $one): bool => $one['level'] === 'bad');
    $tried++;
    ($starts === 'yes') === ($found === []) || $wrongs[] = "$row: ".implode(',', array_column($found, 'word'));
}
$is("we say what Java says, $tried times", [], $wrongs);
$found = fn (array $raws, string $image = 'x:java_21'): array => array_column(Checks::run($place, $raws, $image), 'word');
$is('memory above the limit', ['heap_over'], $found(['-Xmx5G', '-jar x.jar']));
$is('memory with no room', ['heap_tight'], $found(['-Xmx4096M', '-jar x.jar']));
$is('good memory', [], $found(['-Xmx3G', '-jar x.jar']));
$is('nothing about memory', ['heap_unsaid'], $found(['-jar x.jar']));
$is('no unit', true, in_array('heap_none', $found(['-Xmx1024', '-jar x.jar']), true));
$is('two collectors', true, in_array('collectors', $found(['-Xmx3G', '-XX:+UseG1GC', '-XX:+UseZGC', '-jar x.jar']), true));
$is('an unknown name', true, in_array('name_unknown', $found(['-Xmx3G', '-Dx={{NOBODY}}', '-jar x.jar']), true));
$is('behind the file', ['behind_jar'], $found(['-Xmx3G', '-jar x.jar', '-Dx=1']));
$is('a port of somebody else', ['port'], $found(['-Xmx3G', '-jar x.jar', '--port 1']));
$is('a file that is not there', ['file'], array_column(Checks::run($place, ['-Xmx3G', '-jar x.jar'], null, fn (string $path): bool => false), 'word'));
$is('a file nobody could look for', [], array_column(Checks::run($place, ['-Xmx3G', '-jar x.jar'], null, fn (string $path): ?bool => null), 'word'));
// Every repair repairs: what it was about is gone, and nothing worse came.
$left = [];
foreach ([['-Xmx5G', '-jar x.jar'], ['-Xmx4096M', '-Xms4096M', '-jar x.jar'], ['-Xmx1024', '-jar x.jar'], ['-jar x.jar'], ['-Xmx1G', '-Xms2G', '-jar x.jar'], ['-Xmx3G', '-XX:MaxRAMPercentage=80.0', '-jar x.jar'], ['-Xmx3G', '-XX:+UseG1GC', '-XX:+UseZGC', '-jar x.jar'], ['-Xmx3G', '-XX:G1NewSizePercent=30', '-jar x.jar'],
    ['-Xmx3G', '-XX:G1NewSizePercent=30', '-XX:+UnlockExperimentalVMOptions', '-jar x.jar'], ['-Xmx3G', '-XX:+UseConcMarkSweepGC', '-jar x.jar'], ['-Xmx3G', '-jar x.jar', '-Dx=1'], ['-XX:MaxRAMPercentage=100.0', '-jar x.jar'], ['-Xmx3G', '-Xmx2G', '-jar x.jar']] as $case) {
    foreach (Checks::run($place, $case, 'x:java_21') as $about) {
        $again = $about['fix'] === null ? [] : $found($about['fix']);
        in_array($about['word'], $again, true) && $left[] = implode(' ', $case).': '.$about['word'];
    }
}
$is('every repair repairs', [], $left);

// The well-known sets start on every Java they are offered for, and leave the game its room.
foreach ([512, 1024, 2048, 4096, 8192, 16384, 32768, 0] as $limit) {
    $big = $server("m$limit", $anna, 1, $limit);
    foreach ([11, 17, 21, 25] as $java) {
        $here = new Place($big);
        foreach (Presets::known($here, "x:java_$java") as $set) {
            if (in_array($set['why'], ['java_old', 'java_unknown'], true)) {
                continue;
            }
            $new = Presets::apply($here, array_map(fn (Piece $one): string => $one->raw, $here->pieces), $set['pieces'], $set['id'] === 'plain', false);
            $new = Judge::take($here, $new, false);
            $bad = array_filter(Checks::run($here, $new, "x:java_$java"), fn (array $one): bool => $one['level'] === 'bad' || in_array($one['word'], ['heap_tight', 'percent_tight', 'java_idle', 'twice', 'twice_other'], true));
            $is("$set[id] with $limit MB and Java $java", [], array_column($bad, 'word'));
        }
    }
}

// Java 11.0.13, the one in the panel's image, does not see the limit of a container with cgroup v2: a part would be one of the whole machine.
foreach ([8 => true, 11 => true, 14 => true, 15 => false, 17 => false, 21 => false] as $java => $blind) {
    $found = Checks::run($place, ['-Xms128M', '-XX:MaxRAMPercentage=95.0', '-jar x.jar'], "x:java_$java");
    $one = array_find($found, fn (array $one): bool => $one['word'] === 'percent_blind');
    $is("Java $java and a part of the memory", $blind, $one !== null);
    $blind && $is('its repair says the size', true, array_any($one['fix'] ?? [], fn (string $raw): bool => str_starts_with($raw, '-Xmx')) && ! in_array('-XX:MaxRAMPercentage=95.0', $one['fix'], true));
    $is("the sets for Java $java", $blind, ! str_contains(json_encode(Presets::known($place, "x:java_$java")), 'RAMPercentage'));
}

// What our other extensions put in front, to the letter and nothing else.
$fronts = array_column(Startup\Front::KNOWN, 1);
$is('the forms we know', ['[ -f .factorio/job.sh ] && exec bash .factorio/job.sh; ', '[ -f .palworld/door.sh ] && bash .palworld/door.sh; '], $fronts);
$pal = './PalServer-Linux-Shipping Pal -port={{SERVER_PORT}} -players=32 -useperfthreads';
$at = function (string $command, ?string $template = null) use ($server, $anna): Place {
    static $many = 0;
    $new = $server('front'.++$many, $anna);
    DB::table('servers')->where('id', $new->id)->update(['startup' => $command]);
    $template === null || DB::table('startup_servers')->insert(['server_id' => $new->id, 'template' => $template, 'written' => str_replace('{{MY_A}}', 'v', $template), 'original' => JAVA]);

    return new Place($new->fresh());
};
foreach ([['factorio'], ['palworld'], ['palworld', 'factorio'], ['factorio', 'palworld']] as $ids) {
    $name = implode(' and ', $ids);
    $text = Startup\Front::text($ids);
    $here = $at($text.JAVA);
    $have = array_map(fn (Piece $one): string => $one->raw, $here->pieces);
    $is("$name: known and behind it the command as ever", [$ids, JAVA, $raws], [Startup\Front::split($text.JAVA)[0], Startup\Front::bare($text.JAVA), $have]);
    $is("$name: stays in front of a change", $text.'java -Xmx1G -jar {{SERVER_JARFILE}}', $here->whole(['-Xmx1G', '-jar {{SERVER_JARFILE}}']));
    $is("$name: stays when the egg's command comes back", $text.JAVA, $at($text.'java -Xmx9G -jar x.jar')->origin());
    $page = Startup\Page::whole($here, $anna);
    $is("$name: the same as the egg, and the page says whose it is", [true, $ids, JAVA], [$page['original']['same'], array_column($page['fronts'], 'id'), $page['original']['text'] === $page['line']['text'] ? JAVA : $page['line']['text']]);
    $is("$name: in front of a command with an own variable, put there later", $text.JAVA.' --world {{MY_A}}', $at($text.JAVA.' --world v', JAVA.' --world {{MY_A}}')->command);
    $is("$name: taken away later", JAVA.' --world {{MY_A}}', $at(JAVA.' --world v', $text.JAVA.' --world {{MY_A}}')->command);
}
$is('one that the egg itself has stands there once', $fronts[1].'x', Startup\Front::keep($fronts[1].'y', $fronts[1].'x'));
$is('nothing else is one', [], array_values(array_filter(['[ -f .palworld/door.sh ] && bash .palworld/door.sh;', '[ -f .palworld/door.sh ] && bash .palworld/other.sh; x', '[ -f start.sh ] && bash start.sh; x', ' '.$fronts[0].'x', 'echo a; '.$fronts[1].'x', 'bash .palworld/door.sh; x'], fn (string $one): bool => Startup\Front::split($one)[0] !== [])));
$is('nobody types one in', ['signs', 'signs'], array_map(fn (string $one): ?string => $word(fn () => Judge::take($place, [...$raws, rtrim($one)], true)), $fronts));

// What a log means.
foreach (['flag' => "Unrecognized VM option 'UseFoo'", 'collectors' => 'Error occurred during initialization of VM: Multiple garbage collectors selected', 'heap_first' => 'Initial heap size set to a larger value than the maximum heap size', 'heap' => 'Invalid maximum heap size: -Xmx1.5G', 'jar' => 'Error: Unable to access jarfile x.jar', 'module' => "Error: Cannot find module '/home/container/x.js'", 'eula' => 'You need to agree to the EULA in order to run the server. Go to eula.txt for more info.', 'java_old' => 'java.lang.UnsupportedClassVersionError: x'] as $says => $line) {
    $is("the log: $says", $says, Log::says("[x] starting\n$line\n"));
}
$is('a quiet log says nothing', null, Log::says("Done (3.2s)! For help, type help\n"));
$end();
