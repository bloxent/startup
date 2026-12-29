<?php

// On a real panel with a real node: a trial that holds, one that cannot start, one that is stopped by hand. Called by run.sh.
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Startup\Keep;
use Startup\Piece;
use Startup\Place;
use Startup\Trial;

require '/app/vendor/autoload.php';
(require '/app/bootstrap/app.php')->make(Kernel::class)->bootstrap();
$one = Server::query()->where('uuidShort', $argv[1] ?? '')->firstOrFail();
$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    $want === $got || ++$wrong && print("WRONG $what: want ".json_encode($want).', got '.json_encode($got)."\n");
};
$before = $one->startup;
$place = fn (): Place => new Place($one->refresh());
$raws = array_map(fn (Piece $piece): string => $piece->raw, $place()->pieces);
$state = fn (): string => (string) (Daemon::server($one)->details()['state'] ?? '');
$until = function (callable $good, int $seconds): bool {
    for ($end = time() + $seconds; time() < $end; sleep(3)) {
        if ($good()) {
            return true;
        }
    }

    return false;
};
$over = fn (): bool => Trial::minute() ?? Trial::on($one->id) === null;
$last = fn (): object => DB::table('startup_trials')->where('server_id', $one->id)->orderByDesc('id')->first();
$off = function () use ($state, $until, $one): void {
    $state() === 'offline' || app(SendsServerPower::class)->send($one, 'kill');
    $until(fn (): bool => $state() === 'offline', 60);
};
try {
    $off();
    Trial::start($place(), $one->user, ['-Dstartup.test=1', ...$raws], null, 10);
    $is('a good one ends', true, $until($over, 720));
    $is('and stays', ['good', true], [$last()->result, str_contains($one->refresh()->startup, '-Dstartup.test=1')]);
    $is('it runs', 'running', $state());
    $good = $one->startup;
    Trial::start($place(), $one->user, ['-XX:+NoSuchFlagAtAll', ...array_map(fn (Piece $piece): string => $piece->raw, $place()->pieces)], null, 5);
    $is('a bad one ends', true, $until($over, 420));
    $is('and is back, with the reason', ['back', 'flag', $good], [$last()->result, $last()->said, $one->refresh()->startup]);
    $is('the server comes up again by itself', true, $until(fn (): bool => $state() === 'running', 600));
} finally {
    Trial::on($one->id) === null || Trial::cancel($one->refresh());
    $until($over, 180);
    Keep::write($one->refresh(), $before, null);
}
echo "live: $asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
