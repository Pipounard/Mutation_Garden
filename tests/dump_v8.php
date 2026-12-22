<?php
declare(strict_types=1);
// States publics REELS pour js_v8.mjs : php tests/dump_v8.php [en|fr]
use Game\GameState;
require_once dirname(__DIR__) . '/src/bootstrap.php';
$cat = \Http\Boot::catalog();
$lang = \Game\Locale::pick($argv[1] ?? null);
$T = 1000000.0;
$mk = function (array $over) use ($cat, $T, $lang): array {
    if ($over !== []) { $over['upgrades'] = ($over['upgrades'] ?? []) + ['seed_shop' => 1]; }   // vente de graines de lucky_clover ouverte
    $s = GameState::fromArray(array_replace(GameState::new($cat, $T)->toArray(), $over), $cat, $T);
    return json_decode((string)json_encode(\View\StateView::build($s, $cat, $T, $lang)), true);
};
$both = ['clover' => true, 'lucky_clover' => true];
$P = \Game\Rules::seedPrice($cat, GameState::new($cat, $T), 'lucky_clover');   // prix de graine derive du catalogue
echo json_encode([
    'fresh' => $mk([]),
    'seeds' => $mk(['discovered' => $both, 'money' => 100, 'seeds' => ['lucky_clover' => 2]]),
    'seeds_exact' => $mk(['discovered' => $both, 'money' => $P]),
    'seeds_poor' => $mk(['discovered' => $both, 'money' => $P - 1]),
    'seeds_full' => $mk(['discovered' => $both, 'money' => 1000, 'seeds' => ['lucky_clover' => Game\Rules::MAX_COUNT]]),
    // clover_speed max (5/5), reste non max ; lucky decouvert
    'partial' => $mk(['discovered' => $both, 'money' => 10, 'upgrades' => ['clover_speed' => 5, 'clover_price' => 2, 'lucky_speed' => 1]]),
    // tout au max
    'allmax' => $mk(['discovered' => $both, 'upgrades' => ['clover_speed' => 3, 'clover_price' => 4, 'lucky_speed' => 5, 'lucky_price' => 6, 'lucky_mutation' => 5, 'lucky_seed' => 5, 'wilt_time' => 4]]),
    // groupe clover entierement au max, groupe lucky non
    'clover_maxed' => $mk(['discovered' => $both, 'upgrades' => ['clover_speed' => 3, 'clover_price' => 4, 'lucky_speed' => 1]]),
]);
