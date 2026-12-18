<?php
declare(strict_types=1);
// Sortie JSON des states publics REELS (StateView::build + vrai catalogue) pour plusieurs scenarios.
// Utilise par tests/js_unit.mjs pour rendre le shop avec les vrais states du serveur.

use Game\GameState;

require_once dirname(__DIR__) . '/src/bootstrap.php';

$cat = \Http\Boot::catalog();
$lang = \Game\Locale::pick($argv[1] ?? null);
$T = 1000000.0;
$mk = function (array $over) use ($cat, $T, $lang): array {
    $s = GameState::fromArray(array_replace(GameState::new($cat, $T)->toArray(), $over), $cat, $T);
    return json_decode((string)json_encode(\View\StateView::build($s, $cat, $T, $lang)), true);
};
$both = ['clover' => true, 'lucky_clover' => true];
echo json_encode([
    'fresh' => $mk([]),
    'speed1' => $mk(['upgrades' => ['clover_speed' => 1]]),
    'speed2' => $mk(['upgrades' => ['clover_speed' => 2]]),
    'lucky' => $mk(['discovered' => $both, 'plants' => ['clover' => 20, 'lucky_clover' => 3]]),
    'lucky_speed1' => $mk(['discovered' => $both, 'upgrades' => ['lucky_speed' => 1]]),
    'lucky_speed2' => $mk(['discovered' => $both, 'upgrades' => ['lucky_speed' => 2]]),
    // jardin : plante en pousse, mure, fanee, + graines et plantes de la 2e plante
    'garden' => $mk(['discovered' => $both, 'plants' => ['clover' => 4, 'lucky_clover' => 2], 'seeds' => ['lucky_clover' => 3], 'money' => 120, 'gardens' => [[
        ['plant' => 'clover', 'planted_at' => $T - 10, 'ready_at' => $T + 50, 'wilt_at' => $T + 650, 'origin' => 'seed'],
        ['plant' => 'clover', 'planted_at' => $T - 100, 'ready_at' => $T - 40, 'wilt_at' => $T + 560, 'origin' => 'seed'],
        ['plant' => 'lucky_clover', 'planted_at' => $T - 800, 'ready_at' => $T - 700, 'wilt_at' => $T - 100, 'origin' => 'mutation'],
        null, null, null, null, null, null]]]),
    'full' => $mk(['discovered' => $both, 'upgrades' => ['clover_speed' => 2, 'lucky_speed' => 2]]),
    // partie v5 migree : niveaux achetes sans prerequis remplis, trefle a 4 feuilles NON decouvert
    'migrated' => $mk(['upgrades' => ['clover_price' => 3, 'lucky_price' => 2]]),
]);
