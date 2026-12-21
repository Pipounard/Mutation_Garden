<?php
declare(strict_types=1);
// Tests v5 (inclus par run.php) : graines a la recolte, origine, ameliorations generiques, migration v4 -> v5.
// Utilise les helpers de run.php : test, ok, eq, near, mk, mkc, grid, seqRng, boom, catalog, catalog5, cellA, plantedPair.

use Game\{Rules, GameState, Engine};

$c5 = catalog5();
$T5 = 1000000.0;
/** Plante b (80 %) mure a $T, fenetre jusqu'a $T+500 ; origine donnee. */
function bc(float $T, ?string $origin = 'seed'): array { return mkc('b', $T - 300, $T - 100, 600, $origin); }
function disc(): array { return ['a' => true, 'b' => true]; }
function toA(mixed $v): mixed { return json_decode((string)json_encode($v), true); }
function tryCat(array $c): bool { try { Rules::validateCatalog($c); return false; } catch (InvalidArgumentException) { return true; } }

// ---------- Catalogue ----------
test('v5 validateCatalog : catalogue factice valide + incoherences', function () use ($c5) {
    Rules::validateCatalog($c5); ok(true, 'catalog5 valide');
    $c = $c5; $c['plants']['a']['seed_chance'] = 50; ok(tryCat($c), 'seed_free + seed_chance');
    $c = $c5; $c['plants']['b']['seed_chance'] = null; ok(tryCat($c), 'non seed_free sans seed_chance');
    foreach ([0, 101, -1, '80', 50.5, true] as $v) { $c = $c5; $c['plants']['b']['seed_chance'] = $v; ok(tryCat($c), 'seed_chance=' . var_export($v, true)); }
    foreach ([1, 100] as $v) { $c = $c5; $c['plants']['b']['seed_chance'] = $v; ok(!tryCat($c), "seed_chance=$v accepte"); }
    $c = $c5; unset($c['plants']['b']['seed_chance']); ok(tryCat($c), 'seed_chance manquant (cle obligatoire)');
    // v8 : seed_price REQUIS, null ssi seed_free, int 1..1e9, > sell_price
    $c = $c5; unset($c['plants']['b']['seed_price']); ok(tryCat($c), 'v8 seed_price manquant (b)');
    $c = $c5; unset($c['plants']['a']['seed_price']); ok(tryCat($c), 'v8 seed_price manquant (a seed_free)');
    $c = $c5; $c['plants']['a']['seed_price'] = 10; ok(tryCat($c), 'v8 seed_free avec prix rejete');
    $c = $c5; $c['plants']['b']['seed_price'] = null; ok(tryCat($c), 'v8 non seed_free sans prix rejete');
    foreach ([0, -5, 1.5, '50', true, 1_000_000_001, [50]] as $v) { $c = $c5; $c['plants']['b']['seed_price'] = $v; ok(tryCat($c), 'v8 seed_price=' . json_encode($v)); }
    foreach ([40, 39, 1] as $v) { $c = $c5; $c['plants']['b']['seed_price'] = $v; ok(tryCat($c), "v8 seed_price=$v <= sell_price 40 rejete (anti-arbitrage)"); }
    foreach ([41, 50, 1_000_000_000] as $v) { $c = $c5; $c['plants']['b']['seed_price'] = $v; ok(!tryCat($c), "v8 seed_price=$v accepte"); }
    $c = $c5; $c['upgrades']['x']['effect']['type'] = 'zzz'; ok(tryCat($c), 'type inconnu');
    $c = $c5; $c['upgrades']['b_price']['effect']['plant'] = 'zzz'; ok(tryCat($c), 'cible plante inconnue');
    $c = $c5; $c['upgrades']['b_mut']['effect']['recipe'] = 'zzz'; ok(tryCat($c), 'recette inconnue');
    $c = $c5; unset($c['upgrades']['b_mut']['effect']['recipe']); $c['upgrades']['b_mut']['effect']['plant'] = 'b'; ok(tryCat($c), 'mutation cible une plante');
    $c = $c5; unset($c['upgrades']['b_price']['effect']['plant']); $c['upgrades']['b_price']['effect']['recipe'] = 'a_sandwich'; ok(tryCat($c), 'prix cible une recette');
    $c = $c5; $c['upgrades']['x'] = ['name' => ['en' => 'x', 'fr' => 'x fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'], 'effect' => ['type' => 'seed_chance_pct', 'plant' => 'a', 'per_level' => 5], 'max_level' => 2, 'cost' => ['plants' => ['a' => 1], 'money' => 0]]; ok(tryCat($c), 'seed_chance_pct sur seed_free');
    foreach ([0, 10001, 1.5, '5'] as $v) { $c = $c5; $c['upgrades']['b_mut']['max_bp'] = $v; ok(tryCat($c), 'max_bp=' . var_export($v, true)); }
    foreach ([1, 10000] as $v) { $c = $c5; $c['upgrades']['b_mut']['max_bp'] = $v; ok(!tryCat($c), "max_bp=$v accepte"); }
    foreach ([0, 101] as $v) { $c = $c5; $c['upgrades']['b_seed']['max_pct'] = $v; ok(tryCat($c), "max_pct=$v"); }
    $c = $c5; unset($c['upgrades']['a_speed']['min_grow_seconds']); ok(tryCat($c), 'grow_time_pct sans plancher');
    $c = $c5; $c['upgrades']['b_price']['min_grow_seconds'] = 10; ok(tryCat($c), 'limite d un autre type sur sell_price_pct');
    $c = $c5; $c['upgrades']['b_price']['max_bp'] = 10; ok(tryCat($c), 'max_bp sur sell_price_pct');
    $c = $c5; $c['upgrades']['b_price']['max_level'] = 101; ok(tryCat($c), 'max_level*per_level > 1000');
    $c = $c5; $c['upgrades']['b_price']['max_level'] = 100; ok(!tryCat($c), 'max_level*per_level == 1000 accepte');
    $c = $c5; $c['upgrades']['b_price']['effect']['per_level'] = 0; ok(tryCat($c), 'per_level 0');
    $c = $c5; $c['upgrades']['b_price']['max_level'] = 0; ok(tryCat($c), 'max_level 0');
    $c = $c5; $c['plants']['a']['sell_price'] = 1_000_000_000; ok(!tryCat($c), 'sell_price 1e9 accepte');
    $c = $c5; $c['plants']['a']['sell_price'] = 1_000_000_001; ok(tryCat($c), 'sell_price > 1e9 rejete (debordement)');
});
test('v5/v8 VRAI catalogue : valide, seed_price, 6 ameliorations, valeurs fixees', function () {
    $r = \Http\Boot::catalog(); Rules::validateCatalog($r);
    foreach ($r['plants'] as $id => $p) { eq($p['seed_free'] ? null : 50, $p['seed_price_pct'] ?? null, "seed_price_pct $id"); }
    eq(null, $r['plants']['clover']['seed_chance']); ok($r['plants']['clover']['seed_free'] === true); eq(null, $r['plants']['clover']['seed_price']);
    ok(($r['plants']['lucky_clover']['seed_chance'] ?? 0) >= 1 && $r['plants']['lucky_clover']['seed_chance'] <= 100, 'v8 : chance de base valide'); ok($r['plants']['lucky_clover']['seed_free'] === false);
    eq(55, $r['plants']['lucky_clover']['sell_price']);
    $ls = $r['upgrades']['lucky_seed'];
    eq(6, $ls['effect']['per_level']); eq(5, $ls['max_level']); eq(100, $ls['max_pct']); eq(['lucky_clover' => 2], $ls['cost']['plants']); eq(80, $ls['cost']['money']);
    ok($r['plants']['lucky_clover']['seed_chance'] + $ls['max_level'] * $ls['effect']['per_level'] >= 100, 'invariant : atteint 100 %');
    foreach (['clover_speed', 'clover_price', 'lucky_price', 'lucky_speed', 'lucky_mutation', 'lucky_seed'] as $id) { ok(isset($r['upgrades'][$id]), "amelioration $id"); }
    ok(count($r['upgrades']) >= 22);
    eq(['grow_time_pct', 'sell_price_pct', 'grow_time_pct', 'sell_price_pct', 'mutation_chance_bp', 'seed_chance_pct'], array_slice(array_values(array_map(fn($u) => $u['effect']['type'], $r["upgrades"])), 0, 6), "ordre des types");
    eq(60, $r['upgrades']['lucky_speed']['min_grow_seconds']); eq(1200, $r["upgrades"]["lucky_mutation"]["max_bp"]);
    eq('clover_sandwich', $r['upgrades']['lucky_mutation']['effect']['recipe']);
});

// ---------- Rules : formules ----------
test('v5 sellValue : arrondi demi superieur sur le lot, entiers', function () use ($c5, $T5) {
    $lv = fn(int $n) => mk($c5, $T5, ['upgrades' => ['a_price' => $n]]);
    eq(5, Rules::sellValue($c5, $lv(0), 'a', 1)); eq(15, Rules::sellValue($c5, $lv(0), 'a', 3));
    eq(6, Rules::sellValue($c5, $lv(1), 'a', 1), '5 * 1.10 = 5.5 -> 6');
    eq(17, Rules::sellValue($c5, $lv(1), 'a', 3), '16.5 -> 17 (lot, pas 3*6=18)');
    eq(8, Rules::sellValue($c5, $lv(5), 'a', 1), '+50 % : 7.5 -> 8'); eq(23, Rules::sellValue($c5, $lv(5), 'a', 3), '22.5 -> 23');
    eq(6, Rules::sellValue($c5, $lv(2), 'a', 1), '+20 % : 6.0');
    eq(5 * 1000 * 150 / 100, Rules::sellValue($c5, $lv(5), 'a', 1000), 'qty max');
    eq(1, Rules::sellBonusPct($c5, $lv(1), 'a') > 0 ? 1 : 0); eq(10, Rules::sellBonusPct($c5, $lv(1), 'a')); eq(50, Rules::sellBonusPct($c5, $lv(5), 'a')); eq(0, Rules::sellBonusPct($c5, $lv(0), 'a'));
    eq(0, Rules::sellBonusPct($c5, $lv(5), 'b'), 'autre plante inchangee');
    ok(is_int(Rules::sellValue($c5, $lv(5), 'a', 7)), 'int');
    $c = $c5; $c['plants']['a']['sell_price'] = 0; eq(0, Rules::sellValue($c, mk($c, $T5, ['upgrades' => ['a_price' => 5]]), 'a', 9), 'prix 0');
    $c = $c5; $c['plants']['a']['sell_price'] = 1_000_000_000;
    $v = Rules::sellValue($c, mk($c, $T5, ['upgrades' => ['a_price' => 5]]), 'a', 1000);
    ok(is_int($v) && $v > 0, 'pas de debordement flottant'); ok($v >= 1_000_000_000 * 1000, 'valeur brute (clamp applique a la vente)');
});
test('v5 sell : utilise sellValue et clampe MAX_MONEY', function () use ($c5, $T5) {
    $s = mk($c5, $T5, ['plants' => ['a' => 3], 'upgrades' => ['a_price' => 1]]);
    $r = Engine::sell($s, $c5, $T5, 'a', 3, boom()); ok($r->ok); eq(17, $r->state->money, 'lot arrondi une fois');
    $r = Engine::sell($s, $c5, $T5, 'a', 1, boom()); eq(6, $r->state->money);
    $c = $c5; $c['plants']['a']['sell_price'] = 1_000_000_000;
    $s = mk($c, $T5, ['plants' => ['a' => 1000], 'money' => Rules::MAX_MONEY - 1, 'upgrades' => ['a_price' => 5]]);
    $r = Engine::sell($s, $c, $T5, 'a', 1000, boom()); ok($r->ok); eq(Rules::MAX_MONEY, $r->state->money, 'clamp');
});
test('v5 cumul de plusieurs ameliorations sur une meme cible : sommes additives', function () use ($T5) {
    $c = catalog5();
    $c['upgrades']['a_price2'] = ['name' => ['en' => 'P2', 'fr' => 'P2 fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'], 'effect' => ['type' => 'sell_price_pct', 'plant' => 'a', 'per_level' => 20], 'max_level' => 5, 'cost' => ['plants' => ['a' => 1], 'money' => 1]];
    $s = mk($c, $T5, ['upgrades' => ['a_price' => 3, 'a_price2' => 2]]);
    eq(70, Rules::sellBonusPct($c, $s, 'a')); eq(9, Rules::sellValue($c, $s, 'a', 1), '5*1.7=8.5 -> 9');
    $c['upgrades']['a_speed2'] = ['name' => ['en' => 'S2', 'fr' => 'S2 fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'], 'effect' => ['type' => 'grow_time_pct', 'plant' => 'a', 'per_level' => 50], 'max_level' => 5, 'min_grow_seconds' => 20, 'cost' => ['plants' => ['a' => 1], 'money' => 1]];
    $s = mk($c, $T5, ['upgrades' => ['a_speed' => 5, 'a_speed2' => 5]]); // 50+250 % => somme bornee a 100
    eq(30, Rules::growSeconds($c, $s, 'a'), 'somme bornee a 100 % : plancher le plus strict (30 > 20)');
    $s = mk($c, $T5, ['upgrades' => ['a_speed' => 1, 'a_speed2' => 1]]); // 10+50 = 60 % de 60 => 24 ; plancher 30 (a_speed actif)
    eq(30, Rules::growSeconds($c, $s, 'a'), 'plancher le plus strict parmi les actifs');
    $s = mk($c, $T5, ['upgrades' => ['a_speed' => 0, 'a_speed2' => 1]]); // seul speed2 actif : 30 s, plancher 20
    eq(30, Rules::growSeconds($c, $s, 'a'));
    $s = mk($c, $T5, ['upgrades' => ['a_speed2' => 2]]); // 100 % => 0 => plancher 20
    eq(20, Rules::growSeconds($c, $s, 'a'), 'plancher de l amelioration active seule');
    // deux limites de recette : la plus stricte, jamais sous la base
    $c = catalog5();
    $c['upgrades']['m2'] = ['name' => ['en' => 'M2', 'fr' => 'M2 fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'], 'effect' => ['type' => 'mutation_chance_bp', 'recipe' => 'a_sandwich', 'per_level' => 500], 'max_level' => 5, 'max_bp' => 700, 'requires' => [['type' => 'discovered', 'plant' => 'b']], 'cost' => ['plants' => ['b' => 1], 'money' => 1]];
    Rules::validateCatalog($c);
    eq(700, Rules::mutationChanceBp($c, mk($c, $T5, ['upgrades' => ['b_mut' => 5, 'm2' => 5]]), 'a_sandwich'), 'min(1000, 700)');
    eq(1000, Rules::mutationChanceBp($c, mk($c, $T5, ['upgrades' => ['b_mut' => 5]]), 'a_sandwich'), 'm2 inactif => sa limite ne compte pas');
    $c = catalog5(); $c['upgrades']['b_mut']['max_bp'] = 300;
    eq(500, Rules::mutationChanceBp($c, mk($c, $T5, ['upgrades' => ['b_mut' => 5]]), 'a_sandwich'), 'jamais sous la base meme si max_bp < base');
});
test('v5 effectSum : somme et limite des ameliorations actives de la cible', function () use ($T5) {
    $c = catalog5();
    $c['upgrades']['a_price2'] = ['name' => ['en' => 'P2', 'fr' => 'P2 fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'], 'effect' => ['type' => 'sell_price_pct', 'plant' => 'a', 'per_level' => 20], 'max_level' => 5, 'cost' => ['plants' => ['a' => 1], 'money' => 1]];
    $s = mk($c, $T5, ['upgrades' => ['a_price' => 2, 'a_price2' => 0, 'b_price' => 3]]);
    eq(['sum' => 20, 'limit' => null], Rules::effectSum($c, $s, 'sell_price_pct', 'plant', 'a'), 'niveau 0 exclu, autre plante exclue');
    $s = mk($c, $T5, ['upgrades' => ['a_price' => 2, 'a_price2' => 1]]);
    eq(40, Rules::effectSum($c, $s, 'sell_price_pct', 'plant', 'a')['sum']);
    eq(0, Rules::effectSum($c, $s, 'grow_time_pct', 'plant', 'a')['sum']);
    eq(0, Rules::effectSum($c, $s, 'sell_price_pct', 'plant', 'zzz')['sum']);
});
test('v5 mutationChanceBp / seedChancePct / growSeconds avec le catalogue factice', function () use ($c5, $T5) {
    $mc = fn(int $n) => Rules::mutationChanceBp($c5, mk($c5, $T5, ['upgrades' => ['b_mut' => $n]]), 'a_sandwich');
    eq([500, 600, 700, 800, 900, 1000], array_map($mc, [0, 1, 2, 3, 4, 5]), 'trajectoire 500 -> 1000 (plafond max_bp)');
    $c = $c5; $c['upgrades']['b_mut']['effect']['per_level'] = 2000; $c['upgrades']['b_mut']['max_bp'] = 10000;
    eq(10000, Rules::mutationChanceBp($c, mk($c, $T5, ['upgrades' => ['b_mut' => 5]]), 'a_sandwich'), 'plafond absolu 10000');
    $c['upgrades']['b_mut']['max_bp'] = 2000;
    eq(2000, Rules::mutationChanceBp($c, mk($c, $T5, ['upgrades' => ['b_mut' => 5]]), 'a_sandwich'), 'plafond max_bp');
    $sc = fn(int $n) => Rules::seedChancePct($c5, mk($c5, $T5, ['upgrades' => ['b_seed' => $n]]), 'b');
    eq([80, 85, 90, 95, 100], array_map($sc, [0, 1, 2, 3, 4]));
    eq(null, Rules::seedChancePct($c5, mk($c5, $T5), 'a'), 'seed_free => null');
    eq(50, Rules::seedChancePct($c5, mk($c5, $T5), 'c'));
    $c = $c5; $c['upgrades']['b_seed']['effect']['per_level'] = 50; $c['upgrades']['b_seed']['max_pct'] = 95;
    eq(95, Rules::seedChancePct($c, mk($c, $T5, ['upgrades' => ['b_seed' => 2]]), 'b'), 'plafond max_pct');
    $c['upgrades']['b_seed']['max_pct'] = 100;
    eq(100, Rules::seedChancePct($c, mk($c, $T5, ['upgrades' => ['b_seed' => 4]]), 'b'), 'jamais > 100');
    $gs = fn(int $n) => Rules::growSeconds($c5, mk($c5, $T5, ['upgrades' => ['b_speed' => $n]]), 'b');
    eq([180, 162, 144, 126, 108, 90], array_map($gs, [0, 1, 2, 3, 4, 5]));
    $c = $c5; $c['upgrades']['b_speed']['min_grow_seconds'] = 120;
    eq(120, Rules::growSeconds($c, mk($c, $T5, ['upgrades' => ['b_speed' => 5]]), 'b'), 'plancher');
    eq(60, Rules::growSeconds($c5, mk($c5, $T5, ['upgrades' => ['b_speed' => 5]]), 'a'), 'autre plante inchangee');
});

// ---------- Engine : amelioration (achats) ----------
test('v5 buyUpgrade : chaque amelioration, couts, max_level, tout ou rien', function () use ($c5, $T5) {
    foreach ($c5['upgrades'] as $id => $u) {
        $s = mk($c5, $T5, ['discovered' => disc(), 'money' => 100000, 'plants' => ['a' => 1000, 'b' => 1000, 'c' => 1000]]);
        $money = 100000; $pl = ['a' => 1000, 'b' => 1000, 'c' => 1000];
        for ($n = 1; $n <= $u['max_level']; $n++) {
            $r = Engine::buyUpgrade($s, $c5, $T5, $id, boom());
            ok($r->ok, "$id niveau $n " . (string)$r->error);
            $k = Rules::upgradeCost($c5, $id, $n); $money -= $k['money'];
            foreach ($k['plants'] as $p => $q) { $pl[$p] -= $q; }
            eq($money, $r->state->money, "$id argent n=$n");
            foreach ($pl as $p => $q) { eq($q, $r->state->plants[$p], "$id plantes $p n=$n"); }
            eq($n, $r->state->upgrades[$id]);
            $s = $r->state;
        }
        $r = Engine::buyUpgrade($s, $c5, $T5, $id, boom());
        ok(!$r->ok); eq('max_level', $r->error, "$id max_level"); eq($u['max_level'], $r->state->upgrades[$id]); eq($money, $r->state->money);
        $first = $u['cost']['plants']; $pid = array_key_first($first);
        $r = Engine::buyUpgrade(mk($c5, $T5, ['discovered' => disc(), 'money' => $u['cost']['money'] - 1 < 0 ? 0 : $u['cost']['money'] - 1, 'plants' => [$pid => 1000]]), $c5, $T5, $id, boom());
        if ($u['cost']['money'] > 0) { eq('insufficient_funds', $r->error, "$id fonds"); }
        $r = Engine::buyUpgrade(mk($c5, $T5, ['discovered' => disc(), 'money' => 100000, 'plants' => [$pid => $first[$pid] - 1]]), $c5, $T5, $id, boom());
        eq('insufficient_plants', $r->error, "$id plantes"); eq(100000, $r->state->money, "$id argent non debite");
    }
    eq('unknown_upgrade', Engine::buyUpgrade(mk($c5, $T5), $c5, $T5, 'zzz', boom())->error);
});
test('v8 Engine::buySeed existe, not_buyable reste absent', function () {
    ok(method_exists(Engine::class, 'buySeed'), 'Engine::buySeed present (v8)');
    ok(\View\StateView::message('not_buyable') === \View\StateView::message('server_error'), 'not_buyable n est pas un message connu');
});

// ---------- Engine : recolte et graines ----------
test('v5 harvest : plante MUTEE => graine a 100 % SANS tirage', function () use ($c5, $T5) {
    $s = mk($c5, $T5, ['discovered' => disc(), 'cells' => grid([0 => bc($T5, 'mutation')])]);
    $r = Engine::harvest($s, $c5, $T5, 0, boom());
    ok($r->ok); eq(1, $r->state->seeds['b']); eq(1, $r->state->plants['b']); ok($r->seedGained === true, 'seedGained true'); eq(null, $r->state->gardens[0][0]);
    // meme avec upgrades de graine a 0 ou max : inchange
    $r = Engine::harvest(mk($c5, $T5, ['discovered' => disc(), 'upgrades' => ['b_seed' => 4], 'cells' => grid([0 => bc($T5, 'mutation')])]), $c5, $T5, 0, boom());
    eq(1, $r->state->seeds['b']);
});
test('v5 harvest : plante issue d une graine => frontiere exacte du seuil (80 oui, 81 non)', function () use ($c5, $T5) {
    $s = mk($c5, $T5, ['discovered' => disc(), 'cells' => grid([0 => bc($T5, 'seed')])]);
    foreach ([[1, true], [79, true], [80, true], [81, false], [100, false]] as [$v, $exp]) {
        $r = Engine::harvest($s, $c5, $T5, 0, seqRng([$v], $log));
        ok($r->ok, "valeur $v"); eq(1, $log['n'], "un tirage ($v)"); eq([[1, 100]], $log['ranges'], 'bornes (1,100)');
        ok($r->seedGained === $exp, "seedGained pour $v"); eq($exp ? 1 : 0, $r->state->seeds['b'], "graines pour $v");
        eq(1, $r->state->plants['b'], "plante recoltee dans tous les cas ($v)");
    }
});
test('v5 harvest : seuil ameliore (85) et 100 % sans tirage', function () use ($c5, $T5) {
    $mk = fn(int $lv) => mk($c5, $T5, ['discovered' => disc(), 'upgrades' => ['b_seed' => $lv], 'cells' => grid([0 => bc($T5, 'seed')])]);
    eq(true, Engine::harvest($mk(1), $c5, $T5, 0, seqRng([85], $log))->seedGained, '85 <= 85'); eq(1, $log['n']);
    eq(false, Engine::harvest($mk(1), $c5, $T5, 0, seqRng([86], $log))->seedGained, '86 > 85');
    $r = Engine::harvest($mk(4), $c5, $T5, 0, boom());
    ok($r->ok && $r->seedGained === true, '100 % : graine sans tirage'); eq(1, $r->state->seeds['b']);
});
test('v5 harvest : plante seed_free (trefle) => aucun tirage, seedGained null, aucune graine stockee', function () use ($c5, $T5) {
    foreach (['seed', 'mutation'] as $o) {
        $s = mk($c5, $T5, ['cells' => grid([0 => mkc('a', $T5 - 100, $T5 - 40, 600, $o)])]);
        $r = Engine::harvest($s, $c5, $T5, 0, boom());
        ok($r->ok); ok($r->seedGained === null, "null ($o)"); eq(1, $r->state->plants['a']); ok(!isset($r->state->seeds['a']), 'jamais de stock de graine gratuite');
    }
});
test('v5 harvest : echecs => aucun tirage de graine, seedGained null', function () use ($c5, $T5) {
    $g = mk($c5, $T5, ['discovered' => disc(), 'cells' => grid([0 => mkc('b', $T5, $T5 + 100, 600, 'seed'), 1 => mkc('b', $T5 - 2000, $T5 - 1000, 600, 'seed')])]);
    foreach ([[0, 'not_mature'], [1, 'wilted'], [2, 'cell_empty'], [9, 'cell_out_of_range'], [-1, 'cell_out_of_range']] as [$cell, $err]) {
        $r = Engine::harvest($g, $c5, $T5, $cell, boom());
        ok(!$r->ok); eq($err, $r->error, "cell $cell"); ok($r->seedGained === null, 'seedGained null sur echec');
    }
    $full = mk($c5, $T5, ['discovered' => disc(), 'plants' => ['b' => Rules::MAX_COUNT], 'cells' => grid([0 => bc($T5, 'seed')])]);
    $r = Engine::harvest($full, $c5, $T5, 0, boom()); eq('inventory_full', $r->error, 'plantes pleines : avant tout tirage'); ok($r->state->gardens[0][0] !== null);
    $r = Engine::harvest(mk($c5, $T5, ['discovered' => disc(), 'plants' => ['b' => Rules::MAX_COUNT], 'cells' => grid([0 => bc($T5, 'mutation')])]), $c5, $T5, 0, boom());
    eq('inventory_full', $r->error, 'meme pour une plante mutee : pas de graine gratuite');
});
test('v5 harvest : graines au MAX_COUNT => graine perdue, tirage consomme, seedGained false', function () use ($c5, $T5) {
    $s = mk($c5, $T5, ['discovered' => disc(), 'seeds' => ['b' => Rules::MAX_COUNT], 'cells' => grid([0 => bc($T5, 'seed')])]);
    $r = Engine::harvest($s, $c5, $T5, 0, seqRng([1], $log));
    ok($r->ok); eq(1, $log['n'], 'rng consomme'); ok($r->seedGained === false, 'false'); eq(Rules::MAX_COUNT, $r->state->seeds['b']); eq(1, $r->state->plants['b']);
    $s = mk($c5, $T5, ['discovered' => disc(), 'seeds' => ['b' => Rules::MAX_COUNT], 'cells' => grid([0 => bc($T5, 'mutation')])]);
    $r = Engine::harvest($s, $c5, $T5, 0, boom()); ok($r->seedGained === false); eq(Rules::MAX_COUNT, $r->state->seeds['b'], 'plante mutee, graines pleines');
    $s = mk($c5, $T5, ['discovered' => disc(), 'seeds' => ['b' => Rules::MAX_COUNT - 1], 'cells' => grid([0 => bc($T5, 'mutation')])]);
    eq(Rules::MAX_COUNT, Engine::harvest($s, $c5, $T5, 0, boom())->state->seeds['b'], 'MAX-1 + 1');
});
test('v5 ordre RNG : tirages de mutation du tick (1,10000) PUIS tirage de graine (1,100)', function () use ($c5, $T5) {
    $cells = grid([3 => cellA($T5), 5 => cellA($T5), 0 => bc($T5, 'seed')]);
    $s = mk($c5, $T5, ['discovered' => disc(), 'cells' => $cells]);
    $r = Engine::harvest($s, $c5, $T5 + 60, 0, seqRng([10000, 80], $log));
    ok($r->ok); eq([[1, 10000], [1, 100]], $log['ranges'], 'mutation puis graine'); ok($r->seedGained === true); eq(null, $r->state->gardens[0][4], 'mutation ratee');
    // mutation reussie + graine ratee
    $r = Engine::harvest($s, $c5, $T5 + 60, 0, seqRng([1, 81], $log));
    eq('b', $r->state->gardens[0][4]['plant'] ?? null, 'mutation reussie'); eq('mutation', $r->state->gardens[0][4]['origin'] ?? null); ok($r->seedGained === false);
    // echec de harvest : seuls les tirages de mutation ont eu lieu
    $s2 = mk($c5, $T5, ['discovered' => disc(), 'cells' => grid([3 => cellA($T5), 5 => cellA($T5), 0 => mkc('b', $T5, $T5 + 500, 600, 'seed')])]);
    $r = Engine::harvest($s2, $c5, $T5 + 60, 0, seqRng([10000, 1], $log));
    eq('not_mature', $r->error); eq([[1, 10000]], $log['ranges'], 'aucun tirage de graine apres un echec');
    // aucune autre action n appelle le rng hors tick
    Engine::sell(mk($c5, $T5, ['plants' => ['a' => 1]]), $c5, $T5, 'a', 1, boom());
    Engine::buyUpgrade(mk($c5, $T5, ['money' => 100, 'plants' => ['a' => 9]]), $c5, $T5, 'a_speed', boom());
    Engine::remove(mk($c5, $T5, ['cells' => grid([0 => cellA($T5)])]), $c5, $T5, 0, boom());
    ok(true);
});
test('v5 harvest : aucune graine ne depend d une amelioration pour une plante mutee ni n affecte les autres plantes', function () use ($c5, $T5) {
    $s = mk($c5, $T5, ['discovered' => ['a' => true, 'b' => true, 'c' => true], 'cells' => grid([0 => mkc('c', $T5 - 300, $T5 - 100, 600, 'seed')])]);
    $r = Engine::harvest($s, $c5, $T5, 0, seqRng([50], $log)); ok($r->seedGained === true, 'c : 50 % base'); eq(1, $r->state->seeds['c']);
    $r = Engine::harvest($s, $c5, $T5, 0, seqRng([51], $log)); ok($r->seedGained === false);
});

// ---------- Origine ----------
test('v5 origine : plant => seed ; tick => mutation ; replantation => seed', function () use ($c5, $T5) {
    $r = Engine::plant(mk($c5, $T5), $c5, $T5, 'a', 0, boom()); eq('seed', $r->state->gardens[0][0]['origin']);
    $s = mk($c5, $T5, ['discovered' => disc(), 'seeds' => ['b' => 1]]);
    eq('seed', Engine::plant($s, $c5, $T5, 'b', 0, boom())->state->gardens[0][0]['origin'], 'graine plantee');
    $n = Engine::tick(plantedPair($c5, $T5), $c5, $T5 + 60, seqRng([1], $log));
    eq('mutation', $n->gardens[0][4]['origin']); eq('seed', $n->gardens[0][3]['origin'] ?? 'seed');
    // rattrapage : toutes les mutations d un meme tick sont 'mutation'
    $m = Engine::tick(mk($c5, $T5, ['cells' => grid([0 => cellA($T5), 2 => cellA($T5), 6 => cellA($T5), 8 => cellA($T5)])]), $c5, $T5 + 60, seqRng([1], $log));
    foreach ([1, 3, 5, 7] as $i) { eq('mutation', $m->gardens[0][$i]['origin'], "case $i"); }
    // recolte de la mutee puis replantation : origine seed, plus de 100 %
    $h = Engine::harvest(mk($c5, $T5, ['discovered' => disc(), 'cells' => grid([0 => bc($T5, 'mutation')])]), $c5, $T5, 0, boom());
    $p = Engine::plant($h->state, $c5, $T5, 'b', 0, boom());
    ok($p->ok); eq('seed', $p->state->gardens[0][0]['origin'], 'graine recoltee puis replantee => seed'); eq(0, $p->state->seeds['b']);
    // origine figee : une amelioration ne change rien
    $u = Engine::buyUpgrade(mk($c5, $T5, ['money' => 1000, 'plants' => ['b' => 10], 'discovered' => disc(), 'cells' => grid([0 => bc($T5, 'mutation')])]), $c5, $T5, 'b_seed', boom());
    eq('mutation', $u->state->gardens[0][0]['origin']);
});
test('v5 mutation : chance amelioree appliquee au tick (frontiere 1000 pour le niveau 5)', function () use ($c5, $T5) {
    $s = fn(int $lv) => mk($c5, $T5, ['upgrades' => ['b_mut' => $lv], 'cells' => grid([3 => cellA($T5), 5 => cellA($T5)])]);
    ok(Engine::tick($s(5), $c5, $T5 + 60, seqRng([1000], $log))->gardens[0][4] !== null, '1000 reussit au niveau 5');
    eq(null, Engine::tick($s(5), $c5, $T5 + 60, seqRng([1001], $log))->gardens[0][4], '1001 echoue');
    ok(Engine::tick($s(1), $c5, $T5 + 60, seqRng([600], $log))->gardens[0][4] !== null, '600 niveau 1');
    eq(null, Engine::tick($s(1), $c5, $T5 + 60, seqRng([601], $log))->gardens[0][4]);
    eq(null, Engine::tick($s(0), $c5, $T5 + 60, seqRng([501], $log))->gardens[0][4], '501 niveau 0');
    $cells = Engine::tick($s(0), $c5, $T5 + 60, seqRng([1], $log)); eq(1, $log['n']);
});
test('v5 mutation : amelioration achetee n agit jamais retroactivement (le tick precede l achat)', function () use ($c5, $T5) {
    $s = mk($c5, $T5, ['discovered' => disc(), 'money' => 1000, 'plants' => ['b' => 10], 'cells' => grid([3 => cellA($T5), 5 => cellA($T5)])]);
    $r = Engine::buyUpgrade($s, $c5, $T5 + 120, 'b_mut', seqRng([MISS], $log));
    ok($r->ok); eq(2, $log['n'], 'les 2 pas echus ont ete tires au niveau 0 avant l achat');
});
test('v5 pas d impasse : etat neuf + vrai catalogue => lucky_clover obtenable puis graine puis replantation', function () {
    $real = \Http\Boot::catalog(); $T = 5000000.0;
    $s = GameState::new($real, $T);
    foreach ([0, 2, 6, 8] as $i) { $r = Engine::plant($s, $real, $T, 'clover', $i, boom()); ok($r->ok); $s = $r->state; }
    $s = Engine::tick($s, $real, $T + 61, seqRng([1], $log));
    eq('lucky_clover', $s->gardens[0][1]['plant']); eq('mutation', $s->gardens[0][1]['origin']); ok($s->discovered['lucky_clover'] === true);
    $h = Engine::harvest($s, $real, $T + 61 + 181, 1, boom());
    ok($h->ok, (string)$h->error); ok($h->seedGained === true); eq(1, $h->state->seeds['lucky_clover']); eq(1, $h->state->plants['lucky_clover']);
    $p = Engine::plant($h->state, $real, $T + 61 + 181, 'lucky_clover', 1, boom());
    ok($p->ok, (string)$p->error); eq('seed', $p->state->gardens[0][1]['origin']); eq(0, $p->state->seeds['lucky_clover']);
    // sans aucune graine : plant => no_seed, mais le trefle reste plantable
    $n = GameState::new($real, $T);
    ok(Engine::plant($n, $real, $T, 'clover', 0, boom())->ok, 'trefle toujours plantable');
    eq('not_discovered', Engine::plant($n, $real, $T, 'lucky_clover', 0, boom())->error);
});

// ---------- GameState : migration v4 -> v5 ----------
function v4raw(array $cat, float $T, array $over = []): array {
    $b = legacy5(GameState::new($cat, $T)->toArray());
    $b['v'] = 4;
    return array_replace($b, $over);
}
test('v5 migration v4 -> v5 : valeurs conservees, origin = seed, ameliorations absentes = 0', function () use ($c5, $T5) {
    $cells = grid([0 => mkc('a', $T5 - 100, $T5 - 40, 600), 4 => mkc('b', $T5 - 300, $T5 - 100, 600)]);
    $raw = v4raw($c5, $T5, [
        'money' => 4321, 'plants' => ['a' => 12, 'b' => 3, 'c' => 0], 'seeds' => ['b' => 7, 'c' => 2, 'a' => 5, 'zzz' => 9],
        'discovered' => ['a' => true, 'b' => true], 'upgrades' => ['a_speed' => 3], 'cells' => $cells, 'mut_last' => $T5 - 30.0, 'grid_size' => 3,
    ]);
    unset($raw['upgrades']['b_mut']);
    $s = GameState::fromArray($raw, $c5, $T5);
    eq(4321, $s->money); eq(12, $s->plants['a']); eq(3, $s->plants['b']); eq(7, $s->seeds['b']); eq(2, $s->seeds['c']);
    ok(!isset($s->seeds['a']) && !isset($s->seeds['zzz']), 'graines seed_free / inconnues ignorees');
    ok($s->discovered['b'] === true, 'decouvertes'); eq(3, $s->upgrades['a_speed'], 'niveau conserve');
    foreach (['a_price', 'b_price', 'b_speed', 'b_mut', 'b_seed'] as $u) { eq(0, $s->upgrades[$u] ?? 0, "nouvelle amelioration $u = 0"); }
    eq(3, $s->gridSize); eq('a', $s->gardens[0][0]['plant']); eq('b', $s->gardens[0][4]['plant']);
    near($T5 - 100, $s->gardens[0][0]['planted_at']); near($T5 - 40, $s->gardens[0][0]['ready_at']); near($T5 + 560, $s->gardens[0][0]['wilt_at']);
    eq('seed', $s->gardens[0][0]['origin']); eq('seed', $s->gardens[0][4]['origin'], 'plante v4 migree => seed');
    near($T5 - 30.0, $s->toArray()['mut_last']); eq(\Game\GameState::VERSION, $s->toArray()['v'], 'ecrit en v6');
    // aller-retour
    $r = GameState::fromArray($s->toArray(), $c5, $T5); eq($s->gardens[0], $r->gardens[0]); eq($s->seeds, $r->seeds);
});
test('v5 migration v4 : origin deja presente (mutation) ignoree => seed (anti-exploit) ; v5 la conserve', function () use ($c5, $T5) {
    $cell = mkc('b', $T5 - 300, $T5 - 100, 600, 'mutation');
    eq('seed', GameState::fromArray(v4raw($c5, $T5, ['cells' => grid([0 => $cell])]), $c5, $T5)->gardens[0][0]['origin'], 'v4 => toujours seed');
    $v5 = array_replace(legacy5(GameState::new($c5, $T5)->toArray()), ['cells' => grid([0 => $cell])]);
    eq('mutation', GameState::fromArray($v5, $c5, $T5)->gardens[0][0]['origin'], 'v5 conserve mutation');
});
test('v5 origin hostile (v5) => seed', function () use ($c5, $T5) {
    $b = legacy5(GameState::new($c5, $T5)->toArray());
    foreach ([null, 5, 5.5, true, ['mutation'], 'Mutation', 'MUTATION', 'x', '', 'seed ', "mutation\n", new stdClass()] as $o) {
        $cell = mkc('b', $T5 - 300, $T5 - 100, 600); $cell['origin'] = $o;
        $r = GameState::fromArray(array_replace($b, ['cells' => grid([0 => $cell])]), $c5, $T5)->gardens[0][0];
        ok($r !== null && $r['origin'] === 'seed', 'origin=' . var_export($o, true));
    }
    $r = GameState::fromArray(array_replace($b, ['cells' => grid([0 => mkc('b', $T5 - 300, $T5 - 100, 600)])]), $c5, $T5)->gardens[0][0];
    eq('seed', $r['origin'], 'origin absente');
});
test('v5 migration v4 hostile : memes protections que v4 + graines clampees', function () use ($c5, $T5) {
    $h = fn(array $o) => GameState::fromArray(v4raw($c5, $T5, $o), $c5, $T5);
    eq(0, $h(['money' => '999'])->money); eq(0, $h(['money' => NAN])->money); ok($h(['money' => PHP_INT_MAX])->money <= Rules::MAX_MONEY);
    $s = $h(['seeds' => ['b' => PHP_INT_MAX, 'c' => -1]]); eq(Rules::MAX_COUNT, $s->seeds['b']); eq(0, $s->seeds['c']);
    eq(0, $h(['seeds' => ['b' => '5']])->seeds['b'], 'graine chaine'); eq(0, $h(['seeds' => ['b' => 5.0]])->seeds['b'], 'graine float');
    eq(0, $h(['seeds' => 'x'])->seeds['b']); eq(0, $h(['seeds' => null])->seeds['b']);
    eq(5, $h(['upgrades' => ['a_speed' => 999]])->upgrades['a_speed'], 'clamp max_level'); eq(0, $h(['upgrades' => ['a_speed' => -3]])->upgrades['a_speed']);
    eq(4, $h(['upgrades' => ['b_seed' => 999]])->upgrades['b_seed'], 'clamp b_seed max_level 4');
    eq(0, $h(['upgrades' => 'x'])->upgrades['b_seed']);
    eq(9, count($h(['cells' => 'x'])->gardens[0])); eq(9, count($h(['cells' => [null]])->gardens[0]));
    $c = $h(['cells' => grid([0 => ['plant' => 'a', 'planted_at' => $T5 + 999, 'ready_at' => $T5 + 1e9, 'wilt_at' => $T5 + 2e9]])])->gardens[0][0];
    ok($c === null || ($c['planted_at'] <= $T5 && $c['ready_at'] <= $T5 + 60 + 1e-6 && $c['wilt_at'] <= $c['ready_at'] + 600 + 1e-6), 'cellule hostile clampee');
    eq(null, $h(['cells' => grid([0 => ['plant' => 'zzz', 'planted_at' => $T5, 'ready_at' => $T5, 'wilt_at' => $T5 + 9]])])->gardens[0][0]);
    eq(null, $h(['cells' => grid([0 => ['plant' => 'a', 'planted_at' => $T5, 'ready_at' => $T5 + 1]])])->gardens[0][0], 'wilt_at absent');
    ok($h(['mut_last' => $T5 + 5000])->toArray()['mut_last'] <= $T5);
    // JSON aller-retour (session) d un etat v4
    $j = json_decode((string)json_encode(v4raw($c5, $T5, ['money' => 5, 'cells' => grid([0 => cellA($T5)])])), true);
    $s = GameState::fromArray($j, $c5, $T5); eq(5, $s->money); eq('seed', $s->gardens[0][0]['origin']);
});
test('v5 migration : VRAI catalogue, etat v4 complet', function () {
    $real = \Http\Boot::catalog(); $T = 7000000.0;
    $raw = array_replace(legacy5(GameState::new($real, $T)->toArray()), [
        'v' => 4, 'money' => 777, 'plants' => ['clover' => 9, 'lucky_clover' => 2], 'seeds' => ['lucky_clover' => 4],
        'discovered' => ['clover' => true, 'lucky_clover' => true], 'upgrades' => ['clover_speed' => 2],
        'cells' => [mkc('clover', $T - 100, $T - 40, 600), null, null, null, mkc('lucky_clover', $T - 400, $T - 220, 600), null, null, null, null],
    ]);
    $s = GameState::fromArray($raw, $real, $T);
    eq(777, $s->money); eq(9, $s->plants['clover']); eq(4, $s->seeds['lucky_clover']); eq(2, $s->upgrades['clover_speed']);
    foreach (['clover_price', 'lucky_price', 'lucky_speed', 'lucky_mutation', 'lucky_seed'] as $u) { eq(0, $s->upgrades[$u] ?? 0, $u); }
    ok($s->discovered['lucky_clover'] === true); eq('seed', $s->gardens[0][4]['origin']);
    $b = (int)$real['plants']['lucky_clover']['seed_chance'];
    $h = Engine::harvest($s, $real, $T, 4, seqRng([$b + 1], $log)); ok($h->ok); ok($h->seedGained === false, 'v8 plante migree : tirage a la chance de base (base+1 echoue)'); eq([[1, 100]], $log['ranges']);
    $h2 = Engine::harvest($s, $real, $T, 4, seqRng([$b], $log)); ok($h2->seedGained === true, 'v8 : la chance de base reussit');
    eq(4, $h->state->seeds['lucky_clover'], 'graines v4 conservees');
    $p = Engine::plant($s, $real, $T, 'lucky_clover', 1, boom()); ok($p->ok, 'graine v4 plantable'); eq(3, $p->state->seeds['lucky_clover']);
});

// ---------- StateView v5 ----------
test('v5 StateView : champs plants_catalog, cellules (origin), ameliorations current/next/unit/target', function () use ($T5) {
    $real = \Http\Boot::catalog();
    $s = GameState::fromArray(array_replace(legacy5(GameState::new($real, $T5)->toArray()), [
        'discovered' => ['clover' => true, 'lucky_clover' => true], 'upgrades' => ['clover_price' => 1, 'lucky_seed' => 4, 'clover_speed' => 5],
        'cells' => grid([0 => mkc('clover', $T5 - 10, $T5 + 50, 600, 'seed'), 1 => mkc('lucky_clover', $T5 - 10, $T5 + 50, 600, 'mutation')]),
    ]), $real, $T5);
    $v = toA(\View\StateView::build($s, $real, $T5));
    eq('seed', $v['grid']['cells'][0]['origin']); eq('mutation', $v['grid']['cells'][1]['origin']);
    $pc = $v['plants_catalog'];
    foreach ($pc as $id => $p) { if (empty($s->discovered[$id])) { continue; } ok(array_key_exists('seed_price', $p), "v8 seed_price present (decouvert $id)"); ok(array_key_exists('seed_chance', $p) && array_key_exists('seed_chance_effective', $p) && array_key_exists('sell_bonus_pct', $p) && array_key_exists('sell_price_effective', $p), "champs v5 ($id)"); }
    eq(null, $pc['clover']['seed_price']); eq(null, $pc['lucky_clover']['seed_price'], 'vente de graines non debloquee : prix masque');
    eq(null, $pc['clover']['seed_chance']); eq(null, $pc['clover']['seed_chance_effective']);
    $b = (int)$real['plants']['lucky_clover']['seed_chance'];
    eq($b, $pc['lucky_clover']['seed_chance']); eq(min(100, $b + 4 * (int)$real['upgrades']['lucky_seed']['effect']['per_level']), $pc['lucky_clover']['seed_chance_effective'], 'v8 : effective apres 4 niveaux');
    eq(10, $pc['clover']['sell_bonus_pct']); near($real['plants']['clover']['sell_price'] * 1.1, (float)$pc['clover']['sell_price_effective']);
    $u = $v['upgrades'];
    foreach (['name', 'description', 'level', 'max_level', 'effect_type', 'target', 'unit', 'current', 'next', 'next_cost'] as $k) { ok(array_key_exists($k, $u['clover_speed']), "cle $k"); }
    ok(!array_key_exists('grow_seconds_after', $u['clover_speed']), 'grow_seconds_after supprime');
    eq('seconds', $u['clover_speed']['unit']); eq(42, $u['clover_speed']['current'], 'niveau max (3) : 42 s'); eq(null, $u['clover_speed']['next'], 'next null au max'); eq(null, $u['clover_speed']['next_cost']);
    eq('plant', $u['clover_speed']['target']['kind']); eq('clover', $u['clover_speed']['target']['id']); eq('clover', $u['clover_speed']['target']['plant_id']);
    eq('bonus_pct', $u['clover_price']['unit']); eq(10, $u['clover_price']['current']); eq(20, $u['clover_price']['next']);
    eq('pct', $u['lucky_seed']['unit']); eq(min(100, $b + 4 * (int)$real['upgrades']['lucky_seed']['effect']['per_level']), $u['lucky_seed']['current']); eq(100, $u['lucky_seed']['next'], 'v8 : lucky_seed niveau 4, prochain 100'); eq(5, $u['lucky_seed']['max_level']);
    eq('bp', $u['lucky_mutation']['unit']); eq(700, $u['lucky_mutation']['current']); eq(800, $u['lucky_mutation']['next']);
    eq('recipe', $u['lucky_mutation']['target']['kind']); eq('bp1', $u['lucky_mutation']['target']['id'], 'id opaque v9'); eq('lucky_clover', $u['lucky_mutation']['target']['plant_id']);
    $g = (int)$real['plants']['lucky_clover']['grow_seconds'];
    eq($g, $u['lucky_speed']['current']); eq((int)round($g * 0.9), $u['lucky_speed']['next']); eq('Four-Leaf Clover', $u['lucky_speed']['target']['plant_name']);
    // non decouverte : nom masque, chances masquees
    $v0 = toA(\View\StateView::build(GameState::new($real, $T5), $real, $T5));
    ok(!isset($v0['upgrades']['lucky_seed']), 'lucky_seed masquee tant que non decouvert'); eq(null, $v0['plants_catalog']['lucky_clover']['seed_chance_effective']); eq(null, $v0['plants_catalog']['lucky_clover']['seed_chance']);
    ok(!array_key_exists('seed_price', $v0['plants_catalog']['lucky_clover']), 'v8 : seed_price ABSENT pour une plante non decouverte (pas de fuite)');
    eq('???', $v0['plants_catalog']['lucky_clover']['name']);
    eq(0, $v0['plants_catalog']['lucky_clover']['sell_bonus_pct']); eq(null, $v0['plants_catalog']['lucky_clover']['sell_price_effective']);
    $j = json_encode($v0); ok($j !== false && !str_contains($j, 'NAN') && !str_contains($j, 'INF'));
});

// ---------- Source ----------
test('v8 Source : not_buyable absent partout ; buy_seed present cote serveur et api.js', function () {
    $root = dirname(__DIR__);
    $files = array_merge(glob($root . '/src/*/*.php'), glob($root . '/src/*.php'), glob($root . '/public/*.php'), glob($root . '/public/js/*.js'), glob($root . '/public/js/*/*.js'));
    foreach ($files as $f) {
        $c = (string)file_get_contents($f);
        ok(!str_contains($c, 'not_buyable'), basename($f) . ' contient not_buyable');
    }
    ok(str_contains((string)file_get_contents($root . '/src/Http/ApiRequest.php'), 'buy_seed'), 'ApiRequest declare buy_seed');
    ok(str_contains((string)file_get_contents($root . '/src/Http/ApiHandler.php'), 'buySeed'), 'ApiHandler route buy_seed');
});
