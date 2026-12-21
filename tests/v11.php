<?php
declare(strict_types=1);
// Tests v11 lot A (inclus par run.php) : Golden Market (clients, livraison, jetons, ameliorations, migration, import hostile, fuites, i18n).
// Helpers : test, ok, eq, mk, seqRng, boom, codeArr, dec7, sv (run.php, v7.php).

use Game\{Rules, GameState, Engine, Market, SaveCodec};

$c11 = \Http\Boot::catalog();
$T11 = 1000000.0;
const ALL11 = ['clover', 'lucky_clover', 'sunflower', 'moon_lily', 'golden_orchid'];
// Valeurs derivees du catalogue reel (le rebalance ne doit pas casser ces tests) : delai du marche, cout d'ouverture, couts d'achat, jetons du plan lotus.
function d11(int $lv = 0): float { global $c11; return (float)max((int)$c11['market']['delay_min'], intdiv((int)$c11['market']['delay_base'] * (100 - 10 * $lv), 100)); }
function oc11(): int { global $c11; return (int)$c11['market']['open_cost']['golden_orchid']; }
function uc11(string $id, int $lv = 0): int { global $c11; return (int)$c11['market']['upgrades'][$id]['costs'][$lv]; }
function lt11(): int { global $c11; return (int)$c11['mutations']['celestial_alignment']['blueprint']['tokens']; }

/** Marche ouvert (par defaut) : $mk remplace des cles de market, $ups ses niveaux, $disc les plantes decouvertes. */
function mkt11(array $mk = [], array $ups = [], ?array $disc = null, array $plants = [], int $tokens = 0, array $over = []): GameState {
    global $c11, $T11;
    $m = Market::fresh($c11);
    $m['open'] = true;
    $m['next_at'] = $T11 + 300.0;
    $m = array_replace($m, $mk);
    $m['ups'] = array_replace($m['ups'], $ups);
    $d = [];
    foreach (array_keys($c11['plants']) as $p) { $d[$p] = false; }
    foreach ($disc ?? ALL11 as $p) { $d[$p] = true; }
    $base = GameState::new($c11, $T11)->toArray();
    $pl = array_replace($base['plants'], $plants);
    return mk($c11, $T11, array_replace(['discovered' => array_replace($base['discovered'], $d), 'plants' => $pl, 'tokens' => $tokens, 'market' => $m], $over));
}
function cust11(string $type = 'normal', array $items = [['plant' => 'clover', 'qty' => 40]], array $o = []): array {
    global $T11;
    return array_replace(['id' => 1, 'type' => $type, 'persona' => 0, 'name' => [0, 0], 'line' => 0, 'items' => $items, 'arrived_at' => $T11 - 100.0], $o);
}
/** Recompense attendue, calculee depuis le catalogue : [[plante, qty]], type, bonus total en bp. */
function rw11(array $items, string $type, int $bp): int {
    global $c11;
    $base = 0; foreach ($items as [$p, $q]) { $base += $q * $c11['market']['plants'][$p]['unit']; }
    return intdiv($base * $c11['market']['types'][$type]['reward_bp'] * (10000 + $bp) + 50000000, 100000000);
}
const C40 = [['clover', 40]];
/** RNG fixe qui ne declenche jamais perfect (> 800). */
function noPerfect11(): callable { return fn(int $a, int $b): int => 10000; }

// ---------- Generation des clients (RNG injecte) ----------
test('v11 client normal : ordre exact des tirages, plantes decouvertes seulement', function () use ($c11, $T11) {
    $s = mkt11();
    $c = Market::generate($c11, $s, $T11, seqRng([10000, 1, 30, 2, 5, 3, 1], $log));
    eq('normal', $c['type']); eq([['plant' => 'clover', 'qty' => 30]], $c['items']); eq(2, $c['persona']); eq([5, 3], $c['name']); eq(1, $c['line']);
    eq(1, $c['id']); eq($T11, $c['arrived_at']);
    eq([[1, 10000], [1, 60], [20, 40], [0, 3], [0, 11], [0, 7], [0, 2]], $log['ranges'], 'type, espece, quantite, persona, prenom, titre, ligne');
});
test('v11 client riche : x2 quantite, rep 1 requise, espece moon_lily debloquee', function () use ($c11, $T11) {
    $s = mkt11(['rep' => 5]);
    $c = Market::generate($c11, $s, $T11, seqRng([1000, 85, 4, 0, 0, 0, 0], $log));
    eq('rich', $c['type']); eq([['plant' => 'moon_lily', 'qty' => 8]], $c['items']);
    eq(rw11([['moon_lily', 8]], 'rich', 200), Market::reward($c11, $s, $c, false, 0), 'recompense riche : formule XII.6, rep niv. 1');
    $s0 = mkt11();
    eq('normal', Market::generate($c11, $s0, $T11, seqRng([1000, 1, 30, 0, 0, 0, 0], $l0))['type'], 'rep 0 : riche reverse sur normal');
});
test('v11 client VIP : 2 especes >= sunflower, contrats 2 + rep 3 requis', function () use ($c11, $T11) {
    $s = mkt11(['rep' => 35], ['market_contracts' => 2]);
    $c = Market::generate($c11, $s, $T11, seqRng([200, 1, 1, 10, 4, 0, 0, 0, 0], $log));
    eq('vip', $c['type']); eq([['plant' => 'sunflower', 'qty' => 15], ['plant' => 'moon_lily', 'qty' => 6]], $c['items']);
    $lo = mkt11(['rep' => 35], ['market_contracts' => 1]);
    ok(Market::generate($c11, $lo, $T11, seqRng([200, 1, 1, 1, 1, 1, 1, 1, 1, 1], $l2))['type'] !== 'vip', 'contrats 1 : pas de VIP');
    $lr = mkt11(['rep' => 15], ['market_contracts' => 2]);
    ok(Market::generate($c11, $lr, $T11, seqRng([200, 1, 1, 1, 1, 1, 1, 1, 1, 1], $l3))['type'] !== 'vip', 'rep 2 : pas de VIP');
});
test('v11 client golden : 3 especes max (2 candidates ici), boost orchid x2, conditions rep 4 + contrats 3', function () use ($c11, $T11) {
    $s = mkt11(['rep' => 70], ['market_contracts' => 3]);
    $c = Market::generate($c11, $s, $T11, seqRng([10, 1, 1, 3, 1, 0, 0, 0, 0], $log));
    eq('golden', $c['type']); eq(['moon_lily', 'golden_orchid'], array_column($c['items'], 'plant'), 'seulement 2 candidates : min 1, max disponible');
    eq([1, 55], $log['ranges'][1], 'poids total 25 + 15 x2 = 55');
    foreach ($c['items'] as $it) { ok($it['qty'] >= 1 && $it['qty'] <= Market::qtyMax($c11, $it['plant'], 'golden', 3), 'qty bornee'); }
    $n = mkt11(['rep' => 70], ['market_contracts' => 2]);
    ok(Market::generate($c11, $n, $T11, seqRng([10, 1, 1, 1, 1, 1, 1, 1, 1, 1], $l2))['type'] !== 'golden', 'contrats 2 : pas de golden');
});
test('v11 generate : uniquement des plantes decouvertes, jamais d espece non decouverte, null si aucune', function () use ($c11, $T11) {
    $s = mkt11([], [], ['clover', 'golden_orchid']);
    for ($r = 1; $r <= 10000; $r += 997) {
        $c = Market::generate($c11, $s, $T11, fn(int $a, int $b): int => min($b, max($a, $r)));
        ok($c === null || array_diff(array_column($c['items'], 'plant'), ['clover']) === [], 'orchid exclue (rep 0), seules decouvertes demandees');
    }
    $k = $c11; $k['market']['plants'] = ['golden_orchid' => $c11['market']['plants']['golden_orchid']]; $none = mkt11([], [], ['golden_orchid']);
    eq(null, Market::generate($k, $none, $T11, fn(int $a, int $b): int => $a), 'aucune plante demandable => null (commande impossible non generee)');
});
test('v11 tick : aucune plante demandable => pas de client, next_at repousse, serial inchange', function () use ($c11, $T11) {
    $k = $c11; $k['market']['plants'] = ['golden_orchid' => $c11['market']['plants']['golden_orchid']]; $s = mkt11(['next_at' => $T11 - 5], [], ['golden_orchid']);
    $n = Engine::tick($s, $k, $T11, fn(int $a, int $b): int => $a);
    eq(null, $n->market['customer']); eq($T11 + d11(), $n->market['next_at']); eq(0, $n->market['serial']);
});

// ---------- Tick : absence, ordre, marche ferme ----------
test('v11 tick : 10 h d absence = 1 seul client, arrived_at = now, puis client conserve (zero tirage)', function () use ($c11, $T11) {
    $s = mkt11(['next_at' => $T11]);
    $now = $T11 + 36000.0;
    $n = Engine::tick($s, $c11, $now, seqRng([10000, 1, 30, 0, 0, 0, 0], $log));
    eq(7, $log['n'], 'un seul client = 7 tirages'); eq($now, $n->market['customer']['arrived_at']); eq(1, $n->market['serial']);
    $n2 = Engine::tick($n, $c11, $now + 36000.0, boom());
    eq($n->market['customer'], $n2->market['customer'], 'client present conserve, jamais expire ni remplace');
});
test('v11 tick : ordre mutations -> marche (plante muteee demandable le meme tick)', function () use ($c11, $T11) {
    $C = mkc('clover', $T11 - 1000, $T11 - 500, 600); $g = gridN(3, [0 => $C, 2 => $C]);
    $s = mkt11(['next_at' => $T11], [], ['clover', 'golden_orchid'], [], 0, ['gardens' => [$g], 'mut_last' => $T11]);
    $n = Engine::tick($s, $c11, $T11 + 60, seqRng([HIT, 10000, 30, 5, 0, 0, 0, 0], $log));
    ok(isset($n->discovered['lucky_clover']), 'mutation appliquee');
    eq('lucky_clover', $n->market['customer']['items'][0]['plant'], 'poids total 10+20 : pick 30 = lucky_clover, decouvert par la mutation du meme tick');
});
test('v11 marche ferme : zero tirage RNG, etat marche inchange (orchid decouverte ou non)', function () use ($c11, $T11) {
    foreach ([['clover'], ALL11] as $disc) {
        $s = mkt11(['open' => false, 'next_at' => 0.0], [], $disc);
        $n = Engine::tick($s, $c11, $T11 + 99999, boom());
        eq($s->market, $n->market, 'marche ferme inchange');
        eq(0, $n->tokens);
    }
    $o = mkt11(['next_at' => $T11 + 500]);
    eq(null, Engine::tick($o, $c11, $T11 + 100, boom())->market['customer'], 'ouvert mais pas l heure : zero tirage');
});

// ---------- Ouverture ----------
test('v11 open_market : succes (-cout d ouverture en orchids, next_at +60, tokens 0), erreurs dans l ordre, rien ne change hors tick', function () use ($c11, $T11) {
    $s = mkt11(['open' => false, 'next_at' => 0.0], [], ALL11, ['golden_orchid' => oc11() + 1]);
    $r = Engine::openMarket($s, $c11, $T11, boom());
    ok($r->ok, 'ouvre'); eq(1, $r->state->plants['golden_orchid']); eq(true, $r->state->market['open']); eq($T11 + 60.0, $r->state->market['next_at']); eq(0, $r->state->tokens);
    $r2 = Engine::openMarket($r->state, $c11, $T11, boom()); eq('market_open', $r2->error);
    $r3 = Engine::openMarket(mkt11(['open' => false], [], ['clover'], ['golden_orchid' => 9]), $c11, $T11, boom()); eq('market_locked', $r3->error);
    $poor = mkt11(['open' => false], [], ALL11, ['golden_orchid' => oc11() - 1]);
    $r4 = Engine::openMarket($poor, $c11, $T11, boom()); eq('insufficient_plants', $r4->error); eq($poor->toArray(), $r4->state->toArray(), 'echec : etat inchange');
});

// ---------- Livraison ----------
test('v11 deliver : succes atomique (stock, jetons, rep, stats, serie, next_at), reste inchange', function () use ($c11, $T11) {
    $items = [['plant' => 'clover', 'qty' => 40], ['plant' => 'lucky_clover', 'qty' => 5]];
    $s = mkt11(['customer' => cust11('normal', [['plant' => 'clover', 'qty' => 40]]), 'serial' => 1], [], null, ['clover' => 50, 'sunflower' => 3], 7, ['money' => 123]);
    $r = Engine::deliver($s, $c11, $T11, noPerfect11());
    ok($r->ok, 'succes'); eq(rw11(C40, 'normal', 0), $r->reward); eq(false, $r->perfect);
    $n = $r->state;
    eq(10, $n->plants['clover']); eq(3, $n->plants['sunflower'], 'autres stocks intacts'); eq(7 + $r->reward, $n->tokens); eq(123, $n->money);
    eq(null, $n->market['customer']); eq($T11 + d11(), $n->market['next_at']); eq(1, $n->market['rep']); eq(1, $n->market['streak']); eq(1, $n->market['stats']['delivered']); eq($r->reward, $n->market['stats']['earned']); eq($T11, $n->market['last_deliver_at']);
    eq($s->seeds, $n->seeds); eq($s->gardens, $n->gardens); eq($s->upgrades, $n->upgrades);
    // deux especes : tout ou rien
    $two = mkt11(['customer' => cust11('rich', $items)], ['market_contracts' => 1], null, ['clover' => 100, 'lucky_clover' => 4]);
    $f = Engine::deliver($two, $c11, $T11, noPerfect11());
    eq('insufficient_plants', $f->error, 'une espece manque : aucune livraison partielle'); eq($two->toArray(), $f->state->toArray(), 'echec : etat identique (tick sans effet)');
});
test('v11 deliver : commande impossible (stock insuffisant), no_customer, marche ferme', function () use ($c11, $T11) {
    $s = mkt11(['customer' => cust11()], [], null, ['clover' => 39]);
    $f = Engine::deliver($s, $c11, $T11, boom());
    eq('insufficient_plants', $f->error); eq($s->toArray(), $f->state->toArray()); eq(39, $f->state->plants['clover']);
    eq('no_customer', Engine::deliver(mkt11(), $c11, $T11, boom())->error);
    eq('market_locked', Engine::deliver(mkt11(['open' => false]), $c11, $T11, boom())->error);
});
test('v11 deliver : double livraison = 1 succes + no_customer, un seul credit', function () use ($c11, $T11) {
    $s = mkt11(['customer' => cust11()], [], null, ['clover' => 200]);
    $r1 = Engine::deliver($s, $c11, $T11, noPerfect11());
    $r2 = Engine::deliver($r1->state, $c11, $T11, noPerfect11());
    ok($r1->ok, 'premier'); ok(!$r2->ok, 'second'); eq('no_customer', $r2->error);
    eq($r1->state->tokens, $r2->state->tokens, 'un seul credit'); eq($r1->state->plants, $r2->state->plants, 'un seul debit');
    eq($r1->state->toArray(), $r2->state->toArray(), 'echec : seul le tick');
});
test('v11 perfect : <= 800 => +1000 bp et +1 rep, 801 non ; un tirage rng(1,10000) seulement a la livraison', function () use ($c11, $T11) {
    $s = mkt11(['customer' => cust11()], [], null, ['clover' => 50]);
    $p = Engine::deliver($s, $c11, $T11, seqRng([800], $log));
    ok($p->perfect, 'perfect a 800'); eq(rw11(C40, 'normal', 1000), $p->reward); eq(2, $p->state->market['rep']); eq([[1, 10000]], $log['ranges']);
    $n = Engine::deliver($s, $c11, $T11, seqRng([801], $l2)); eq(false, $n->perfect); eq(rw11(C40, 'normal', 0), $n->reward); eq(1, $n->state->market['rep']);
});
test('v11 serie : paliers 3/5/10, remise a 1 hors fenetre (arrivee > 30 min, ou derniere livraison trop ancienne ou jamais)', function () use ($c11, $T11) {
    foreach ([[1, 0], [2, 0], [3, 500], [4, 500], [5, 1000], [9, 1000], [10, 2000], [30, 2000]] as [$st, $bp]) { eq($bp, Market::streakBp($st), "palier $st"); }
    $mk = fn(array $o) => mkt11(array_replace(['customer' => cust11(), 'streak' => 2, 'best_streak' => 6, 'last_deliver_at' => $T11 - 500], $o), [], null, ['clover' => 50]);
    $r = Engine::deliver($mk([]), $c11, $T11, noPerfect11());
    eq(3, $r->state->market['streak']); eq(rw11(C40, 'normal', 500), $r->reward, 'palier 3 : +500 bp'); eq(6, $r->state->market['best_streak']);
    eq(1, Engine::deliver($mk(['last_deliver_at' => $T11 - 2500.0]), $c11, $T11, noPerfect11())->state->market['streak'], 'derniere livraison > 1800 + delai');
    eq(1, Engine::deliver($mk(['last_deliver_at' => 0.0]), $c11, $T11, noPerfect11())->state->market['streak'], 'jamais livre');
    eq(1, Engine::deliver($mk(['customer' => cust11('normal', [['plant' => 'clover', 'qty' => 40]], ['arrived_at' => $T11 - 1801.0])]), $c11, $T11, noPerfect11())->state->market['streak'], 'client arrive il y a > 30 min');
    eq(3, Engine::deliver($mk(['customer' => cust11('normal', [['plant' => 'clover', 'qty' => 40]], ['arrived_at' => $T11 - 1800.0])]), $c11, $T11, noPerfect11())->state->market['streak'], 'exactement 1800 : dans la fenetre');
    $b = Engine::deliver($mk(['streak' => 9, 'best_streak' => 9]), $c11, $T11, noPerfect11());
    eq(10, $b->state->market['best_streak']); eq(rw11(C40, 'normal', 2000), $b->reward, 'palier 10 : +2000 bp');
});

// ---------- Jetons ----------
test('v11 jetons : plafond MAX_TOKENS, jamais negatif, depense exacte', function () use ($c11, $T11) {
    $s = mkt11(['customer' => cust11()], [], null, ['clover' => 50], Rules::MAX_TOKENS - 3);
    eq(Rules::MAX_TOKENS, Engine::deliver($s, $c11, $T11, noPerfect11())->state->tokens, 'plafonne');
    $p = mkt11(['rep' => 0], [], null, [], uc11('market_deals') - 1);
    $f = Engine::buyMarketUpgrade($p, $c11, $T11, 'market_deals', boom());
    eq('insufficient_tokens', $f->error); eq(uc11('market_deals') - 1, $f->state->tokens); eq($p->toArray(), $f->state->toArray());
    $b = Engine::buyMarketUpgrade(mkt11([], [], null, [], uc11('market_deals')), $c11, $T11, 'market_deals', boom());
    eq(0, $b->state->tokens, 'exactement le cout : tokens 0, jamais < 0'); eq(1, $b->state->market['ups']['market_deals']);
});

// ---------- Ameliorations ----------
test('v11 achats : niveaux, couts du catalogue, MAX, locked (rep), unknown_upgrade, marche ferme', function () use ($c11, $T11) {
    $s = mkt11(['rep' => 120], [], null, [], 1000000);
    $t = 1000000;
    foreach ($c11['market']['upgrades'] as $id => $u) { if (isset($u['family'])) { continue; }
        for ($l = 0; $l < $u['max_level']; $l++) {
            $r = Engine::buyMarketUpgrade($s, $c11, $T11, (string)$id, boom());
            ok($r->ok, "$id niv " . ($l + 1)); $t -= $u['costs'][$l]; eq($t, $r->state->tokens, "cout $id niv " . ($l + 1)); eq($l + 1, $r->state->market['ups'][$id]);
            $s = $r->state;
        }
        $m = Engine::buyMarketUpgrade($s, $c11, $T11, (string)$id, boom()); eq('max_level', $m->error, "$id MAX"); eq($s->toArray(), $m->state->toArray());
    }
    $g = mkt11([], [], null, [], 100000);
    foreach (['market_attraction', 'market_generous', 'market_contracts'] as $id) {
        $e = Engine::buyMarketUpgrade($g, $c11, $T11, $id, boom()); eq('locked', $e->error, "$id verrouille rep 0"); eq($g->toArray(), $e->state->toArray());
    }
    foreach (['nope', '', 'mastery_speed', 'market_deals ', '__proto__'] as $id) { eq('unknown_upgrade', Engine::buyMarketUpgrade($g, $c11, $T11, $id, boom())->error, 'id ' . var_export($id, true)); }
    eq('market_locked', Engine::buyMarketUpgrade(mkt11(['open' => false], [], null, [], 999), $c11, $T11, 'market_deals', boom())->error);
});
test('v11 delai : delay_base x (100-10 niv)/100, plancher delay_min, next_at = livraison + delai', function () use ($c11, $T11) {
    foreach ([0, 1, 2, 3, 4, 5] as $l) { eq((int)d11($l), Market::delay($c11, mkt11([], ['market_frequency' => $l])), "niv $l"); }
    $b = (int)$c11['market']['delay_base']; $hi = $c11; $hi['market']['delay_min'] = intdiv($b * 60, 100) + 40;
    eq($hi['market']['delay_min'], Market::delay($hi, mkt11([], ['market_frequency' => 5])), 'plancher');
    eq(intdiv($b * 90, 100), Market::delay($hi, mkt11([], ['market_frequency' => 1])), 'niv 1 au dessus du plancher');
    $s = mkt11(['customer' => cust11()], ['market_frequency' => 3], null, ['clover' => 50]);
    eq($T11 + d11(3), Engine::deliver($s, $c11, $T11, noPerfect11())->state->market['next_at']);
});
test('v11 recompense recalculee : achat de deals avec client present change l apercu ET le gain', function () use ($c11, $T11) {
    $s = mkt11(['customer' => cust11()], [], null, ['clover' => 50], uc11('market_deals'));
    eq(rw11(C40, 'normal', 0), Market::previewReward($c11, $s, $s->market['customer'], $T11));
    $b = Engine::buyMarketUpgrade($s, $c11, $T11, 'market_deals', boom());
    eq(rw11(C40, 'normal', 1000), Market::previewReward($c11, $b->state, $b->state->market['customer'], $T11));
    $d = Engine::deliver($b->state, $c11, $T11, noPerfect11()); eq(rw11(C40, 'normal', 1000), $d->reward); eq($d->reward, $d->state->tokens);
    $gen = mkt11(['customer' => cust11('rich', [['plant' => 'clover', 'qty' => 10]])], ['market_generous' => 2, 'market_deals' => 1], null, [], 0);
    eq(rw11([['clover', 10]], 'rich', 3000), Market::reward($c11, $gen, $gen->market['customer'], false, 0), 'generous ne s applique qu aux non normaux');
    $gn = mkt11(['customer' => cust11()], ['market_generous' => 2]); eq(rw11(C40, 'normal', 0), Market::reward($c11, $gn, $gn->market['customer'], false, 0));
});

// ---------- Migration et import ----------
$b9 = function (array $mk = [], array $o = []) use ($c11, $T11): array {
    $s = mkt11(array_replace(['customer' => cust11(), 'serial' => 1, 'rep' => 5, 'streak' => 2, 'best_streak' => 3, 'last_deliver_at' => $T11 - 500.0, 'next_at' => $T11 + 100.0,
        'stats' => ['delivered' => 4, 'earned' => 90, 'vip_seen' => 1]], $mk), ['market_deals' => 2], null, ['clover' => 70], 55, $o);
    return $s->toArray();
};
function imp11(array $a): string|GameState { return dec7(codeArr($a)); }
test('v11 migration v8 -> v9 : tokens 0, marche ferme, partie conservee, champs forges ignores', function () use ($c11, $T11) {
    $base = mkt11([], [], null, ['clover' => 9], 0, ['money' => 321])->toArray();
    $v8 = $base; $v8['v'] = 8; unset($v8['tokens'], $v8['market']);
    $n = GameState::fromArray($v8, $c11, $T11);
    eq(GameState::VERSION, $n->toArray()['v']); eq(0, $n->tokens); eq(false, $n->market['open']); eq(Market::fresh($c11), $n->market);
    eq(321, $n->money); eq(9, $n->plants['clover']);
    $forged = $v8; $forged['tokens'] = 999; $forged['market'] = $base['market'];
    $f = GameState::fromArray($forged, $c11, $T11); eq(0, $f->tokens, 'tokens v8 ignores'); eq(false, $f->market['open'], 'market v8 ignore');
    $d = dec7(codeArr($v8)); ok($d instanceof GameState && !$d->market['open'], 'import code v8');
    eq('import_unsupported_version', dec7(codeArr(array_replace($base, ['v' => GameState::VERSION + 1]))), 'version suivante refusee');
});
test('v11 JDM7 aller-retour : marche, client, jetons, ameliorations restitues', function () use ($c11, $T11, $b9) {
    $s = GameState::fromArray($b9(), $c11, $T11);
    $d = dec7(SaveCodec::encode($s));
    ok($d instanceof GameState, 'decode'); eq($s->toArray(), $d->toArray()); eq(55, $d->tokens); eq(2, $d->market['ups']['market_deals']);
    eq(cust11(), $d->market['customer']);
});
function hostile11(string $name, callable $mut, callable $check): void {
    global $b9, $T11;
    test("v11 import hostile : $name", function () use ($b9, $mut, $check, $T11) {
        $a = $b9(); $mut($a); $d = imp11($a);
        ok($d instanceof GameState, 'jamais d exception, jamais de refus : ' . (is_string($d) ? $d : ''));
        if ($d instanceof GameState) { $check($d, $T11); }
    });
}
hostile11('tokens negatif', function (&$a) { $a['tokens'] = -5; }, fn($d) => eq(0, $d->tokens));
hostile11('tokens > MAX', function (&$a) { $a['tokens'] = Rules::MAX_TOKENS + 1; }, fn($d) => eq(Rules::MAX_TOKENS, $d->tokens));
hostile11('tokens PHP_INT_MAX', function (&$a) { $a['tokens'] = PHP_INT_MAX; }, fn($d) => eq(Rules::MAX_TOKENS, $d->tokens));
hostile11('tokens float', function (&$a) { $a['tokens'] = 12.5; }, fn($d) => eq(0, $d->tokens));
hostile11('tokens chaine', function (&$a) { $a['tokens'] = '999'; }, fn($d) => eq(0, $d->tokens));
hostile11('tokens avec marche ferme', function (&$a) { $a['market']['open'] = false; $a['tokens'] = 500; }, fn($d) => eq(0, $d->tokens));
hostile11('market.open = 1 (non booleen)', function (&$a) { $a['market']['open'] = 1; }, fn($d) => eq(false, $d->market['open']));
hostile11('market.open = true sans orchid decouverte', function (&$a) { $a['discovered']['golden_orchid'] = false; }, function ($d) { eq(false, $d->market['open']); eq(0, $d->tokens); eq(null, $d->market['customer']); });
hostile11('market ferme : client, ups, rep remis a zero', function (&$a) { $a['market']['open'] = false; }, function ($d) { eq(null, $d->market['customer']); eq(0, array_sum($d->market['ups'])); eq(0, $d->market['rep']); });
hostile11('market = chaine', function (&$a) { $a['market'] = 'x'; }, fn($d) => eq(false, $d->market['open']));
hostile11('market.rep negatif', function (&$a) { $a['market']['rep'] = -1; }, fn($d) => eq(0, $d->market['rep']));
hostile11('market.rep enorme', function (&$a) { $a['market']['rep'] = PHP_INT_MAX; }, fn($d) => eq(Market::MAX_REP, $d->market['rep']));
hostile11('market.rep chaine', function (&$a) { $a['market']['rep'] = '70'; }, fn($d) => eq(0, $d->market['rep']));
hostile11('market.streak > best_streak', function (&$a) { $a['market']['streak'] = 50; $a['market']['best_streak'] = 3; }, fn($d) => eq(3, $d->market['streak']));
hostile11('market.streak negatif', function (&$a) { $a['market']['streak'] = -9; }, fn($d) => eq(0, $d->market['streak']));
hostile11('market.best_streak enorme', function (&$a) { $a['market']['best_streak'] = PHP_INT_MAX; }, fn($d) => eq(Market::MAX_REP, $d->market['best_streak']));
hostile11('market.best_streak float', function (&$a) { $a['market']['best_streak'] = 2.5; }, fn($d) => eq(0, $d->market['streak']));
hostile11('market.last_deliver_at futur', function (&$a) { $a['market']['last_deliver_at'] = 9e12; }, fn($d, $T) => ok($d->market['last_deliver_at'] <= $T, 'borne par now'));
hostile11('market.last_deliver_at negatif', function (&$a) { $a['market']['last_deliver_at'] = -50; }, fn($d) => eq(0.0, $d->market['last_deliver_at']));
hostile11('market.last_deliver_at chaine', function (&$a) { $a['market']['last_deliver_at'] = 'now'; }, fn($d) => eq(0.0, $d->market['last_deliver_at']));
hostile11('market.next_at lointain', function (&$a) { $a['market']['next_at'] = 1e15; }, fn($d, $T) => ok($d->market['next_at'] <= $T + 600, 'ramene a now + delai'));
hostile11('market.next_at chaine', function (&$a) { $a['market']['next_at'] = 'x'; }, fn($d, $T) => ok(is_float($d->market['next_at']) && $d->market['next_at'] <= $T + 600));
hostile11('market.serial negatif', function (&$a) { $a['market']['serial'] = -4; }, fn($d) => ok($d->market['serial'] >= $d->market['customer']['id'], 'serial >= id du client'));
hostile11('market.serial enorme', function (&$a) { $a['market']['serial'] = PHP_INT_MAX; }, fn($d) => eq(Market::MAX_SERIAL, $d->market['serial']));
hostile11('stats.delivered negatif', function (&$a) { $a['market']['stats']['delivered'] = -1; }, fn($d) => eq(0, $d->market['stats']['delivered']));
hostile11('stats.earned enorme', function (&$a) { $a['market']['stats']['earned'] = PHP_INT_MAX; }, fn($d) => ok($d->market['stats']['earned'] <= Rules::MAX_MONEY));
hostile11('stats.vip_seen chaine', function (&$a) { $a['market']['stats']['vip_seen'] = 'many'; }, fn($d) => eq(0, $d->market['stats']['vip_seen']));
hostile11('stats = liste', function (&$a) { $a['market']['stats'] = [1, 2, 3]; }, fn($d) => eq(0, $d->market['stats']['delivered']));
hostile11('ups niveau > max (jetons non rembourses)', function (&$a) { $a['market']['ups']['market_deals'] = 99; }, function ($d) { eq(5, $d->market['ups']['market_deals']); eq(55, $d->tokens); });
hostile11('ups niveau negatif', function (&$a) { $a['market']['ups']['market_frequency'] = -3; }, fn($d) => eq(0, $d->market['ups']['market_frequency']));
hostile11('ups niveau chaine', function (&$a) { $a['market']['ups']['market_generous'] = '3'; }, fn($d) => eq(0, $d->market['ups']['market_generous']));
hostile11('ups id inconnu et cle mastery_*', function (&$a) { $a['market']['ups']['evil'] = 9; $a['market']['ups']['mastery_speed'] = 2; }, function ($d) use ($c11) { eq(array_keys(Market::fresh($c11)['ups']), array_keys($d->market['ups']), 'seuls les ids du catalogue'); });
hostile11('cle marche supplementaire (reward, tokens)', function (&$a) { $a['market']['reward'] = 99999; $a['market']['customer']['reward'] = 99999; $a['market']['tokens'] = 5; }, function ($d) { ok(!isset($d->market['reward']) && !isset($d->market['customer']['reward']) && !isset($d->market['tokens']), 'rien lu'); eq(['id', 'type', 'persona', 'name', 'line', 'items', 'arrived_at'], array_keys($d->market['customer'])); });
hostile11('client : type inconnu', function (&$a) { $a['market']['customer']['type'] = 'god'; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : type non chaine', function (&$a) { $a['market']['customer']['type'] = ['vip']; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : plante inconnue', function (&$a) { $a['market']['customer']['items'][0]['plant'] = 'zzz'; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : plante non decouverte', function (&$a) { $a['market']['customer']['items'][0]['plant'] = 'moon_lily'; $a['discovered']['moon_lily'] = false; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : qty 0', function (&$a) { $a['market']['customer']['items'][0]['qty'] = 0; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : qty > max du type', function (&$a) { $a['market']['customer']['items'][0]['qty'] = 41; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : qty flottante', function (&$a) { $a['market']['customer']['items'][0]['qty'] = 5.5; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : doublon de plante', function (&$a) { $a['market']['customer']['items'][] = ['plant' => 'clover', 'qty' => 1]; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : trop d especes pour le type', function (&$a) { $a['market']['customer']['items'][] = ['plant' => 'lucky_clover', 'qty' => 1]; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : items vides', function (&$a) { $a['market']['customer']['items'] = []; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : items non liste', function (&$a) { $a['market']['customer']['items'] = ['x' => ['plant' => 'clover', 'qty' => 1]]; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : prenom hors bornes', function (&$a) { $a['market']['customer']['name'] = [12, 0]; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : titre negatif', function (&$a) { $a['market']['customer']['name'] = [0, -1]; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : nom a 3 elements', function (&$a) { $a['market']['customer']['name'] = [0, 0, 0]; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : persona 4', function (&$a) { $a['market']['customer']['persona'] = 4; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : ligne 3', function (&$a) { $a['market']['customer']['line'] = 3; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : id 0', function (&$a) { $a['market']['customer']['id'] = 0; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : arrived_at chaine', function (&$a) { $a['market']['customer']['arrived_at'] = 'hier'; }, fn($d) => eq(null, $d->market['customer']));
hostile11('client : arrived_at futur', function (&$a) { $a['market']['customer']['arrived_at'] = 9e15; }, fn($d, $T) => ok($d->market['customer'] !== null && $d->market['customer']['arrived_at'] <= $T, 'borne par now'));
hostile11('client : invalide => prochain client dans now + delai', function (&$a) { $a['market']['customer']['type'] = 'god'; $a['market']['next_at'] = 0; }, fn($d, $T) => eq($T + d11(), $d->market['next_at']));

// ---------- Non-fuite (StateView) ----------
test('v11 non-fuite : partie neuve = market {status:locked}, aucun token ni client dans le JSON', function () use ($c11, $T11) {
    $v = sv(GameState::new($c11, $T11), $c11, $T11, 'en');
    eq(['status' => 'locked'], $v['market']);
    $j = json_encode($v);
    foreach (['"tokens"', 'customer', 'market_deals', 'Steady Footfall', 'Good Deals', 'Golden Token', 'open_cost', 'rep_points'] as $needle) { ok(!str_contains($j, $needle), "pas de $needle"); }
    $f = json_encode(sv(GameState::new($c11, $T11), $c11, $T11, 'fr')); ok(!str_contains($f, 'Affluence') && !str_contains($f, 'Bonnes affaires'), 'FR aussi');
});
test('v11 non-fuite : orchid decouverte, marche ferme = closed + cout seulement', function () use ($c11, $T11) {
    $s = mkt11(['open' => false], [], ALL11, ['golden_orchid' => oc11()], 0);
    $v = sv($s, $c11, $T11, 'en');
    eq(['status' => 'closed', 'open_cost' => ['golden_orchid' => oc11()], 'can_open' => true], $v['market']);
    $j = json_encode($v); foreach (['"tokens"', 'customer', 'Steady Footfall', 'Good Deals', 'next_in'] as $n) { ok(!str_contains($j, $n), "ferme : pas de $n"); }
    eq(false, sv(mkt11(['open' => false], [], ALL11, ['golden_orchid' => oc11() - 1]), $c11, $T11)['market']['can_open']);
});
test('v11 vue ouverte : client avec plantes decouvertes, ameliorations verrouillees sans nom ni prix, rien d interne', function () use ($c11, $T11) {
    $s = mkt11(['customer' => cust11('normal', [['plant' => 'clover', 'qty' => 40]], ['arrived_at' => $T11 - 9.0]), 'serial' => 7], [], null, ['clover' => 12], 30);
    $v = sv($s, $c11, $T11, 'fr')['market'];
    eq('open', $v['status']); eq(30, $v['tokens']); eq(0, $v['next_in'], 'client present'); eq(12, $v['customer']['items'][0]['owned']); eq(false, $v['customer']['can_deliver']); eq(rw11(C40, 'normal', 0), $v['customer']['reward']);
    foreach ($v['upgrades'] as $u) { if ($u['locked']) { eq(['id', 'locked'], array_keys($u), 'verrouille : id + locked seulement'); } }
    eq(['market_frequency', 'market_deals', 'market_attraction', 'market_generous', 'market_contracts'], array_column($v['upgrades'], 'id'));
    $j = json_encode($v); foreach (['serial', 'arrived_at', 'perfect', 'last_deliver_at'] as $n) { ok(!str_contains($j, $n), "interne $n absent"); }
    ok(str_contains($v['customer']['name'], ','), 'nom localise');
});

// ---------- i18n ----------
test('v11 parite EN/FR : market.php, customers.php et messages du marche', function () use ($c11) {
    foreach ($c11['market']['upgrades'] as $id => $u) {
        foreach (['name', 'description'] as $k) { eq(['en', 'fr'], array_keys($u[$k]), "$id $k cles"); ok(trim($u[$k]['en']) !== '' && trim($u[$k]['fr']) !== '' && $u[$k]['en'] !== $u[$k]['fr'], "$id $k EN != FR non vide"); }
        ok(!preg_match('/[àâäçéèêëîïôöùûüÿœ]/ui', $u['name']['en'] . $u['description']['en']), "$id sans accent en EN");
    }
    $cu = $c11['customers'];
    foreach (['first_names', 'titles'] as $k) { foreach ($cu[$k] as $i => $t) { eq(['en', 'fr'], array_keys($t), "$k $i"); ok($t['en'] !== '' && $t['fr'] !== '', "$k $i non vide"); } }
    eq(4, count($cu['lines'])); foreach ($cu['lines'] as $p => $ls) { eq(3, count($ls), "persona $p : 3 lignes"); foreach ($ls as $i => $t) { eq(['en', 'fr'], array_keys($t)); ok($t['en'] !== $t['fr'] && $t['en'] !== '', "ligne $p.$i"); } }
    $msg = \View\StateView::messages();
    foreach (['market_locked', 'market_open', 'no_customer', 'insufficient_tokens'] as $code) { ok(isset($msg[$code]) && $msg[$code]['en'] !== '' && $msg[$code]['fr'] !== '' && $msg[$code]['en'] !== $msg[$code]['fr'], "message $code EN/FR"); }
});


// ================= Lot B : lotus et Mastery =================
function mat11(string $p): array { global $T11; return mkc($p, $T11 - 1000, $T11 - 500, 600); }
/** Motif celestial complet sur une grille 5x5 (cible = centre 12) ; $skip : indices a omettre, $rep : [idx => cellule]. */
function lotusGrid11(array $skip = [], array $rep = [], ?callable $mat = null): array {
    $mat ??= 'mat11';
    $map = [];
    foreach ([2, 10, 14, 22] as $i) { $map[$i] = $mat('golden_orchid'); }
    foreach ([6, 7, 8, 11, 13, 16, 17, 18] as $i) { $map[$i] = $mat('moon_lily'); }
    foreach ($skip as $i) { unset($map[$i]); }
    foreach ($rep as $i => $c) { $map[$i] = $c; }
    return gridN(5, $map);
}
function lotusCand11(array $cells, int $size): array {
    global $c11, $T11;
    return array_values(array_map(fn($c) => $c['cell'], array_filter(Rules::mutationCandidates($c11, $cells, $size, $T11), fn($c) => $c['recipe'] === 'celestial_alignment')));
}
test('v11 lotus : recette 5x5 exacte, centre seulement, supports incomplets/non murs/faux = rien', function () use ($c11, $T11) {
    eq([12], lotusCand11(lotusGrid11(), 5), 'motif complet : cible au centre');
    foreach ([2, 10, 14, 22, 6, 7, 8, 11, 13, 16, 17, 18] as $i) { eq([], lotusCand11(lotusGrid11([$i]), 5), "support $i manquant"); }
    eq([], lotusCand11(lotusGrid11([], [7 => mkc('moon_lily', $T11 - 100, $T11 + 500, 600)]), 5), 'lys non mur');
    eq([], lotusCand11(lotusGrid11([], [2 => mkc('golden_orchid', $T11 - 100, $T11 + 500, 600)]), 5), 'orchid non mure');
    eq([], lotusCand11(lotusGrid11([], [2 => mkc('golden_orchid', $T11 - 3000, $T11 - 2000, 600)]), 5), 'orchid fanee');
    eq([], lotusCand11(lotusGrid11([], [2 => mat11('moon_lily')]), 5), 'mauvaise plante au sommet');
    eq([], lotusCand11(lotusGrid11([], [7 => mat11('golden_orchid')]), 5), 'orchid sur l anneau');
    eq([], lotusCand11(lotusGrid11([], [12 => mat11('clover')]), 5), 'cible occupee');
    // motif decale d une case : deborde du 5x5, aucune cible ailleurs qu au centre
    $shift = []; foreach ([2, 10, 14, 22] as $i) { $shift[$i + 1] = mat11('golden_orchid'); }
    foreach ([6, 7, 8, 11, 13, 16, 17, 18] as $i) { $shift[$i + 1] = mat11('moon_lily'); }
    ok(!in_array(13, lotusCand11(gridN(5, $shift), 5), true), 'cible decalee refusee');
});
test('v11 lotus : 3x3 et 4x4 jamais de candidat ni d erreur, 4 autres recettes inchangees', function () use ($c11, $T11) {
    $ring = fn(int $n, int $c) => gridN($n, array_fill_keys([$c - $n - 1, $c - $n, $c - $n + 1, $c - 1, $c + 1, $c + $n - 1, $c + $n, $c + $n + 1], mat11('moon_lily')));
    eq([], lotusCand11($ring(3, 4), 3), '3x3'); eq([], lotusCand11($ring(4, 5), 4), '4x4');
    eq(['clover_sandwich', 'sunflower_cross', 'moon_lily_line', 'golden_orchid_corners', 'celestial_alignment'], array_keys($c11['mutations']), 'ordre des recettes');
    eq([700, 2000], [$c11['mutations']['clover_sandwich']['chance_bp'], $c11['mutations']['sunflower_cross']['chance_bp']]);
    $C = mat11('clover'); $s = mkt11(['open' => false], [], ['clover', 'lucky_clover'], [], 0, ['gardens' => [gridN(3, [1 => $C, 7 => $C])], 'mut_last' => $T11]);
    $n = Engine::tick($s, $c11, $T11 + 60, seqRng([HIT], $log));
    eq(1, $log['n'], 'un seul tirage : le lotus ne s ajoute pas'); eq('lucky_clover', $n->gardens[0][4]['plant']);
});
test('v11 lotus : mur le lotus mute au centre 5x5 (RNG), pas de tirage sans motif', function () use ($c11, $T11) {
    $s = mkt11([], [], [...ALL11], [], 0, ['gardens' => [lotusGrid11([], [], fn($p) => ($g = Rules::growSeconds($c11, GameState::new($c11, $T11), $p)) ? mkc($p, $T11 - 30 - $g, $T11 - 30, Rules::wiltSeconds($c11, GameState::new($c11, $T11), $p)) : null)], 'mut_last' => $T11 - 60, 'grid_size' => 5, 'upgrades' => array_replace(GameState::new($c11, $T11)->toArray()['upgrades'], ['grid_size' => 2])]);
    eq(5, $s->gridSize);
    $n = Engine::tick($s, $c11, $T11, seqRng([HIT], $log));
    eq('celestial_lotus', $n->gardens[0][12]['plant'], 'priorite : le motif le plus specifique (12 supports) precede orchid_corners (4)'); eq('mutation', $n->gardens[0][12]['origin']); ok(isset($n->discovered['celestial_lotus'])); eq(1, $log['n'], 'un seul tirage : la case n est plus candidate a orchid_corners');
    $m = Engine::tick($s, $c11, $T11, seqRng([MISS], $l2)); eq(null, $m->gardens[0][12]); ok($l2['n'] >= 1);
    $sw = mkt11(['open' => false], [], ['clover', 'lucky_clover'], [], 0, ['gardens' => [gridN(3, [1 => mat11('clover'), 7 => mat11('clover')])], 'mut_last' => $T11 - 60]);
    eq('lucky_clover', Engine::tick($sw, $c11, $T11, seqRng([HIT], $l3))->gardens[0][4]['plant'], 'sandwich garde la priorite');
});
test('v11 plan lotus : verrous (orchid, marche), jetons insuffisants, achat, deja possede, aucun effet de bord', function () use ($c11, $T11) {
    $bp = Rules::opaqueRecipe($c11, 'celestial_alignment');
    $fresh = GameState::new($c11, $T11);
    $r = Engine::buyBlueprint($fresh, $c11, $T11, $bp, boom()); eq('blueprint_locked', $r->error); eq($fresh->toArray(), $r->state->toArray());
    $closed = mkt11(['open' => false], [], ALL11, [], 0);
    eq('blueprint_locked', Engine::buyBlueprint($closed, $c11, $T11, $bp, boom())->error, 'orchid decouverte mais marche ferme');
    $poor = mkt11([], [], ALL11, ['golden_orchid' => 9], lt11() - 1, ['money' => 999999]);
    $f = Engine::buyBlueprint($poor, $c11, $T11, $bp, boom()); eq('insufficient_tokens', $f->error); eq($poor->toArray(), $f->state->toArray());
    $ok = mkt11([], [], ALL11, ['golden_orchid' => 9], lt11(), ['money' => 777]);
    $b = Engine::buyBlueprint($ok, $c11, $T11, $bp, boom());
    ok($b->ok, 'achat'); eq(0, $b->state->tokens); eq(777, $b->state->money, 'aucun $ debite'); eq(9, $b->state->plants['golden_orchid'], 'aucune plante debitee'); ok(in_array('celestial_alignment', $b->state->blueprints, true));
    eq('blueprint_owned', Engine::buyBlueprint($b->state, $c11, $T11, $bp, boom())->error);
    eq('unknown_recipe', Engine::buyBlueprint($ok, $c11, $T11, 'celestial_alignment', boom())->error, 'id interne refuse');
});
test('v11 non-fuite lotus : partie neuve et orchid decouverte/marche ferme, JSON et messages d erreur', function () use ($c11, $T11) {
    $needles = ['lotus', 'Lotus', 'celestial', 'Celestial', 'céleste', 'lotus_speed', '35000'];
    foreach ([GameState::new($c11, $T11), mkt11(['open' => false], [], ALL11, ['golden_orchid' => 5], 0)] as $k => $s) {
        foreach (['en', 'fr'] as $lang) {
            $j = json_encode(sv($s, $c11, $T11, $lang), JSON_UNESCAPED_UNICODE);
            foreach ($needles as $n) { ok(!str_contains($j, $n), "etat $k/$lang : pas de $n"); }
        }
        $e = Engine::buyBlueprint($s, $c11, $T11, 'bp5', boom());
        $ej = json_encode([$e->error, \View\StateView::message((string)$e->error), \View\StateView::message((string)$e->error, 'fr'), sv($e->state, $c11, $T11)], JSON_UNESCAPED_UNICODE);
        foreach ($needles as $n) { ok(!str_contains($ej, $n), "erreur $k : pas de $n"); }
    }
    $open = sv(mkt11([], [], ALL11, [], lt11() + 100), $c11, $T11);
    $card = array_values(array_filter($open['blueprints'], fn($b) => $b['recipe'] === 'bp5'));
    eq(1, count($card), 'carte plan visible : orchid + marche ouvert'); eq(['tokens' => lt11()], $card[0]['cost']); ok(!isset($card[0]['result']) && !isset($card[0]['pattern']), 'nom du lotus et motif masques');
    $oj = json_encode($open, JSON_UNESCAPED_UNICODE); foreach (['Celestial', 'lotus_speed', 'celestial_lotus'] as $n) { ok(!str_contains($oj, $n), "plan non possede : pas de $n"); }
});
test('v11 client : lotus demande seulement si decouvert ET rep 3 ; sinon jamais', function () use ($c11, $T11) {
    $with = mkt11(['rep' => 35], [], [...ALL11, 'celestial_lotus']);
    $c = Market::generate($c11, $with, $T11, seqRng([10000, 110, 2, 0, 0, 0, 0], $log));
    eq([['plant' => 'celestial_lotus', 'qty' => 2]], $c['items']); eq([1, 110], $log['ranges'][1], 'poids total 110');
    eq(rw11([['celestial_lotus', 2]], 'normal', 600), Market::reward($c11, $with, $c, false, 0), 'recompense lotus, rep niv. 3');
    foreach ([[mkt11(['rep' => 120], [], ALL11), 'non decouvert'], [mkt11(['rep' => 15], [], [...ALL11, 'celestial_lotus']), 'rep 2']] as [$s, $why]) {
        for ($r = 1; $r <= 110; $r += 3) {
            $c = Market::generate($c11, $s, $T11, fn(int $a, int $b): int => min($b, max($a, $r)));
            ok($c === null || !in_array('celestial_lotus', array_column($c['items'], 'plant'), true), "lotus jamais demande ($why)");
        }
    }
    $f = GameState::fromArray(array_replace(mkt11(['rep' => 35, 'customer' => cust11('normal', [['plant' => 'celestial_lotus', 'qty' => 1]])], [], ALL11)->toArray(), []), $c11, $T11);
    eq(null, $f->market['customer'], 'import : client lotus sans lotus decouvert refuse');
    $d = mkt11(['rep' => 35, 'customer' => cust11('normal', [['plant' => 'celestial_lotus', 'qty' => 2]])], [], [...ALL11, 'celestial_lotus'], ['celestial_lotus' => 2]);
    $r = Engine::deliver($d, $c11, $T11, noPerfect11()); ok($r->ok); eq(0, $r->state->plants['celestial_lotus']); eq(rw11([['celestial_lotus', 2]], 'normal', 600), $r->reward, 'reward lotus');
});
test('v11 lotus : jardinier recolte et replante, graine par mutation, stock et vente', function () use ($c11, $T11) {
    $base = GameState::new($c11, $T11)->toArray();
    $cells = array_fill(0, 9, null); $cells[4] = ['plant' => 'celestial_lotus', 'planted_at' => $T11 - 1000, 'ready_at' => $T11 - 10, 'wilt_at' => $T11 + 400, 'origin' => 'mutation'];
    $s = mkt11(['open' => false], [], [...ALL11, 'celestial_lotus'], [], 0, ['gardens' => [$cells], 'mut_last' => $T11 - 120, 'upgrades' => array_replace($base['upgrades'], ['gardener' => 1])]);
    $n = Engine::tick($s, $c11, $T11, seqRng([MISS], $log));
    eq(1, $n->plants['celestial_lotus'], 'recolte'); eq(0, $n->seeds['celestial_lotus'], 'graine d origine mutation obtenue puis consommee par le replantage');
    ok($n->gardens[0][4] !== null && $n->gardens[0][4]['plant'] === 'celestial_lotus' && $n->gardens[0][4]['ready_at'] > $T11 - 10, 'replante');
    eq(720, Rules::growSeconds($c11, $n, 'celestial_lotus'));
    $v = Engine::sell($n, $c11, $T11, 'celestial_lotus', 1, boom()); ok($v->ok); eq(35000, $v->state->money - $n->money, 'prix 35000');
});

// ---------- Mastery ----------
$FAMS11 = ['mastery_speed' => 'grow_time_pct', 'mastery_price' => 'sell_price_pct', 'mastery_mutation' => 'mutation_chance_bp'];
function allMax11(array $cat, array $mastery): array {
    $u = [];
    foreach ($cat['upgrades'] as $id => $_) { $u[$id] = Rules::effectiveMaxLevel($cat, $mastery, (string)$id); }
    return $u;
}
test('v11 Mastery : achat (rep 2 + famille au max classique), couts, locked, niveaux bonus', function () use ($c11, $T11) {
    $base = GameState::new($c11, $T11)->toArray();
    $atMax = fn(array $ups) => array_replace($base['upgrades'], $ups);
    $s = mkt11(['rep' => 15], [], null, [], 100000, ['upgrades' => $atMax(['clover_speed' => 3])]);
    $b = Engine::buyMarketUpgrade($s, $c11, $T11, 'mastery_speed', boom(), true); ok($b->ok, 'achat'); eq(99750, $b->state->tokens); eq(1, $b->state->market['ups']['mastery_speed']);
    eq(3, Rules::effectiveMaxLevel($c11, $s, 'clover_speed')); ok(Rules::effectiveMaxLevel($c11, $b->state, 'clover_speed') > 3, 'plafond releve');
    eq($c11['upgrades']['clover_price']['max_level'], Rules::effectiveMaxLevel($c11, $b->state, 'clover_price'), 'autre famille intacte');
    $lowRep = mkt11(['rep' => 5], [], null, [], 100000, ['upgrades' => $atMax(['clover_speed' => 3])]);
    eq('locked', Engine::buyMarketUpgrade($lowRep, $c11, $T11, 'mastery_speed', boom(), true)->error, 'rep 1');
    $noFam = mkt11(['rep' => 15], [], null, [], 100000);
    $e = Engine::buyMarketUpgrade($noFam, $c11, $T11, 'mastery_speed', boom(), true); eq('locked', $e->error, 'aucune amelioration de la famille au max'); eq($noFam->toArray(), $e->state->toArray());
    eq('unknown_upgrade', Engine::buyMarketUpgrade($s, $c11, $T11, 'mastery_speed', boom())->error, 'mastery via buy_market_upgrade');
    eq('unknown_upgrade', Engine::buyMarketUpgrade($s, $c11, $T11, 'market_deals', boom(), true)->error, 'market_* via buy_mastery');
    $m2 = Engine::buyMarketUpgrade($b->state, $c11, $T11, 'mastery_speed', boom(), true); ok($m2->ok); eq(99150, $m2->state->tokens);
    eq('max_level', Engine::buyMarketUpgrade($m2->state, $c11, $T11, 'mastery_speed', boom(), true)->error);
    // achat classique au-dela du max, avec et sans Mastery
    $rich = ['money' => 10000000, 'plants' => array_replace($base['plants'], ['clover' => 500])];
    $nm = mkt11(['rep' => 15], [], null, [], 0, ['upgrades' => $atMax(['clover_speed' => 3])] + $rich);
    eq('max_level', Engine::buyUpgrade($nm, $c11, $T11, 'clover_speed', boom())->error, 'sans Mastery');
    $wm = mkt11(['rep' => 15], ['mastery_speed' => 1], null, [], 0, ['upgrades' => $atMax(['clover_speed' => 3])] + $rich);
    $u = Engine::buyUpgrade($wm, $c11, $T11, 'clover_speed', boom()); ok($u->ok, 'avec Mastery : niveau 4'); eq(4, $u->state->upgrades['clover_speed']);
});
test('v11 Mastery : limites absolues a Mastery maximale (croissance > 0, max_bp <= 3000, prix <= 1000 %, graine <= 100)', function () use ($c11, $T11, $FAMS11) {
    $mx = array_map(fn($u) => $u['max_level'], array_intersect_key($c11['market']['upgrades'], $FAMS11));
    $s = mkt11(['rep' => 120], $mx, null, [], 0, ['upgrades' => allMax11($c11, $mx)]);
    foreach ($c11['upgrades'] as $id => $u) {
        $eff = Rules::effectiveMaxLevel($c11, $s, (string)$id); $t = $u['effect']['type'];
        eq($eff, $s->upgrades[$id], "$id importe au max effectif (pas d ecretage)");
        if ($t === 'seed_chance_pct') { eq($u['max_level'], $eff, "$id : famille seed exclue"); }
        if ($t === 'grow_time_pct') { $cl = $s->with(['upgrades' => array_replace($s->upgrades, [$id => $u['max_level']])]); ok(Rules::growSeconds($c11, $cl, $u['effect']['plant']) >= $u['min_grow_seconds'], "$id : plancher classique tenu sans niveau bonus"); }
    }
    foreach ($c11['plants'] as $pid => $_) {
        ok(Rules::growSeconds($c11, $s, (string)$pid) > 0, "$pid croissance > 0"); ok(Rules::sellBonusPct($c11, $s, (string)$pid) <= 1000, "$pid prix <= 1000 %");
        $sc = Rules::seedChancePct($c11, $s, (string)$pid); ok($sc === null || $sc <= 100, "$pid graine <= 100");
    }
    foreach ($c11['mutations'] as $rid => $_) { ok(Rules::mutationChanceBp($c11, $s, (string)$rid) <= 3000, "$rid chance <= 3000 bp"); }
    // niveau juste au-dessus de l effMax : refuse par l import (clampe)
    $over = $s->toArray(); foreach ($c11['upgrades'] as $id => $u) { $over['upgrades'][$id] = 99; }
    $d = GameState::fromArray($over, $c11, $T11);
    foreach ($c11['upgrades'] as $id => $u) { eq(Rules::effectiveMaxLevel($c11, $d, (string)$id), $d->upgrades[$id], "$id : 99 clampe a l effMax"); }
});
test('v23 Mastery : +2 niveaux par niveau de Mastery a TOUTES les ameliorations de la famille, chacun utile, listes dans le detail', function () use ($c11, $T11, $FAMS11) {
    foreach ($FAMS11 as $mid => $fam) {
        foreach ([0, 1, 2] as $m) {
            $s = mkt11(['rep' => 120], [$mid => $m], null, [], 0); $seen = 0;
            foreach ($c11['upgrades'] as $id => $u) {
                $in = $u['effect']['type'] === $fam; $max = $u['max_level'] + ($in ? 2 * $m : 0); eq($max, Rules::effectiveMaxLevel($c11, $s, (string)$id), "$mid $m : $id");
                if (!$in) { continue; }
                $seen++; $prev = null;
                for ($n = 0; $n <= $max; $n++) { $v = Rules::effectValue($c11, $s->with(['upgrades' => array_replace($s->upgrades, [$id => $n])]), (string)$id); if ($prev !== null) { ok($fam === 'grow_time_pct' ? $v < $prev && $v > 0 : $v > $prev, "$id niveau $n sans effet : $prev -> $v"); } $prev = $v; }
            }
            ok($seen >= 5, "$mid couvre toutes les plantes");
        }
        $all = array_fill_keys(array_keys($c11['plants']), true);
        $full = mkt11(['rep' => 120], [$mid => 2], null, [], 0, ['discovered' => $all, 'upgrades' => array_map(fn($u) => $u['max_level'], $c11['upgrades'])]);
        foreach (toA(\View\StateView::build($full, $c11, $T11, 'en'))['upgrades'] as $id => $v) {
            $b = $c11['upgrades'][$id]['effect']['type'] === $fam ? 4 : 0; eq([$b, $c11['upgrades'][$id]['max_level'] + $b + 1], [$v['bonus_levels'], count($v['levels'])], "$id : niveaux bonus listes"); if ($b) { ok(isset($v['next_cost']['money'], end($v['levels'])['value'], end($v['levels'])['cost']), "$id : achetable, effet et prix affiches"); }
        }
    }
});
test('v11 Mastery : aller-retour JDM7 avec Mastery maximale, ni ecretee ni remboursee ; sans Mastery, clamp', function () use ($c11, $T11, $FAMS11) {
    $mx = array_map(fn($u) => $u['max_level'], array_intersect_key($c11['market']['upgrades'], $FAMS11));
    $s = mkt11(['rep' => 120], $mx, null, [], 4242, ['upgrades' => allMax11($c11, $mx)]);
    $d = dec7(SaveCodec::encode($s)); ok($d instanceof GameState, 'decode');
    eq($s->toArray(), $d->toArray()); eq(4242, $d->tokens); eq($s->upgrades, $d->upgrades);
    $forged = $s->toArray(); foreach ($FAMS11 as $id => $_) { $forged['market']['ups'][$id] = 0; }
    $f = dec7(codeArr($forged)); ok($f instanceof GameState);
    foreach ($c11['upgrades'] as $id => $u) { eq(Rules::effectiveMaxLevel($c11, $f, (string)$id), $f->upgrades[$id], "$id sans Mastery : clampe"); ok($f->upgrades[$id] <= $u['max_level'], "$id <= max classique"); }
    eq(4242, $f->tokens, 'jetons non touches');
});
test('v24 economie : prix exponentiels, paliers, niveaux bonus chers, reglages valides, anciennes parties intactes', function () use ($c11, $T11) {
    $eco = $c11['economy']; $s = mkt11(['rep' => 120], ['mastery_speed' => 2, 'mastery_price' => 2, 'mastery_mutation' => 2], null, [], 0); $value = fn(array $k) => $k['money'] + array_sum(array_map(fn($p, $q) => $q * $c11['plants'][$p]['sell_price'], array_keys($k['plants']), $k['plants']));
    foreach ($c11['upgrades'] as $id => $u) {
        $id = (string)$id; $max = Rules::effectiveMaxLevel($c11, $s, $id); $prev = null; $first = Rules::upgradeCost($c11, $id, 1);
        eq(($u['level_costs'][1] ?? $u['cost'])['money'], $first['money'], "$id : niveau 1 au prix de base");
        for ($n = 1; $n <= $max; $n++) {
            $k = Rules::upgradeCost($c11, $id, $n); ok($k['money'] > 0 && $k['money'] < Rules::MAX_MONEY / 1000, "$id $n : prix atteignable"); if ($prev !== null) { ok($k['money'] >= $prev['money'] * 1.25 && $value($k) > $value($prev), "$id niveau $n : nettement plus cher"); } $prev = $k;
            if ($n === $u['max_level'] + 1) { ok($k['money'] >= $eco['bonus']['min_money'] && $k['money'] >= 2.5 * Rules::upgradeCost($c11, $id, $n - 1)['money'], "$id : premier niveau bonus bien plus cher"); }
        }
        if ($u['max_level'] > 1 && !isset($u['level_costs'])) { ok(isset($eco['growth'][$id]), "$id : multiplicateur propre"); }
    }
    // formule recalculee a la main : base 1200, x1,50, palier x1,25 au niveau 5, bonus x2
    eq([1800, 4050, 7590, 72100], array_map(fn($n) => Rules::upgradeCost($c11, 'moon_lily_price', $n)['money'], [2, 4, 5, 10])); eq(216000, Rules::upgradeCost($c11, 'moon_lily_price', 11)['money']);
    eq(Rules::MAX_MONEY, Rules::upgradeCost($c11, 'lotus_price', 500)['money'], 'jamais de debordement'); eq(Rules::MAX_COUNT, Rules::upgradeCost($c11, 'lotus_price', 500)['plants']['celestial_lotus']);
    $x = $c11; $x['economy']['growth']['clover_speed'] = 3.0; eq(45, Rules::upgradeCost($x, 'clover_speed', 2)['money'], 'reglage pris en compte'); unset($x['economy']['growth']['clover_speed']); $x['economy']['families']['grow_time_pct'] = 2; eq(30, Rules::upgradeCost($x, 'clover_speed', 2)['money'], 'repli sur la famille');
    foreach ([['growth', 'nope', 2.0], ['growth', 'clover_speed', 0.5], ['growth', 'clover_speed', '2'], ['families', 'nope', 2.0], ['milestone', 'every', 0], ['bonus', 'factor', 0], ['bonus', 'min_money', null]] as [$a, $b, $bad]) {
        $x = $c11; $x['economy'][$a][$b] = $bad; $thrown = false; try { Rules::validateCatalog($x); } catch (\Throwable) { $thrown = true; } ok($thrown, "economie refusee : $a.$b");
    }
    // partie existante : niveaux, argent et plantes inchanges par le nouveau tarif
    $old = mkt11(['rep' => 120], ['mastery_price' => 1], null, [], 5, ['money' => 1234, 'upgrades' => array_replace($s->upgrades, ['clover_price' => 6, 'lotus_seed' => 3])]); $d = dec7(SaveCodec::encode($old)); eq($old->toArray(), $d->toArray()); eq([6, 1234], [$d->upgrades['clover_price'], $d->money]);
    // Engine et vue annoncent et debitent le meme prix
    $rich = mkt11([], [], null, [], 0, ['money' => 1000, 'plants' => ['clover' => 100], 'upgrades' => ['clover_speed' => 1]]); $k = Rules::upgradeCost($c11, 'clover_speed', 2); $r = Engine::buyUpgrade($rich, $c11, $T11, 'clover_speed', boom()); ok($r->ok); eq(1000 - $k['money'], $r->state->money); eq($k, toA(\View\StateView::build($rich, $c11, $T11, 'en'))['upgrades']['clover_speed']['next_cost']);
});
test('v11 source : effectiveMaxLevel est la seule lecture de max_level des ameliorations (XII.0.1)', function () {
    global $root;
    foreach (glob($root . '/src/{Game,View,Http}/*.php', GLOB_BRACE) as $f) {
        if (basename($f) === 'Rules.php') { continue; }
        foreach (file($f) as $n => $line) {
            ok(!preg_match('/\[\'upgrades\'\]\[[^\]]+\]\[\'max_level\'\]|\$up(?:grade)?\[\'max_level\'\]/', $line) || str_contains($line, 'market'), basename($f) . ':' . ($n + 1) . ' lit max_level hors effectiveMaxLevel');
        }
    }
});
test('v21 ameliorations du marche : effet et cout de chaque niveau, rien pour une amelioration verrouillee', function () use ($c11, $T11) {
    $v = fn(GameState $s) => array_column(json_decode((string)json_encode(\View\StateView::build($s, $c11, $T11, 'en')), true)['market']['upgrades'], null, 'id');
    $s = mkt11(['rep' => 15], ['market_deals' => 2], null, [], 9999); $u = $v($s);
    eq([0, 10, 20, 30, 40, 50], array_column($u['market_deals']['levels'], 'value')); eq([null, ...$c11['market']['upgrades']['market_deals']['costs']], array_column($u['market_deals']['levels'], 'cost'));
    eq([20, 30, $c11['market']['upgrades']['market_deals']['costs'][2]], [$u['market_deals']['current'], $u['market_deals']['next'], $u['market_deals']['next_cost']]);
    // la valeur annoncee est celle obtenue apres achat
    foreach ($u as $id => $e) { if ($e['locked']) { continue; } $b = Engine::buyMarketUpgrade($s, $c11, $T11, $id, boom()); ok($b->ok, $id . $b->error); eq($e['next'], $v($b->state)[$id]['current'], $id); eq($e['next_cost'], $s->tokens - $b->state->tokens); }
    eq($c11['market']['delay_base'], $u['market_frequency']['levels'][0]['value']); eq(Market::delay($c11, mkt11([], ['market_frequency' => 3])), $u['market_frequency']['levels'][3]['value']);
    $n = $v(mkt11(['rep' => 0]))['market_contracts']; eq(['id' => 'market_contracts', 'locked' => true], $n);
});
