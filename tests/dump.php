<?php

// Writes what the real addresses answer into tests/page.json, for page.test.tsx: bash tests/alone.sh dump > tests/page.json
declare(strict_types=1);

use Pterodactyl\Models\Server;
use Startup\Keep;
use Startup\Page;
use Startup\Place;
use Startup\Presets;

require __DIR__.'/tools.php';
$opened();
$anna = $person('anna');
$one = $server('one', $anna);
Keep::put($one, $anna, 'java -Xmx6G -XX:+UseG1GC -jar {{SERVER_JARFILE}} nogui', null, 'saved');
$place = new Place(Server::query()->findOrFail($one->id));
$raws = array_map(fn ($piece): string => $piece->raw, $place->pieces);
echo json_encode(['whole' => Page::whole($place, $anna), 'check' => Page::check($place, $anna, $raws, null), 'shelf' => ['pieces' => array_slice(Page::shelf($place, $anna), 0, 40)], 'known' => Presets::known($place, $one->image), 'history' => Startup\History::read($place)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
