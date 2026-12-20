<?php
declare(strict_types=1);
// Tests v8 (inclus par run.php) : buy_seed, chance de graine 50 %, lucky_seed recalibre, state, migration/import JDM7.
// Helpers : test, ok, eq, mk, mkc, grid, seqRng, boom, st7, sv, codeArr, base7, dec7 (v7.php).

use Game\{Rules, GameState, Engine, SaveCodec};

$real8 = \Http\Boot::catalog();
$T8 = 1000000.0;
// Achat de graines ouvert par defaut (une amelioration par plante) ; le verrou est teste a part.
function st8(array $over = []): GameState { global $real8, $T8; $over['upgrades'] = ($over['upgrades'] ?? []) + ['seed_shop' => 1, 'sunflower_shop' => 1, 'moon_lily_shop' => 1, 'golden_orchid_shop' => 1, 'lotus_shop' => 1]; return mk($real8, $T8, $over); }
const DISC8 = ['clover' => true, 'lucky_clover' => true];

test('v8 buySeed : succes (50 $ => -50, +1 graine), sans RNG, sans seed_gained', function () use ($real8, $T8) {
    $s = st8(['discovered' => DISC8, 'money' => 120, 'seeds' => ['lucky_clover' => 2]]);
    $r = Engine::buySeed($s, $real8, $T8, 'lucky_clover', boom());
    ok($r->ok, (string)$r->error); eq(70, $r->state->money); eq(3, $r->state->seeds['lucky_clover']); ok($r->seedGained === null, 'pas de seed_gained'); eq(null, $r->error);
    $r = Engine::buySeed($r->state, $real8, $T8, 'lucky_clover', boom()); ok($r->ok); eq(20, $r->state->money); eq(4, $r->state->seeds['lucky_clover']);
    $r = Engine::buySeed($r->state, $real8, $T8, 'lucky_clover', boom()); ok(!$r->ok); eq('insufficient_funds', $r->error); eq(20, $r->state->money); eq(4, $r->state->seeds['lucky_clover']);
    $r = Engine::buySeed(st8(['discovered' => DISC8, 'money' => 50]), $real8, $T8, 'lucky_clover', boom()); ok($r->ok, 'exactement 50'); eq(0, $r->state->money); eq(1, $r->state->seeds['lucky_clover']);
    $r = Engine::buySeed(st8(['discovered' => DISC8, 'money' => 49]), $real8, $T8, 'lucky_clover', boom()); eq('insufficient_funds', $r->error, '49 $');
});
test('v8 buySeed : erreurs dans l ORDRE (premier echec gagne), aucun debit', function () use ($real8, $T8) {
    $rich = ['money' => 1000];
    foreach (['zzz', '', 'Clover'] as $id) { eq('unknown_plant', Engine::buySeed(st8(), $real8, $T8, $id, boom())->error, "id '$id'"); }
    $r = Engine::buySeed(st8(['discovered' => ['clover' => true], 'money' => 0]), $real8, $T8, 'lucky_clover', boom());
    eq('not_discovered', $r->error, 'cachee et sans fonds => not_discovered (jamais le prix)');
    $r = Engine::buySeed(st8(['money' => 1000]), $real8, $T8, 'lucky_clover', boom()); eq('not_discovered', $r->error, 'cachee avec fonds'); eq(1000, $r->state->money);
    $r = Engine::buySeed(st8(['money' => 0]), $real8, $T8, 'clover', boom()); eq('not_for_sale', $r->error, 'trefle gratuit, sans fonds');
    $r = Engine::buySeed(st8($rich), $real8, $T8, 'clover', boom()); eq('not_for_sale', $r->error); eq(1000, $r->state->money); ok(!isset($r->state->seeds['clover']), 'jamais de stock de graine gratuite');
    $full = st8(['discovered' => DISC8, 'money' => 0, 'seeds' => ['lucky_clover' => Rules::MAX_COUNT]]);
    eq('inventory_full', Engine::buySeed($full, $real8, $T8, 'lucky_clover', boom())->error, 'stock max, sans fonds => inventory_full');
    $full = st8(['discovered' => DISC8, 'money' => 1000, 'seeds' => ['lucky_clover' => Rules::MAX_COUNT]]);
    $r = Engine::buySeed($full, $real8, $T8, 'lucky_clover', boom()); eq('inventory_full', $r->error); eq(1000, $r->state->money, 'aucun debit'); eq(Rules::MAX_COUNT, $r->state->seeds['lucky_clover']);
    $r = Engine::buySeed(st8(['discovered' => DISC8, 'money' => 1000, 'seeds' => ['lucky_clover' => Rules::MAX_COUNT - 1]]), $real8, $T8, 'lucky_clover', boom());
    ok($r->ok); eq(Rules::MAX_COUNT, $r->state->seeds['lucky_clover']); eq(950, $r->state->money);
    $r2 = Engine::buySeed($r->state, $real8, $T8, 'lucky_clover', boom()); eq('inventory_full', $r2->error); eq(950, $r2->state->money);
    eq('insufficient_funds', Engine::buySeed(st8(['discovered' => DISC8, 'money' => 0]), $real8, $T8, 'lucky_clover', boom())->error);
});
test('v8 buySeed : graine achetee plantable, etat inchange sur echec, graine non revendable', function () use ($real8, $T8) {
    $s = st8(['discovered' => DISC8, 'money' => 50]);
    $r = Engine::buySeed($s, $real8, $T8 + 10, 'lucky_clover', boom()); ok($r->ok);
    $p = Engine::plant($r->state, $real8, $T8 + 10, 'lucky_clover', 0, boom()); ok($p->ok, 'plantable'); eq(0, $p->state->seeds['lucky_clover']);
    $x = Engine::sell($r->state, $real8, $T8, 'lucky_clover', 1, boom()); eq('insufficient_plants', $x->error, 'une graine ne se vend pas');
    $f = st8(['discovered' => DISC8, 'money' => 10]);
    $r = Engine::buySeed($f, $real8, $T8, 'lucky_clover', boom()); eq($f->toArray(), $r->state->toArray(), 'echec : etat strictement inchange');
});
test('v8 chance de graine : 50 puis +10/niveau jusqu a 100, jamais > 100, frontieres de tirage', function () use ($real8, $T8) {
    $sc = fn(int $n) => Rules::seedChancePct($real8, st8(['discovered' => DISC8, 'upgrades' => ['lucky_seed' => $n]]), 'lucky_clover');
    eq([50, 60, 70, 80, 90, 100], array_map($sc, [0, 1, 2, 3, 4, 5]));
    eq(100, $sc(99), 'niveau hostile clampe');
    $u = $real8['upgrades']['lucky_seed'];
    eq(5, $u['max_level']); eq(10, $u['effect']['per_level']); eq(100, $u['max_pct']);
    $money = 100000; $pl = 1000; $s = st8(['discovered' => DISC8, 'money' => $money, 'plants' => ['lucky_clover' => $pl]]);
    for ($n = 1; $n <= 5; $n++) {
        $r = Engine::buyUpgrade($s, $real8, $T8, 'lucky_seed', boom()); ok($r->ok, "niveau $n " . (string)$r->error);
        $money -= 60 * $n; $pl -= 2 * $n; eq($money, $r->state->money, "argent n=$n"); eq($pl, $r->state->plants['lucky_clover'], "plantes n=$n"); $s = $r->state;
    }
    eq(100000 - 900, $s->money, 'total 900 $'); eq(1000 - 30, $s->plants['lucky_clover'], 'total 30 trefles');
    eq('max_level', Engine::buyUpgrade($s, $real8, $T8, 'lucky_seed', boom())->error);
    $cell = fn() => mkc('lucky_clover', $T8 - 300, $T8 - 100, 600, 'seed');
    $h = fn(int $v, int $lv = 0) => Engine::harvest(st8(['discovered' => DISC8, 'upgrades' => ['lucky_seed' => $lv], 'cells' => grid([0 => $cell()])]), $real8, $T8, 0, seqRng([$v], $log));
    ok($h(50)->seedGained === true, '50 <= 50'); ok($h(51)->seedGained === false, '51 > 50');
    ok($h(81, 3)->seedGained === false, '81 > 80'); ok($h(80, 3)->seedGained === true, '80 <= 80');
    $r = Engine::harvest(st8(['discovered' => DISC8, 'upgrades' => ['lucky_seed' => 5], 'cells' => grid([0 => $cell()])]), $real8, $T8, 0, boom()); ok($r->seedGained === true, '100 % sans tirage');
});
test('v8 StateView : seed_price seulement pour plantes decouvertes, max_count, pas de fuite', function () use ($real8, $T8) {
    $v0 = sv(GameState::new($real8, $T8), $real8, $T8);
    eq(Rules::MAX_COUNT, $v0['max_count']); ok(is_int($v0['max_count']));
    $pc = $v0['plants_catalog'];
    ok(array_key_exists('seed_price', $pc['clover']) && $pc['clover']['seed_price'] === null, 'trefle : seed_price null');
    ok(!array_key_exists('seed_price', $pc['lucky_clover']), 'cachee : cle seed_price ABSENTE'); eq('???', $pc['lucky_clover']['name']);
    $j = (string)json_encode($v0); ok(!str_contains($j, '"seed_price":50'), 'prix 50 ne fuit pas'); ok(!str_contains($j, 'Four-Leaf'), 'nom cache');
    $j = (string)json_encode(\View\StateView::build(GameState::new($real8, $T8), $real8, $T8, 'fr'), JSON_UNESCAPED_UNICODE);
    ok(!str_contains($j, 'feuilles') && !str_contains($j, '"seed_price":50'), 'FR : pas de spoiler');
    $v1 = sv(st8(['discovered' => DISC8]), $real8, $T8);
    eq(50, $v1['plants_catalog']['lucky_clover']['seed_price']); eq(50, $v1['plants_catalog']['lucky_clover']['seed_chance']); eq(50, $v1['plants_catalog']['lucky_clover']['seed_chance_effective']);
    $m = Engine::tick(st8(['cells' => grid([3 => mkc('clover', $T8 - 100, $T8 - 40, 600), 5 => mkc('clover', $T8 - 100, $T8 - 40, 600)])]), $real8, $T8 + 60, seqRng([1], $log));
    ok(isset($m->discovered['lucky_clover']), 'decouverte par mutation');
    eq(50, sv($m, $real8, $T8 + 60)['plants_catalog']['lucky_clover']['seed_price'], 'prix visible apres decouverte');
});
test('v8 messages : not_for_sale EN/FR', function () {
    eq('This seed is not for sale.', \View\StateView::message('not_for_sale')); eq("Cette graine n'est pas en vente.", \View\StateView::message('not_for_sale', 'fr'));
});
test('v8 ApiRequest : schema buy_seed exact', function () {
    $src = (string)file_get_contents(dirname(__DIR__) . '/src/Http/ApiRequest.php');
    ok(preg_match("/'buy_seed'\s*=>\s*\['plant'\s*=>\s*'id'\]/", $src) === 1, "SCHEMAS['buy_seed'] = ['plant'=>'id']");
});
test('v8 migration / import JDM7 : partie conservee, lucky_seed niveau 4 => 90 %, niveau 5 achetable, > 5 clampe', function () use ($real8, $T8) {
    $old = base7(['v' => 5, 'money' => 777, 'plants' => ['clover' => 9, 'lucky_clover' => 2], 'seeds' => ['lucky_clover' => 4], 'discovered' => ['clover' => true, 'lucky_clover' => true],
        'upgrades' => ['clover_speed' => 2, 'lucky_seed' => 4]]);
    $s = dec7(codeArr($old)); ok($s instanceof GameState, 'JDM7 v7 importable : ' . (is_string($s) ? $s : ''));
    eq(777, $s->money); eq(4, $s->seeds['lucky_clover']); eq(4, $s->upgrades['lucky_seed']); eq(\Game\GameState::VERSION, $s->toArray()['v']);
    eq(90, Rules::seedChancePct($real8, $s, 'lucky_clover'), 'niveau 4 : 90 %');
    $r = Engine::buyUpgrade($s->with(['money' => 1000, 'plants' => ['lucky_clover' => 20]]), $real8, $T8, 'lucky_seed', boom()); ok($r->ok, 'niveau 5 achetable : ' . (string)$r->error);
    eq(100, Rules::seedChancePct($real8, $r->state, 'lucky_clover')); eq(1000 - 300, $r->state->money); eq(10, $r->state->plants['lucky_clover']);
    foreach ([6, 99, 1000000] as $lv) { $c = dec7(codeArr(array_replace($old, ['upgrades' => ['lucky_seed' => $lv]]))); eq(5, $c->upgrades['lucky_seed'], "niveau $lv => 5"); }
    $e = SaveCodec::encode($s); $back = SaveCodec::decode($e, $real8, $T8); eq($s->toArray(), $back->toArray(), 'aller-retour');
    ok(str_starts_with($e, 'JDM7.'), 'prefixe JDM7 inchange');
    $j = (string)json_encode($s->toArray()); ok(!str_contains($j, 'seed_price') && !str_contains($j, 'seed_chance'), 'etat persistant sans seed_price');
    $rs = Engine::reset($real8, $T8); eq(GameState::new($real8, $T8)->toArray(), $rs->state->toArray());
});
test('v8 vrai catalogue : plantes non gratuites => prix entier > vente', function () use ($real8) {
    foreach ($real8['plants'] as $id => $p) {
        ok(array_key_exists('seed_price', $p), "seed_price $id");
        if ($p['seed_free']) { ok($p['seed_price'] === null, "$id gratuit => null"); }
        else { ok(is_int($p['seed_price']) && $p['seed_price'] > $p['sell_price'] && $p['seed_price'] <= 1_000_000_000, "$id prix coherent"); }
    }
});
