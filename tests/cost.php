<?php

// What the panel's answer about a server costs through us: bash tests/alone.sh cost
declare(strict_types=1);

use Illuminate\Support\Facades\DB;

require __DIR__.'/tools.php';
$anna = $person('anna');
$long = 'java -Xms128M -XX:MaxRAMPercentage=75.0 '.implode(' ', array_map(fn (int $at): string => "-Dx.y$at=1", range(1, 25))).' -XX:+UseG1GC -jar {{SERVER_JARFILE}} nogui';
foreach (['short' => JAVA, 'long' => $long] as $name => $command) {
    $one = $server($name, $anna);
    DB::table('servers')->where('id', $one->id)->update(['startup' => $command]);
    $times = [];
    for ($i = 0; $i < 200; $i++) {
        $fresh = $one->fresh();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $from = hrtime(true);
        Startup\StartupProvider::said($anna, $fresh);
        $times[] = (hrtime(true) - $from) / 1e6;
        $asked = count(DB::getQueryLog());
    }
    sort($times);
    printf("cost %s: middle %.2f ms, 95 of 100 under %.2f ms, first or slowest %.2f ms, %d questions to the database\n", $name, $times[100], $times[190], $times[199], $asked);
}
