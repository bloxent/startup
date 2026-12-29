<?php

declare(strict_types=1);

namespace Startup;

/**
 * The pieces we know, by program. What each one does stands in resources/lang/<language>/pieces.php under the same name.
 *
 * A piece: how it is written, where it belongs, what its value may be, and what else is true about it.
 *   shape  "" the word alone, "=" the value directly behind it, "_" the value as the next word, "|" either "--a=1" or "--a 1", "+" -XX:+Name or -XX:-Name
 *   type   "" none, mem, pct, int:<least>:<most>, num:<least>:<most>, port, word, file:<ending>, prop, text, one of a|b|c
 *   zone   vm (before the program's file), main (that file), args
 * For Java: `from` the first version that knows it, `idle` ignores it from here on, `gone` does not start with it from here on, `lock` needs
 * UnlockExperimentalVMOptions, always (true) or below a version. All of it was tried with Java 11, 17, 21 and 25; what is said about 8 and the
 * versions between comes from the release notes of OpenJDK.
 *   kind   gc: a garbage collector, there can be one. tune: how it works, goes when a set comes
 *   fixed  a person may change it only where an administrator opened it
 *   hard   nobody adds it here: with it a program does things nobody would expect of a start command
 */
final class Catalogue
{
    private const array ALL = [
        'java' => [
            'java.xmx' => ['-Xmx', '=', 'mem', 'vm'],
            'java.xms' => ['-Xms', '=', 'mem', 'vm'],
            'java.max_percent' => ['-XX:MaxRAMPercentage=', '=', 'pct', 'vm'],
            'java.start_percent' => ['-XX:InitialRAMPercentage=', '=', 'pct', 'vm'],
            'java.min_percent' => ['-XX:MinRAMPercentage=', '=', 'pct', 'vm'],
            'java.xss' => ['-Xss', '=', 'mem', 'vm'],
            'java.metaspace' => ['-XX:MaxMetaspaceSize=', '=', 'mem', 'vm'],
            'java.permsize' => ['-XX:MaxPermSize=', '=', 'mem', 'vm', 'idle' => 8, 'gone' => 17],
            'java.codecache' => ['-XX:ReservedCodeCacheSize=', '=', 'mem', 'vm'],
            'java.soft_max' => ['-XX:SoftMaxHeapSize=', '=', 'mem', 'vm', 'from' => 13, 'kind' => 'tune'],
            'java.g1' => ['UseG1GC', '+', '', 'vm', 'kind' => 'gc'],
            'java.zgc' => ['UseZGC', '+', '', 'vm', 'kind' => 'gc', 'from' => 11, 'lock' => 15],
            'java.zgc_ages' => ['ZGenerational', '+', '', 'vm', 'kind' => 'tune', 'from' => 21, 'idle' => 24],
            'java.shenandoah' => ['UseShenandoahGC', '+', '', 'vm', 'kind' => 'gc', 'from' => 11],
            'java.serial' => ['UseSerialGC', '+', '', 'vm', 'kind' => 'gc'],
            'java.parallel' => ['UseParallelGC', '+', '', 'vm', 'kind' => 'gc'],
            'java.cms' => ['UseConcMarkSweepGC', '+', '', 'vm', 'kind' => 'gc', 'gone' => 14],
            'java.parnew' => ['UseParNewGC', '+', '', 'vm', 'kind' => 'tune', 'gone' => 10],
            'java.unlock' => ['UnlockExperimentalVMOptions', '+', '', 'vm', 'kind' => 'tune'],
            'java.unlock_look' => ['UnlockDiagnosticVMOptions', '+', '', 'vm'],
            'java.small_heads' => ['UseCompactObjectHeaders', '+', '', 'vm', 'kind' => 'tune', 'from' => 24, 'lock' => 25],
            'java.touch' => ['AlwaysPreTouch', '+', '', 'vm', 'kind' => 'tune'],
            'java.no_explicit' => ['DisableExplicitGC', '+', '', 'vm', 'kind' => 'tune'],
            'java.refs' => ['ParallelRefProcEnabled', '+', '', 'vm', 'kind' => 'tune'],
            'java.no_shared' => ['PerfDisableSharedMem', '+', '', 'vm', 'kind' => 'tune'],
            'java.same_texts' => ['UseStringDeduplication', '+', '', 'vm', 'kind' => 'tune'],
            'java.region' => ['-XX:G1HeapRegionSize=', '=', 'mem', 'vm', 'kind' => 'tune'],
            'java.waste' => ['-XX:G1HeapWastePercent=', '=', 'int:0:100', 'vm', 'kind' => 'tune'],
            'java.young_most' => ['-XX:G1MaxNewSizePercent=', '=', 'int:0:100', 'vm', 'kind' => 'tune', 'lock' => true],
            'java.young_least' => ['-XX:G1NewSizePercent=', '=', 'int:0:100', 'vm', 'kind' => 'tune', 'lock' => true],
            'java.mixed' => ['-XX:G1MixedGCCountTarget=', '=', 'int:0:100', 'vm', 'kind' => 'tune'],
            'java.mixed_live' => ['-XX:G1MixedGCLiveThresholdPercent=', '=', 'int:0:100', 'vm', 'kind' => 'tune', 'lock' => true],
            'java.rset' => ['-XX:G1RSetUpdatingPauseTimePercent=', '=', 'int:0:100', 'vm', 'kind' => 'tune'],
            'java.reserve' => ['-XX:G1ReservePercent=', '=', 'int:0:50', 'vm', 'kind' => 'tune'],
            'java.begin_at' => ['-XX:InitiatingHeapOccupancyPercent=', '=', 'int:0:100', 'vm', 'kind' => 'tune'],
            'java.pause' => ['-XX:MaxGCPauseMillis=', '=', 'int:1:10000', 'vm', 'kind' => 'tune'],
            'java.tenure' => ['-XX:MaxTenuringThreshold=', '=', 'int:0:15', 'vm', 'kind' => 'tune'],
            'java.survivor' => ['-XX:SurvivorRatio=', '=', 'int:1:1000', 'vm', 'kind' => 'tune'],
            'java.survivor_goal' => ['-XX:TargetSurvivorRatio=', '=', 'int:0:100', 'vm', 'kind' => 'tune'],
            'java.refine' => ['-XX:G1ConcRefinementServiceIntervalMillis=', '=', 'int:0:100000', 'vm', 'kind' => 'tune', 'idle' => 21, 'gone' => 25],
            'java.inline' => ['-XX:MaxInlineLevel=', '=', 'int:0:100', 'vm', 'kind' => 'tune'],
            'java.gc_threads' => ['-XX:ParallelGCThreads=', '=', 'int:1:256', 'vm', 'kind' => 'tune'],
            'java.gc_beside' => ['-XX:ConcGCThreads=', '=', 'int:1:256', 'vm', 'kind' => 'tune'],
            'java.cores' => ['-XX:ActiveProcessorCount=', '=', 'int:1:256', 'vm'],
            'java.big_pages' => ['UseLargePages', '+', '', 'vm'],
            'java.clear_pages' => ['UseTransparentHugePages', '+', '', 'vm'],
            'java.numa' => ['UseNUMA', '+', '', 'vm'],
            'java.container' => ['UseContainerSupport', '+', '', 'vm', 'from' => 8],
            'java.concat' => ['OptimizeStringConcat', '+', '', 'vm'],
            'java.oops' => ['UseCompressedOops', '+', '', 'vm'],
            'java.biased' => ['UseBiasedLocking', '+', '', 'vm', 'idle' => 18, 'gone' => 21],
            'java.aggressive' => ['AggressiveOpts', '+', '', 'vm', 'idle' => 12, 'gone' => 13],
            'java.accessors' => ['UseFastAccessorMethods', '+', '', 'vm', 'gone' => 11],
            'java.dump' => ['HeapDumpOnOutOfMemoryError', '+', '', 'vm'],
            'java.exit_full' => ['ExitOnOutOfMemoryError', '+', '', 'vm'],
            'java.crash_full' => ['CrashOnOutOfMemoryError', '+', '', 'vm'],
            'java.ignore' => ['IgnoreUnrecognizedVMOptions', '+', '', 'vm'],
            'java.server' => ['-server', '', '', 'vm'],
            'java.d64' => ['-d64', '', '', 'vm', 'gone' => 10],
            'java.incgc' => ['-Xincgc', '', '', 'vm', 'gone' => 9],
            'java.vector' => ['--add-modules=jdk.incubator.vector', '', '', 'vm', 'from' => 16],
            'java.native' => ['--enable-native-access=ALL-UNNAMED', '', '', 'vm', 'from' => 17],
            'java.jline' => ['-Dterminal.jline=', '=', 'true|false', 'vm'],
            'java.ansi' => ['-Dterminal.ansi=', '=', 'true|false', 'vm'],
            'java.encoding' => ['-Dfile.encoding=', '=', 'UTF-8|ISO-8859-1', 'vm'],
            'java.log4shell' => ['-Dlog4j2.formatMsgNoLookups=', '=', 'true|false', 'vm'],
            'java.ipv4' => ['-Djava.net.preferIPv4Stack=', '=', 'true|false', 'vm'],
            'java.aikar' => ['-Dusing.aikars.flags=', '=', 'word', 'vm', 'kind' => 'tune'],
            'java.aikar_new' => ['-Daikars.new.flags=', '=', 'true|false', 'vm', 'kind' => 'tune'],
            'java.paper_slow' => ['-Dpaper.playerconnection.keepalive=', '=', 'int:10:600', 'vm'],
            'java.eula' => ['-Dcom.mojang.eula.agree=', '=', 'true|false', 'vm', 'fixed' => true, 'hard' => true],
            'java.agent' => ['-javaagent:', '=', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'java.agent_native' => ['-agentpath:', '=', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'java.agent_lib' => ['-agentlib:', '=', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'java.on_error' => ['-XX:OnError=', '=', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'java.on_full' => ['-XX:OnOutOfMemoryError=', '=', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'java.jmx' => ['-Dcom.sun.management.', '=', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'java.own_flags' => ['@user_jvm_args.txt', '', '', 'vm', 'fixed' => true],
            'java.classpath' => ['-cp', '_', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'java.classpath_long' => ['-classpath', '_', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'java.property' => ['-D', '=', 'prop', 'vm', 'fixed' => true],
            'java.jar' => ['-jar', '_', 'file:jar', 'main', 'fixed' => true],
            'java.argfile' => ['@', '=', 'word', 'main', 'fixed' => true, 'hard' => true],
            'mc.nogui' => ['nogui', '', '', 'args'],
            'mc.nogui_dash' => ['--nogui', '', '', 'args'],
            'mc.port' => ['--port', '|', 'port', 'args'],
            'mc.world' => ['--world', '|', 'word', 'args'],
            'mc.worlds' => ['--world-dir', '|', 'word', 'args'],
            'mc.universe' => ['--universe', '|', 'word', 'args'],
            'mc.players' => ['--max-players', '|', 'int:1:100000', 'args'],
            'mc.upgrade' => ['--forceUpgrade', '', '', 'args'],
            'mc.erase' => ['--eraseCache', '', '', 'args'],
            'mc.safe' => ['--safeMode', '', '', 'args'],
            'mc.plugins' => ['--plugins', '|', 'word', 'args'],
        ],
        'node' => [
            'node.memory' => ['--max-old-space-size', '|', 'int:16:1048576', 'vm'],
            'node.young' => ['--max-semi-space-size', '|', 'int:1:1024', 'vm'],
            'node.maps' => ['--enable-source-maps', '', '', 'vm'],
            'node.quiet' => ['--no-warnings', '', '', 'vm'],
            'node.no_old' => ['--no-deprecation', '', '', 'vm'],
            'node.trace' => ['--trace-warnings', '', '', 'vm'],
            'node.trace_exit' => ['--trace-uncaught', '', '', 'vm'],
            'node.rejections' => ['--unhandled-rejections', '|', 'strict|warn|none|throw|warn-with-error-codes', 'vm'],
            'node.threads' => ['--v8-pool-size', '|', 'int:0:256', 'vm'],
            'node.dns' => ['--dns-result-order', '|', 'ipv4first|ipv6first|verbatim', 'vm'],
            'node.head' => ['--max-http-header-size', '|', 'int:1024:1048576', 'vm'],
            'node.gc' => ['--expose-gc', '', '', 'vm'],
            'node.inspect' => ['--inspect', '|', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'node.inspect_wait' => ['--inspect-brk', '|', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'node.require' => ['--require', '|', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'node.require_short' => ['-r', '_', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'node.import' => ['--import', '|', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'node.eval' => ['-e', '_', 'word', 'vm', 'fixed' => true, 'hard' => true],
            'node.env_file' => ['--env-file', '|', 'word', 'vm', 'fixed' => true, 'hard' => true],
        ],
        'python' => [
            'python.live' => ['-u', '', '', 'vm'],
            'python.no_cache' => ['-B', '', '', 'vm'],
            'python.fast' => ['-O', '', '', 'vm'],
            'python.faster' => ['-OO', '', '', 'vm'],
            'python.warn' => ['-W', '_', 'ignore|default|error|always|module|once', 'vm'],
            'python.alone' => ['-I', '', '', 'vm'],
            'python.option' => ['-X', '_', 'dev|utf8|faulthandler|importtime|tracemalloc', 'vm'],
            'python.module' => ['-m', '_', 'word', 'main', 'fixed' => true, 'hard' => true],
            'python.eval' => ['-c', '_', 'word', 'main', 'fixed' => true, 'hard' => true],
        ],
        'rust' => [
            'unity.batch' => ['-batchmode', '', '', 'args'],
            'unity.no_picture' => ['-nographics', '', '', 'args'],
            'unity.log' => ['-logfile', '_', 'word', 'args'],
            'rust.port' => ['+server.port', '_', 'port', 'args'],
            'rust.query' => ['+server.queryport', '_', 'port', 'args'],
            'rust.rcon_port' => ['+rcon.port', '_', 'port', 'args'],
            'rust.app_port' => ['+app.port', '_', 'port', 'args'],
            'rust.rcon_web' => ['+rcon.web', '_', 'true|false|1|0', 'args'],
            'rust.rcon_password' => ['+rcon.password', '_', 'word', 'args', 'fixed' => true],
            'rust.identity' => ['+server.identity', '_', 'word', 'args', 'fixed' => true],
            'rust.name' => ['+server.hostname', '_', 'text', 'args'],
            'rust.about' => ['+server.description', '_', 'text', 'args'],
            'rust.level' => ['+server.level', '_', 'text', 'args'],
            'rust.size' => ['+server.worldsize', '_', 'int:1000:6000', 'args'],
            'rust.seed' => ['+server.seed', '_', 'int:0:2147483647', 'args'],
            'rust.players' => ['+server.maxplayers', '_', 'int:1:1000', 'args'],
            'rust.save' => ['+server.saveinterval', '_', 'int:30:86400', 'args'],
            'rust.tick' => ['+server.tickrate', '_', 'int:10:30', 'args'],
            'rust.radiation' => ['+server.radiation', '_', 'true|false', 'args'],
            'rust.secure' => ['+server.secure', '_', 'true|false|1|0', 'args'],
            'rust.mode' => ['+server.gamemode', '_', 'vanilla|softcore|hardcore|weapontest|primitive', 'args'],
            'rust.pve' => ['+server.pve', '_', 'true|false', 'args'],
            'rust.fps' => ['+fps.limit', '_', 'int:10:1000', 'args'],
        ],
        'source' => [
            'source.game' => ['-game', '_', 'word', 'args', 'fixed' => true],
            'source.console' => ['-console', '', '', 'args'],
            'source.port' => ['-port', '_', 'port', 'args'],
            'source.port_plus' => ['+hostport', '_', 'port', 'args'],
            'source.client_port' => ['+clientport', '_', 'port', 'args'],
            'source.tv_port' => ['+tv_port', '_', 'port', 'args'],
            'source.ip' => ['+ip', '_', 'word', 'args', 'fixed' => true],
            'source.map' => ['+map', '_', 'word', 'args'],
            'source.players' => ['+maxplayers', '_', 'int:1:128', 'args'],
            'source.players_dash' => ['-maxplayers', '_', 'int:1:128', 'args'],
            'source.players_cs' => ['-maxplayers_override', '_', 'int:1:128', 'args'],
            'source.tick' => ['-tickrate', '_', 'int:11:128', 'args'],
            'source.strict' => ['-strictportbind', '', '', 'args'],
            'source.no_restart' => ['-norestart', '', '', 'args'],
            'source.restart' => ['-autoupdate', '', '', 'args'],
            'source.token' => ['+sv_setsteamaccount', '_', 'word', 'args', 'fixed' => true],
            'source.collection' => ['+host_workshop_collection', '_', 'int:0:99999999999', 'args'],
            'source.workshop_map' => ['+host_workshop_map', '_', 'int:0:99999999999', 'args'],
            'source.gamemode' => ['+gamemode', '_', 'word', 'args'],
            'source.type' => ['+game_type', '_', 'int:0:10', 'args'],
            'source.mode' => ['+game_mode', '_', 'int:0:10', 'args'],
            'source.group' => ['+mapgroup', '_', 'word', 'args'],
            'source.lan' => ['+sv_lan', '_', '0|1', 'args'],
            'source.insecure' => ['-insecure', '', '', 'args'],
            'source.no_hltv' => ['-nohltv', '', '', 'args'],
            'source.no_refresh' => ['-disableluarefresh', '', '', 'args'],
            'source.cfg' => ['+exec', '_', 'file:cfg', 'args'],
            'source.usercon' => ['-usercon', '', '', 'args'],
            'source.dedicated' => ['-dedicated', '', '', 'args', 'fixed' => true],
            'source.rcon' => ['+rcon_password', '_', 'word', 'args', 'fixed' => true],
        ],
        'ark' => [
            'ark.server' => ['-server', '', '', 'args', 'fixed' => true],
            'ark.log' => ['-log', '', '', 'args', 'fixed' => true],
            'ark.mods' => ['-automanagedmods', '', '', 'args'],
            'ark.mods_new' => ['-mods=', '=', 'word', 'args'],
            'ark.no_battleye' => ['-NoBattlEye', '', '', 'args'],
            'ark.crossplay' => ['-crossplay', '', '', 'args'],
            'ark.epic' => ['-epiconly', '', '', 'args'],
            'ark.platform' => ['-ServerPlatform=', '=', 'word', 'args'],
            'ark.players' => ['-WinLiveMaxPlayers=', '=', 'int:1:255', 'args'],
            'ark.caves' => ['-ForceAllowCaveFlyers', '', '', 'args'],
            'ark.cluster' => ['-clusterid=', '=', 'word', 'args'],
            'ark.cluster_dir' => ['-ClusterDirOverride=', '=', 'word', 'args', 'fixed' => true],
            'ark.no_filter' => ['-NoTransferFromFiltering', '', '', 'args'],
            'ark.whitelist' => ['-exclusivejoin', '', '', 'args'],
            'ark.game_log' => ['-servergamelog', '', '', 'args'],
            'ark.no_hang' => ['-NoHangDetection', '', '', 'args'],
            'ark.dinos' => ['-ForceRespawnDinos', '', '', 'args'],
            'ark.event' => ['-ActiveEvent=', '=', 'word', 'args'],
        ],
        'valheim' => [
            'unity.batch' => ['-batchmode', '', '', 'args'],
            'unity.no_picture' => ['-nographics', '', '', 'args'],
            'unity.log' => ['-logFile', '_', 'word', 'args'],
            'valheim.name' => ['-name', '_', 'text', 'args'],
            'valheim.port' => ['-port', '_', 'port', 'args'],
            'valheim.world' => ['-world', '_', 'text', 'args'],
            'valheim.password' => ['-password', '_', 'word', 'args', 'fixed' => true],
            'valheim.folder' => ['-savedir', '_', 'word', 'args', 'fixed' => true],
            'valheim.public' => ['-public', '_', '0|1', 'args'],
            'valheim.save' => ['-saveinterval', '_', 'int:60:86400', 'args'],
            'valheim.backups' => ['-backups', '_', 'int:0:1000', 'args'],
            'valheim.backup_first' => ['-backupshort', '_', 'int:60:864000', 'args'],
            'valheim.backup_next' => ['-backuplong', '_', 'int:60:8640000', 'args'],
            'valheim.crossplay' => ['-crossplay', '', '', 'args'],
            'valheim.preset' => ['-preset', '_', 'normal|casual|easy|hard|hardcore|immersive|hammer', 'args'],
        ],
        'palworld' => [
            'pal.port' => ['-port=', '=', 'port', 'args'],
            'pal.players' => ['-players=', '=', 'int:1:32', 'args'],
            'pal.threads' => ['-useperfthreads', '', '', 'args'],
            'pal.loading' => ['-NoAsyncLoadingThread', '', '', 'args'],
            'pal.cores' => ['-UseMultithreadForDS', '', '', 'args'],
            'pal.workers' => ['-NumberOfWorkerThreadsServer=', '=', 'int:1:64', 'args'],
            'pal.lobby' => ['-publiclobby', '', '', 'args'],
            'pal.public_port' => ['-publicport=', '=', 'port', 'args'],
        ],
        'terraria' => [
            'terraria.port' => ['-port', '_', 'port', 'args'],
            'terraria.players' => ['-maxplayers', '_', 'int:1:255', 'args'],
            'terraria.players_short' => ['-players', '_', 'int:1:255', 'args'],
            'terraria.world' => ['-world', '_', 'word', 'args', 'fixed' => true],
            'terraria.make' => ['-autocreate', '_', '1|2|3', 'args'],
            'terraria.world_name' => ['-worldname', '_', 'text', 'args'],
            'terraria.hard' => ['-difficulty', '_', '0|1|2|3', 'args'],
            'terraria.seed' => ['-seed', '_', 'word', 'args'],
            'terraria.secure' => ['-secure', '', '', 'args'],
            'terraria.config' => ['-config', '_', 'word', 'args', 'fixed' => true],
            'terraria.password' => ['-pass', '_', 'word', 'args', 'fixed' => true],
        ],
        'other' => [],
    ];

    /** The file that is started, and what cannot be told apart. They have words too. */
    public const array SPECIAL = ['program', 'main', 'variable', 'shell', 'unknown'];

    public const array FAMILIES = ['java', 'node', 'python', 'rust', 'source', 'ark', 'valheim', 'palworld', 'terraria', 'other'];

    /** These read their arguments without looking at capitals. */
    private const array LOOSE = ['source', 'ark', 'rust', 'valheim', 'palworld', 'terraria'];

    /** @return array<string, array<int|string, mixed>> */
    public static function of(?string $family): array
    {
        return self::ALL[$family] ?? [];
    }

    /** @return array<int|string, mixed>|null */
    public static function piece(string $id): ?array
    {
        return array_find(self::ALL, fn (array $all): bool => isset($all[$id]))[$id] ?? null;
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_values(array_unique(array_merge(...array_map(array_keys(...), array_values(self::ALL)))));
    }

    /**
     * Which piece begins with this word.
     *
     * @return array{id: string, value: string|null, words: int, on: bool}|null
     */
    public static function find(string $family, string $word, ?string $next, string $zone): ?array
    {
        $loose = in_array($family, self::LOOSE, true);
        $same = fn (string $a, string $b): bool => $loose ? strcasecmp($a, $b) === 0 : $a === $b;
        $best = null;
        foreach (self::of($family) as $id => $piece) {
            [$name, $shape, , $where] = $piece;
            // Before the file only what belongs there; "-server" of Java and a game's "-server" are not the same.
            if ($where === 'args' ? $zone !== 'args' : $zone === 'args') {
                continue;
            }
            $hit = match ($shape) {
                '' => $same($word, $name) ? [null, 1] : null,
                '+' => preg_match('/^-XX:[+-]'.$name.'$/D', $word) === 1 ? [null, 1] : null,
                '=' => strlen($word) > strlen($name) && $same(substr($word, 0, strlen($name)), $name) ? [substr($word, strlen($name)), 1] : null,
                '_' => $same($word, $name) ? [$next, $next === null ? 1 : 2] : null,
                '|' => $same($word, $name) ? [$next, $next === null ? 1 : 2] : (str_starts_with($word, "$name=") ? [substr($word, strlen($name) + 1), 1] : null),
            };
            // The longest name wins: -Dfile.encoding= before -D.
            if ($hit !== null && ($best === null || strlen($name) > $best[0])) {
                $best = [strlen($name), ['id' => $id, 'value' => $hit[0], 'words' => $hit[1], 'on' => $shape !== '+' || $word[4] === '+']];
            }
        }

        return $best[1] ?? null;
    }

    /** How a piece is written with this value. */
    public static function write(string $id, ?string $value, bool $on = true): string
    {
        [$name, $shape] = self::piece($id) ?? throw new Refused('piece_unknown');

        return match ($shape) {
            '' => $name, '+' => '-XX:'.($on ? '+' : '-').$name, '=' => $name.$value, '|' => "$name=$value", default => "$name $value",
        };
    }
}
