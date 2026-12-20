<?php
declare(strict_types=1);
// Table des prix : php tests/sim_costs.php [amelioration]
// Pour chaque niveau : argent, plantes, cout cumule (plantes comptees a leur prix de vente), temps de remboursement.
// Remboursement = cout total / gain horaire de CETTE plante (nombre de cases de PLOTS, autres ameliorations a mi-niveau,
// graine manquante rachetee). Indicatif : le joueur gagne aussi avec ses autres plantes. Niveaux apres || : Mastery.
use Game\{GameState, Rules};

require_once dirname(__DIR__) . '/src/bootstrap.php';

const PLOTS = ['clover' => 8, 'lucky_clover' => 8, 'sunflower' => 12, 'moon_lily' => 20, 'golden_orchid' => 25, 'celestial_lotus' => 40];
const CLICK_DELAY = 45;   // secondes entre maturite et nouvelle plantation

$cat = \Http\Boot::catalog();
$s = GameState::new($cat, 1e9);
$mastery = array_map(static fn(array $u): int => isset($u['family']) ? $u['max_level'] : 0, $cat['market']['upgrades']);
$s = $s->with(['market' => ['ups' => $mastery] + $s->market]);

$income = static function (GameState $s, string $p) use ($cat): float {
    $gain = Rules::sellValue($cat, $s, $p, 1000) / 1000;
    $chance = (Rules::seedChancePct($cat, $s, $p) ?? 100) / 100;
    return (PLOTS[$p] ?? 10) * 3600 / (Rules::growSeconds($cat, $s, $p) + CLICK_DELAY) * ($gain - (1 - $chance) * (Rules::seedPrice($cat, $s, $p) ?? 0));
};

foreach ($cat['upgrades'] as $id => $u) {
    $id = (string)$id;
    if (isset($argv[1]) && $argv[1] !== $id) {
        continue;
    }
    $p = $u['effect']['plant'] ?? null;
    $half = [];
    foreach ($cat['upgrades'] as $id2 => $u2) {
        if ($p !== null && ($u2['effect']['plant'] ?? null) === $p) {
            $half[$id2] = intdiv($u2['max_level'], 2);
        }
    }
    $cum = 0;
    $out = [];
    for ($n = 1; $n <= Rules::effectiveMaxLevel($cat, $s, $id); $n++) {
        $c = Rules::upgradeCost($cat, $id, $n);
        $total = $c['money'];
        foreach ($c['plants'] as $pid => $q) {
            $total += $q * $cat['plants'][$pid]['sell_price'];
        }
        $cum += $total;
        $delta = 0.0;
        if ($p !== null && $u['effect']['type'] !== 'seed_shop') {
            $at = static fn(int $l): float => $income($s->with(['upgrades' => array_replace($s->upgrades, $half, [$id => $l])]), $p);
            $delta = $at($n) - $at($n - 1);
        }
        $out[] = ($n === $u['max_level'] + 1 ? '|| ' : '') . number_format($c['money'], 0, '', ' ') . '$+' . array_sum($c['plants'])
            . ($delta > 0 ? ' (' . round($total / $delta * 60) . ' min)' : '');
    }
    printf("%-23s cumul %s$\n    %s\n", $id, number_format($cum, 0, '', ' '), implode('  ', $out));
}
