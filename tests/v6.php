<?php
declare(strict_types=1);
// Tests v6 (inclus par run.php) : deblocage progressif (requires), serveur maitre, anglais, migration v5.
// Helpers de run.php / v5.php : test, ok, eq, near, mk, mkc, grid, seqRng, boom, catalog5, disc, toA, tryCat.

use Game\{Rules, GameState, Engine};

$real6 = \Http\Boot::catalog();
$T6 = 1000000.0;
const BOTH6 = ['clover' => true, 'lucky_clover' => true];
const NEW6 = 26; // ameliorations v9 + jardinier (verrouillees tant que tournesol non decouvert)
function st6(array $over = [], ?array $cat = null): GameState {
    global $real6, $T6;
    return mk($cat ?? $real6, $T6, $over);
}
function req_discovered(string $p): array { return ['type' => 'discovered', 'plant' => $p]; }
function req_level(string $u, int $min): array { return ['type' => 'upgrade_level', 'upgrade' => $u, 'min' => $min]; }
/** catalogue factice v6 : a_price demande a_speed >= 2 ; b_price demande b decouvert + b_speed >= 2. */
function cat6(): array {
    $c = catalog5();
    $c['upgrades']['a_price']['requires'] = [req_level('a_speed', 2)];
    $c['upgrades']['b_price']['requires'] = [req_discovered('b'), req_level('b_speed', 2)];
    return $c;
}
function visibleIds(GameState $s, array $cat): array {
    return array_values(array_filter(array_keys($cat['upgrades']), fn($id) => Rules::isUpgradeVisible($cat, $s, (string)$id)));
}

// ---------- Catalogue reel : valeurs de requires ----------
test('v6 VRAI catalogue : valide, requires exactement comme specifie, noms anglais', function () use ($real6) {
    Rules::validateCatalog($real6);
    $exp = [
        'clover_speed' => [], 'clover_price' => [req_level('clover_speed', 2)],
        'lucky_speed' => [req_discovered('lucky_clover')],
        'lucky_price' => [req_discovered('lucky_clover'), req_level('lucky_speed', 2)],
        'lucky_seed' => [req_discovered('lucky_clover')], 'lucky_mutation' => [req_discovered('lucky_clover')],
    ];
    ok(count($real6['upgrades']) >= 22);
    foreach ($exp as $id => $rq) { eq($rq, $real6['upgrades'][$id]['requires'] ?? [], "requires $id"); }
    $names = ['clover_speed' => 'Clover Fertilizer', 'clover_price' => 'Clover Price', 'lucky_price' => 'Four-Leaf Clover Price', 'lucky_speed' => 'Four-Leaf Clover Fertilizer', 'lucky_mutation' => 'Mutation Chance', 'lucky_seed' => 'Seed Chance'];
    foreach ($names as $id => $n) { eq($n, $real6['upgrades'][$id]['name']['en'], "nom $id"); }
    eq('Clover', $real6['plants']['clover']['name']['en']); eq('Four-Leaf Clover', $real6['plants']['lucky_clover']['name']['en']);
    eq('Reduces Clover growth time', $real6['upgrades']['clover_speed']['description']['en']);
    eq('Increases the chance of Clover mutating into Four-Leaf Clover', $real6['upgrades']['lucky_mutation']['description']['en']);
});

// ---------- validateCatalog : requires ----------
test('v6 validateCatalog : requires invalide => rejet (references, cles, bornes, cycles, garde-fou)', function () {
    $c0 = cat6(); Rules::validateCatalog($c0); ok(true, 'catalogue factice v6 valide');
    $with = function (array $rq, string $up = 'a_price') { $c = cat6(); $c['upgrades'][$up]['requires'] = $rq; return $c; };
    ok(!tryCat($with([])), 'requires [] accepte'); ok(!tryCat($with([req_level('a_speed', 1)])), 'min 1 accepte'); ok(!tryCat($with([req_level('a_speed', 5)])), 'min == max_level accepte');
    ok(tryCat($with([req_level('a_speed', 6)])), 'min > max_level (condition impossible)');
    foreach ([0, -1, 1.5, '2', null, true] as $m) { ok(tryCat($with([['type' => 'upgrade_level', 'upgrade' => 'a_speed', 'min' => $m]])), 'min=' . var_export($m, true)); }
    ok(tryCat($with([req_level('zzz', 1)])), 'amelioration inconnue');
    ok(tryCat($with([req_level('a_price', 1)])), 'auto-reference');
    ok(tryCat($with([req_discovered('zzz')])), 'plante inconnue');
    ok(tryCat($with([['type' => 'weird', 'plant' => 'a']])), 'type inconnu');
    ok(tryCat($with([['plant' => 'a']])), 'type manquant');
    ok(tryCat($with([['type' => 'discovered']])), 'cle plant manquante');
    ok(tryCat($with([['type' => 'discovered', 'plant' => 'a', 'min' => 1]])), 'cle en trop (discovered)');
    ok(tryCat($with([['type' => 'upgrade_level', 'upgrade' => 'a_speed']])), 'min manquant');
    ok(tryCat($with([['type' => 'upgrade_level', 'upgrade' => 'a_speed', 'min' => 1, 'plant' => 'a']])), 'cle en trop (upgrade_level)');
    ok(tryCat($with([['type' => 'discovered', 'plant' => ['a']]])), 'plant tableau');
    ok(tryCat($with(['discovered'])), 'condition non tableau');
    ok(tryCat($with(['x' => req_level('a_speed', 1)])), 'requires non liste (cle associative)');
    ok(tryCat($with([2 => req_level('a_speed', 1)])), 'requires liste a trous');
    $c = cat6(); $c['upgrades']['a_price']['requires'] = 'x'; ok(tryCat($c), 'requires chaine');
    ok(!tryCat($with(array_fill(0, 8, req_discovered('a')))), '8 conditions acceptees');
    ok(tryCat($with(array_fill(0, 9, req_discovered('a')))), '9 conditions rejetees');
    ok(!tryCat($with([req_discovered('a')])), 'discovered sur plante start_discovered toleree');
    // cycles
    $c = cat6(); $c['upgrades']['a_speed']['requires'] = [req_level('a_price', 1)]; ok(tryCat($c), 'cycle A->B->A');
    $c = cat6(); $c['upgrades']['a_speed']['requires'] = [req_level('b_price', 1)]; $c['upgrades']['b_price']['requires'] = [req_discovered('b'), req_level('a_price', 1)]; ok(tryCat($c), 'cycle de longueur 3 (a_speed->b_price->a_price->a_speed)');
    $c = cat6(); $c['upgrades']['a_speed']['requires'] = [req_level('a_price', 1)]; $c['upgrades']['a_price']['requires'] = [req_level('a_speed', 1)]; ok(tryCat($c), 'cycle direct a_speed<->a_price');
    $c = cat6(); $c['upgrades']['b_seed']['requires'] = [req_discovered('b'), req_level('b_speed', 1)]; ok(!tryCat($c), 'dependance sans cycle (diamant) acceptee');
    // garde-fou : plante cible non start_discovered => discovered obligatoire sur cette plante
    foreach (['b_price', 'b_speed', 'b_mut', 'b_seed'] as $id) {
        $c = cat6(); unset($c['upgrades'][$id]['requires']); ok(tryCat($c), "$id sans requires rejete (plante cible non decouverte)");
        $c = cat6(); $c['upgrades'][$id]['requires'] = []; ok(tryCat($c), "$id requires [] rejete");
        $c = cat6(); $c['upgrades'][$id]['requires'] = [req_level('a_speed', 1)]; ok(tryCat($c), "$id sans discovered(b) rejete");
        $c = cat6(); $c['upgrades'][$id]['requires'] = [req_discovered('a')]; ok(tryCat($c), "$id discovered de la mauvaise plante rejete");
    }
    $c = cat6(); unset($c['upgrades']['a_speed']['requires'], $c['upgrades']['a_price']['requires']); ok(!tryCat($c), 'plante start_discovered : aucune condition requise');
    // N1 : discovered sur une plante jamais decouvrable
    $c = cat6(); $c['upgrades']['a_price']['requires'] = [req_discovered('c')]; ok(tryCat($c), 'discovered sur plante non decouvrable (c : ni depart ni resultat)');
    $c = cat6(); $c['mutations']['a_to_c'] = ['result' => 'c', 'chance_bp' => 100, 'pattern' => ['kind' => 'sandwich', 'plant' => 'a', 'mature' => true], 'blueprint' => ['money' => 25, 'plants' => ['b' => 5]]];
    $c['upgrades']['a_price']['requires'] = [req_discovered('c')]; ok(!tryCat($c), 'discovered sur resultat de recette accepte');
});

// ---------- Rules : evaluation aux frontieres ----------
test('v6 Rules::requirementMet : frontieres discovered / upgrade_level', function () {
    $c = cat6();
    $s = fn(array $o) => mk($c, 1000000.0, $o);
    ok(!Rules::requirementMet(req_discovered('b'), $s([]))); ok(Rules::requirementMet(req_discovered('b'), $s(['discovered' => disc()])));
    ok(Rules::requirementMet(req_discovered('a'), $s([])), 'plante de depart');
    foreach ([0 => false, 1 => false, 2 => true, 3 => true, 5 => true] as $lvl => $exp) {
        eq($exp, Rules::requirementMet(req_level('a_speed', 2), $s(['upgrades' => ['a_speed' => $lvl]])), "a_speed=$lvl >= 2");
    }
    eq(true, Rules::requirementMet(req_level('a_speed', 1), $s(['upgrades' => ['a_speed' => 1]])), 'min 1, niveau 1');
    eq(false, Rules::requirementMet(req_level('a_speed', 1), $s([])), 'min 1, niveau 0');
    eq(false, Rules::requirementMet(['type' => 'nope'], $s([])), 'type inconnu => faux');
});
test('v6 VRAI catalogue : table complete de deblocage (6 ameliorations x etats), a chaque frontiere', function () use ($real6) {
    $ids = ['clover_speed', 'clover_price', 'lucky_speed', 'lucky_price', 'lucky_seed', 'lucky_mutation', 'seed_shop', 'wilt_time'];
    $cases = [
        'etat neuf' => [[], ['clover_speed']],
        'clover_speed 1' => [['upgrades' => ['clover_speed' => 1]], ['clover_speed']],
        'clover_speed 2' => [['upgrades' => ['clover_speed' => 2]], ['clover_speed', 'clover_price']],
        'clover_speed 5' => [['upgrades' => ['clover_speed' => 5]], ['clover_speed', 'clover_price']],
        'lucky decouvert' => [['discovered' => BOTH6], ['clover_speed', 'lucky_speed', 'lucky_seed', 'lucky_mutation', 'seed_shop', 'wilt_time']],
        'lucky decouvert, lucky_speed 1' => [['discovered' => BOTH6, 'upgrades' => ['lucky_speed' => 1]], ['clover_speed', 'lucky_speed', 'lucky_seed', 'lucky_mutation', 'seed_shop', 'wilt_time']],
        'lucky decouvert, lucky_speed 2' => [['discovered' => BOTH6, 'upgrades' => ['lucky_speed' => 2]], ['clover_speed', 'lucky_speed', 'lucky_price', 'lucky_seed', 'lucky_mutation', 'seed_shop', 'wilt_time']],
        'lucky_speed 2 mais NON decouvert (etat edite)' => [['upgrades' => ['lucky_speed' => 2]], ['clover_speed', 'lucky_speed']],
        'tout debloque' => [['discovered' => BOTH6, 'upgrades' => ['clover_speed' => 2, 'lucky_speed' => 2]], $ids],
    ];
    foreach ($cases as $label => [$over, $visible]) {
        $s = st6($over);
        $exp = array_values(array_intersect($ids, $visible));
        $got = visibleIds($s, $real6);
        sort($exp); sort($got);
        eq($exp, $got, "visibles : $label");
    }
    // isUnlocked distingue "debloquee" de "visible parce que achetee"
    $s = st6(['upgrades' => ['clover_price' => 3]]);
    ok(!Rules::isUnlocked($real6, $s, 'clover_price'), 'clover_price non debloquee (clover_speed 0)'); ok(Rules::isUpgradeVisible($real6, $s, 'clover_price'), 'mais visible (niveau 3)');
    ok(!Rules::isUnlocked($real6, st6(), 'zzz'), 'id inconnu => non debloque'); ok(!Rules::isUpgradeVisible($real6, st6(), 'zzz'), 'id inconnu => non visible');
    // ET logique : lucky_price exige les DEUX
    ok(!Rules::isUnlocked($real6, st6(['upgrades' => ['lucky_speed' => 5]]), 'lucky_price'), 'lucky_speed 5 sans decouverte => verrouillee');
    ok(!Rules::isUnlocked($real6, st6(['discovered' => BOTH6]), 'lucky_price'), 'decouverte sans lucky_speed => verrouillee');
    ok(Rules::isUnlocked($real6, st6(['discovered' => BOTH6, 'upgrades' => ['lucky_speed' => 2]]), 'lucky_price'));
});
test('v6 effets : achetees = effectives meme sans prerequis (jamais de lecture de requires)', function () use ($real6, $T6) {
    $s = st6(['upgrades' => ['lucky_price' => 3, 'lucky_speed' => 3, 'lucky_seed' => 2, 'lucky_mutation' => 2, 'clover_price' => 4]]);
    eq(30, Rules::sellBonusPct($real6, $s, 'lucky_clover'), 'lucky_price 3 => +30 %'); eq(40, Rules::sellBonusPct($real6, $s, 'clover'));
    $lp = $real6['plants']['lucky_clover']; eq(max((int)$real6['upgrades']['lucky_speed']['min_grow_seconds'], (int)round($lp['grow_seconds'] * 0.7)), Rules::growSeconds($real6, $s, 'lucky_clover'), 'base * 0.7 (plancher min_grow_seconds)');
    eq(900, Rules::mutationChanceBp($real6, $s, 'clover_sandwich')); eq(min(100, $lp['seed_chance'] + 2 * (int)$real6['upgrades']['lucky_seed']['effect']['per_level']), Rules::seedChancePct($real6, $s, 'lucky_clover'), 'v8 : base + 2x10');
    eq((int)round($lp['sell_price'] * 1.3), Rules::sellValue($real6, $s, 'lucky_clover', 1), 'vente * 1.3');
});

// ---------- Engine : achat verrouille ----------
test('v6 Engine::buyUpgrade : verrouille => `locked`, aucun debit, etat = tick seul (toutes les ameliorations)', function () use ($real6, $T6) {
    $rich = ['money' => 1000000, 'plants' => ['clover' => 1000, 'lucky_clover' => 1000]];
    foreach (['clover_price', 'lucky_speed', 'lucky_price', 'lucky_seed', 'lucky_mutation'] as $id) {
        $s = st6($rich);
        $r = Engine::buyUpgrade($s, $real6, $T6, $id, boom());
        ok(!$r->ok, "$id refuse"); eq('locked', $r->error, "$id => locked");
        eq($s->toArray(), $r->state->toArray(), "$id : etat strictement inchange");
    }
    // locked passe AVANT max_level / fonds / plantes : un joueur sans rien ne peut pas deviner autre chose
    $r = Engine::buyUpgrade(st6(), $real6, $T6, 'lucky_speed', boom()); eq('locked', $r->error, 'sans fonds ni plantes => locked et pas insufficient_*');
    $r = Engine::buyUpgrade(st6(['money' => 5]), $real6, $T6, 'clover_price', boom()); eq('locked', $r->error);
    eq('unknown_upgrade', Engine::buyUpgrade(st6($rich), $real6, $T6, 'zzz', boom())->error, 'id inconnu');
    // non verrouillee : les erreurs habituelles restent atteignables
    eq('insufficient_funds', Engine::buyUpgrade(st6(), $real6, $T6, 'clover_speed', boom())->error, 'clover_speed : fonds');
    eq('insufficient_plants', Engine::buyUpgrade(st6(['money' => 100]), $real6, $T6, 'clover_speed', boom())->error, 'clover_speed : plantes');
});
test('v6 Engine : frontiere clover_speed 1 -> 2 deverrouille clover_price (meme requete)', function () use ($real6, $T6) {
    $rich = ['money' => 1000000, 'plants' => ['clover' => 1000]];
    $s = st6($rich);
    $r = Engine::buyUpgrade($s, $real6, $T6, 'clover_speed', boom()); ok($r->ok); eq(1, $r->state->upgrades['clover_speed']);
    $r2 = Engine::buyUpgrade($r->state, $real6, $T6, 'clover_price', boom()); eq('locked', $r2->error, 'clover_speed 1 : clover_price encore verrouillee');
    $r3 = Engine::buyUpgrade($r->state, $real6, $T6, 'clover_speed', boom()); ok($r3->ok); eq(2, $r3->state->upgrades['clover_speed']);
    $v = toA(\View\StateView::build($r3->state, $real6, $T6));
    ok(isset($v['upgrades']['clover_price']), 'le state de la reponse du MEME achat contient deja clover_price');
    $r4 = Engine::buyUpgrade($r3->state, $real6, $T6, 'clover_price', boom()); ok($r4->ok, 'clover_price achetable a clover_speed 2 : ' . (string)$r4->error);
    eq(1, $r4->state->upgrades['clover_price']);
    eq($r3->state->money - 25, $r4->state->money, 'cout niveau 1 : 25 $'); eq($r3->state->plants['clover'] - 10, $r4->state->plants['clover'], '10 trefles');
});
test('v6 Engine : lucky_* exigent la decouverte ; lucky_price exige en plus lucky_speed >= 2 (frontieres)', function () use ($real6, $T6) {
    $rich = ['money' => 1000000, 'plants' => ['clover' => 1000, 'lucky_clover' => 1000]];
    eq('locked', Engine::buyUpgrade(st6($rich + ['upgrades' => ['lucky_speed' => 0]]), $real6, $T6, 'lucky_speed', boom())->error, 'non decouvert');
    $s = st6($rich + ['discovered' => BOTH6]);
    foreach (['lucky_speed', 'lucky_seed', 'lucky_mutation'] as $id) { $r = Engine::buyUpgrade($s, $real6, $T6, $id, boom()); ok($r->ok, "$id achetable une fois decouverte : " . (string)$r->error); }
    eq('locked', Engine::buyUpgrade($s, $real6, $T6, 'lucky_price', boom())->error, 'lucky_price : lucky_speed 0');
    $s1 = Engine::buyUpgrade($s, $real6, $T6, 'lucky_speed', boom())->state;
    eq('locked', Engine::buyUpgrade($s1, $real6, $T6, 'lucky_price', boom())->error, 'lucky_price : lucky_speed 1');
    $s2 = Engine::buyUpgrade($s1, $real6, $T6, 'lucky_speed', boom())->state; eq(2, $s2->upgrades['lucky_speed']);
    $r = Engine::buyUpgrade($s2, $real6, $T6, 'lucky_price', boom()); ok($r->ok, 'lucky_price : lucky_speed 2 : ' . (string)$r->error);
    // lucky_speed 2 sans decouverte : toujours verrouillee
    eq('locked', Engine::buyUpgrade(st6($rich + ['upgrades' => ['lucky_speed' => 2]]), $real6, $T6, 'lucky_price', boom())->error, 'lucky_speed 2 sans decouverte');
});
test('v6 Engine : decouverte par mutation dans le tick deverrouille dans la MEME requete', function () use ($real6, $T6) {
    $s = st6(['money' => 1000, 'plants' => ['clover' => 100], 'cells' => grid([0 => mkc('clover', $T6 - 100, $T6 - 40, 600), 2 => mkc('clover', $T6 - 100, $T6 - 40, 600)])]);
    // avant le tick : lucky non decouvert => locked si on n'avait pas tick ; ici l'achat tick d'abord avec mutation forcee
    $r = Engine::buyUpgrade($s, $real6, $T6 + 60, 'lucky_speed', seqRng([1], $log));
    eq('insufficient_plants', $r->error, 'apres la mutation du tick : plus verrouillee (reste a payer en trefles a 4 feuilles), pas locked');
    ok(isset($r->state->discovered['lucky_clover']), 'la mutation du tick a decouvert lucky_clover');
    $v = toA(\View\StateView::build($r->state, $real6, $T6 + 60));
    ok(isset($v['upgrades']['lucky_speed']), 'lucky_speed apparait dans le state du meme tick');
});
test('v6 migration v5 : niveaux deja achetes sans prerequis restent visibles, effectifs et achetables', function () use ($real6, $T6) {
    $s = st6(['money' => 100000, 'plants' => ['clover' => 1000], 'upgrades' => ['clover_price' => 3]]);
    eq(3, $s->upgrades['clover_price'], 'niveau conserve par fromArray');
    ok(Rules::isUpgradeVisible($real6, $s, 'clover_price')); eq(30, Rules::sellBonusPct($real6, $s, 'clover'), 'effectif');
    $r = Engine::buyUpgrade($s, $real6, $T6, 'clover_price', boom()); ok($r->ok, 'niveau 4 achetable sans clover_speed : ' . (string)$r->error); eq(4, $r->state->upgrades['clover_price']);
    $r = Engine::buyUpgrade($r->state, $real6, $T6, 'clover_price', boom()); eq('max_level', $r->error, 'puis max_level (pas locked)');
    // ailleurs : toujours verrouille
    eq('locked', Engine::buyUpgrade($s, $real6, $T6, 'lucky_speed', boom())->error);
});

// ---------- StateView : sous-ensemble, pas de fuite ----------
test('v6 StateView : etat neuf => seulement clover_speed, locked_upgrades=5, aucune fuite dans le JSON', function () use ($real6, $T6) {
    $v = \View\StateView::build(GameState::new($real6, $T6), $real6, $T6);
    $up = (array)$v['upgrades'];
    eq(['clover_speed'], array_keys($up), 'seule clover_speed'); eq(6 + NEW6, $v['locked_upgrades']); ok(is_int($v['locked_upgrades']));
    eq(count($real6["upgrades"]), count($up) + $v["locked_upgrades"], 'upgrades + locked = catalogue');
    $json = (string)json_encode($v);
    foreach (['Four-Leaf Clover Price', 'Four-Leaf Clover Fertilizer', 'Mutation Chance', 'Seed Chance', 'Clover Price', 'lucky_price', 'lucky_speed', 'lucky_seed', 'lucky_mutation', 'clover_price', 'Increases the sell price', 'Increases the chance'] as $leak) {
        ok(!str_contains($json, $leak), "fuite : '$leak' present dans le state");
    }
    ok(!str_contains($json, 'Four-Leaf'), 'aucun nom du trefle a 4 feuilles avant decouverte');
    eq('???', $v['plants_catalog']->lucky_clover['name']);
    foreach ($up as $id => $e) { foreach (['locked', 'requires', 'unlocked', 'unlock'] as $k) { ok(!array_key_exists($k, $e), "$id ne doit pas exposer $k"); } }
    ok(!str_contains($json, '"requires"') && !str_contains($json, 'upgrade_level'), 'les conditions ne fuitent pas');
});
test('v6 StateView : etats intermediaires (frontieres) et ordre du catalogue', function () use ($real6, $T6) {
    $keys = fn(array $o) => array_keys((array)\View\StateView::build(st6($o), $real6, $T6)['upgrades']);
    $loc = fn(array $o) => \View\StateView::build(st6($o), $real6, $T6)['locked_upgrades'];
    eq(['clover_speed'], $keys(['upgrades' => ['clover_speed' => 1]])); eq(6 + NEW6, $loc(['upgrades' => ['clover_speed' => 1]]));
    eq(['clover_speed', 'clover_price'], $keys(['upgrades' => ['clover_speed' => 2]])); eq(5 + NEW6, $loc(['upgrades' => ['clover_speed' => 2]]));
    eq(['clover_speed', 'lucky_speed', 'lucky_mutation', 'lucky_seed', 'seed_shop', 'wilt_time'], $keys(['discovered' => BOTH6]), 'ordre = ordre du fichier'); eq(1 + NEW6, $loc(['discovered' => BOTH6]));
    eq(['clover_speed', 'lucky_speed', 'lucky_price', 'lucky_mutation', 'lucky_seed', 'seed_shop', 'wilt_time'], $keys(['discovered' => BOTH6, 'upgrades' => ['lucky_speed' => 2]]));
    eq([...array_slice(array_keys($real6["upgrades"]), 0, 6), 'seed_shop', 'wilt_time'], $keys(['discovered' => BOTH6, 'upgrades' => ['clover_speed' => 2, 'lucky_speed' => 2]])); eq(NEW6 - 1, $loc(['discovered' => BOTH6, 'upgrades' => ['clover_speed' => 2, 'lucky_speed' => 2]]));
    $e = (array)\View\StateView::build(st6(['discovered' => BOTH6, 'upgrades' => ['lucky_speed' => 2]]), $real6, $T6)['upgrades'];
    eq('Four-Leaf Clover', $e['lucky_speed']['target']['plant_name']); eq((int)round($real6['plants']['lucky_clover']['grow_seconds'] * 0.8), $e['lucky_speed']['current']); // base -> base*0.8 au niveau 2
    foreach (['name', 'description', 'level', 'max_level', 'effect_type', 'target', 'unit', 'current', 'next', 'next_cost'] as $k) { ok(array_key_exists($k, $e['lucky_price']), "format inchange : $k"); }
});
test('v6 StateView : aucune amelioration visible => objet JSON {} (jamais [])', function () use ($T6) {
    $c = cat6(); $c['upgrades'] = array_intersect_key($c['upgrades'], ['a_price' => 1, 'b_price' => 1]); $c['upgrades']['a_price']['requires'] = [req_discovered('b')]; $c['upgrades']['b_price']['requires'] = [req_discovered('b')]; // toutes verrouillees a l'etat neuf
    Rules::validateCatalog($c);
    $v = \View\StateView::build(GameState::new($c, $T6), $c, $T6);
    eq('{}', json_encode($v['upgrades']), 'objet vide'); eq(2, $v['locked_upgrades']);
    ok(str_contains((string)json_encode($v), '"upgrades":{}'), 'upgrades:{} dans le state');
});
test('v6 StateView : partie v5 migree (achetee, prerequis non remplis) => visible, niveau conserve', function () use ($real6, $T6) {
    $s = st6(['upgrades' => ['clover_price' => 3, 'lucky_price' => 2]]);
    $up = (array)\View\StateView::build($s, $real6, $T6)['upgrades'];
    eq(['clover_speed', 'clover_price', 'lucky_price'], array_keys($up)); eq(3, $up['clover_price']['level']); eq(2, $up['lucky_price']['level']);
    eq(4 + NEW6, \View\StateView::build($s, $real6, $T6)['locked_upgrades']);
    $j = (string)json_encode(\View\StateView::build($s, $real6, $T6));
    ok(!str_contains($j, 'Mutation Chance') && !str_contains($j, 'Seed Chance'), 'les niveau 0 verrouilles restent caches');
    ok(!str_contains((string)json_encode($up['lucky_price']), 'NAN'), 'JSON valide');
});

// ---------- GameState : version et migration ----------
test('v6 GameState : VERSION 6, aller-retour, migration v4 et v5 inchangee', function () use ($real6, $T6) {
    ok(GameState::VERSION >= 8); eq(\Game\GameState::VERSION, GameState::new($real6, $T6)->toArray()['v']);
    $s = st6(['money' => 777, 'plants' => ['clover' => 12, 'lucky_clover' => 4], 'seeds' => ['lucky_clover' => 3], 'discovered' => BOTH6, 'upgrades' => ['clover_speed' => 3, 'clover_price' => 3, 'lucky_speed' => 1, 'lucky_price' => 2]]);
    $a = $s->toArray(); $b = GameState::fromArray($a, $real6, $T6)->toArray(); eq($a, $b, 'aller-retour stable');
    eq(\Game\GameState::VERSION, $b['v']); eq(['clover_speed' => 3, 'clover_price' => 3, 'lucky_speed' => 1, 'lucky_price' => 2, 'lucky_mutation' => 0, 'lucky_seed' => 0], array_slice($b['upgrades'], 0, 6, true));
    eq(777, $b['money']); eq(3, $b['seeds']['lucky_clover']);
    // v4 : migre en v5 sans perte ; les nouvelles cles requires n'ajoutent rien d'etat
    $v4 = legacy5($a); $v4['v'] = 4; unset($v4['upgrades']['lucky_seed'], $v4['upgrades']['lucky_mutation']);
    $m = GameState::fromArray($v4, $real6, $T6); eq(\Game\GameState::VERSION, $m->toArray()['v']); eq(777, $m->money); eq(3, $m->upgrades['clover_speed']); eq(0, $m->upgrades['lucky_seed']);
    ok(isset($m->discovered['lucky_clover']), 'decouverte conservee');
    $raw = $a; $raw['upgrades']['lucky_price'] = 99; eq(6, GameState::fromArray($raw, $real6, $T6)->upgrades['lucky_price'], 'niveau clampe a max_level, pas remis a 0');
});

// ---------- Anglais : plus aucun francais visible ----------
function fr_hits(string $t): array {
    $hits = [];
    if (preg_match('/[àâäçéèêëîïôöùûüÿœæÀÂÄÇÉÈÊËÎÏÔÖÙÛÜŸŒÆ]/u', $t, $m)) { $hits[] = 'accent ' . $m[0]; }
    $plain = strtolower((string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t));
    $plain = preg_replace('/[^a-z0-9\' ]+/', ' ', $plain) ?? $plain;
    $words = 'vendre vendu ameliorer amelioration ameliorations graine graines recolter recolte enlever fanee fane jardin trefle piece plante plantes niveau quantite erreur boutique aucune requete inventaire assez cette vide mure decouverte argent rechargez jeton methode invalide vous encore joueur cases';
    if (preg_match('/\b(' . str_replace(' ', '|', $words) . ')\b/', $plain, $m)) { $hits[] = 'mot ' . $m[1]; }
    if (preg_match('/\b(pas assez|n\'est pas|est deja|chance de|pas encore|vous n)\b/', $plain, $m)) { $hits[] = 'expression ' . $m[1]; }
    return $hits;
}
/** @return list<string> toutes les chaines (valeurs) d'un tableau imbrique */
function all_strings(mixed $v): array {
    if (is_string($v)) { return [$v]; }
    if (is_array($v) || is_object($v)) { $o = []; foreach ((array)$v as $x) { $o = array_merge($o, all_strings($x)); } return $o; }
    return [];
}
/** Litteraux de chaines d'un fichier JS/PHP, commentaires retires. */
function string_literals(string $code): array {
    $code = preg_replace('#/\*.*?\*/#s', '', $code) ?? $code;
    $code = preg_replace('#(?<![:\'"\\\\])//[^\n]*#', '', $code) ?? $code;
    preg_match_all('/\'((?:[^\'\\\\\n]|\\\\.)*)\'|"((?:[^"\\\\\n]|\\\\.)*)"|`((?:[^`\\\\]|\\\\.)*)`/', $code, $m, PREG_SET_ORDER);
    return array_map(fn($x) => ($x[1] ?? '') . ($x[2] ?? '') . ($x[3] ?? ''), $m);
}
test('v6 anti-francais : detecteur (verifie qu il detecte bien le francais courant)', function () {
    foreach (['Vendre', 'Améliorations', 'Trèfle à 4 feuilles', 'Aucune plante à vendre.', 'La plante est fanée.', 'Pas assez d\'argent.', 'Chance de graine', 'pièce', 'Jardin de mutation'] as $fr) { ok(fr_hits($fr) !== [], "detecte : $fr"); }
    foreach (['Sell', 'Upgrades', 'Four-Leaf Clover', 'No plants to sell.', 'Withers in 00:01:00', 'Invalid security token. Reload the page.', 'Mutation Garden', 'Seed chance: 80%', 'Not enough money.'] as $en) { ok(fr_hits($en) === [], "pas de faux positif : $en => " . implode(',', fr_hits($en))); }
});
test('v6 anglais : catalogue reel (plantes, recettes, ameliorations) sans francais', function () use ($real6) {
    $enOnly = function ($v) use (&$enOnly) { if (is_array($v) && isset($v['en']) && array_keys($v) === ['en', 'fr']) { return $v['en']; } return is_array($v) ? array_map($enOnly, $v) : $v; };
    foreach (all_strings($enOnly($real6)) as $str) { eq([], fr_hits($str), "catalogue : " . $str); }
});
test('v6 anglais : StateView::MESSAGES exact (21 messages) et sans francais', function () {
    $exp = [
        'unknown_plant' => 'Unknown plant.', 'not_discovered' => 'Plant not discovered yet.', 'cell_out_of_range' => 'Invalid cell.', 'cell_occupied' => 'This cell is already occupied.',
        'cell_empty' => 'This cell is empty.', 'wilted' => 'The plant has withered.', 'not_mature' => 'The plant is not ripe yet.', 'no_seed' => "You don't have this seed.",
        'invalid_quantity' => 'Invalid quantity.', 'insufficient_funds' => 'Not enough money.', 'insufficient_plants' => 'Not enough plants.', 'inventory_full' => 'Inventory full.',
        'unknown_upgrade' => 'Unknown upgrade.', 'locked' => 'This upgrade is locked.', 'max_level' => 'Maximum level reached.', 'bad_request' => 'Invalid request.',
        'csrf' => 'Invalid security token. Reload the page.', 'method_not_allowed' => 'Method not allowed.', 'payload_too_large' => 'Request too large.',
        'unsupported_media_type' => 'Unsupported content type.', 'server_error' => 'Internal server error.',
    ];
    eq(21, count($exp));
    foreach ($exp as $code => $msg) { eq($msg, \View\StateView::message($code), "message $code"); eq([], fr_hits(\View\StateView::message($code)), "francais dans $code"); }
    eq('Internal server error.', \View\StateView::message('code_inconnu'), 'code inconnu => server_error anglais');
});
test('v6 anglais : coquille HTML (lang=en, titre, onglets, noscript, page d erreur) sans francais', function () {
    $root = dirname(__DIR__);
    require_once $root . '/src/View/shell.php';
    $html = \View\shell(str_repeat('a', 64));
    ok(str_contains($html, '<html lang="en"') && !str_contains($html, 'lang="fr"'), 'lang=en');
    ok(str_contains($html, '<title>Mutation Garden</title>'), 'titre');
    ok(preg_match('#data-tab="shop".*?>Upgrades</span></button>#', $html) === 1 && preg_match('#data-tab="blueprints".*?>Blueprints</span></button>#', $html) === 1 && preg_match('#data-tab="options".*?>Options</span></button>#', $html) === 1, 'onglets du carnet Upgrades / Blueprints / Options');
    $visible = html_entity_decode(strip_tags((string)preg_replace('#<(script|style)[^>]*>.*?</\1>#s', '', $html)));
    preg_match_all('/(?:aria-label|title|alt|placeholder)="([^"]*)"/', $html, $m);
    foreach (array_merge([$visible], $m[1]) as $t) { eq([], fr_hits($t), 'shell : ' . trim(substr($t, 0, 80))); }
    ok(str_contains($html, 'aria-label="Sections"'), 'aria-label des onglets');
    $err = \View\errorPage('Error', 'Something went wrong.');
    ok(str_contains($err, '<html lang="en">'), 'page d erreur lang=en');
    foreach (['public/index.php', 'public/api.php', 'src/Http/Boot.php', 'src/Http/ApiRequest.php', 'src/Http/Request.php', 'src/Http/Csrf.php', 'src/View/shell.php'] as $f) {
        foreach (string_literals((string)file_get_contents($root . '/' . $f)) as $lit) { eq([], fr_hits($lit), "$f : $lit"); }
    }
});
test('v6 anglais : modules JS (litteraux hors commentaires) sans francais ; i18n.js centralise', function () {
    $root = dirname(__DIR__);
    $files = array_merge(glob($root . '/public/js/*.js'), glob($root . '/public/js/*/*.js'));
    ok(count($files) >= 10, 'modules presents'); ok(is_file($root . '/public/js/ui/i18n.js'), 'i18n.js existe');
    foreach ($files as $f) {
        if (str_ends_with($f, 'fr.js') || str_ends_with($f, 'en.js')) { continue; }
        foreach (string_literals((string)file_get_contents($f)) as $lit) { eq([], fr_hits($lit), basename($f) . ' : ' . $lit); }
        // aucun accent hors commentaires
        $code = preg_replace('#/\*.*?\*/#s', '', (string)file_get_contents($f)) ?? '';
        $code = preg_replace('#(?<![:\'"\\\\])//[^\n]*#', '', $code) ?? '';
        ok(!preg_match('/[àâäçéèêëîïôöùûüÿœÀÂÉÈÊÎÔÛÇ]/u', $code), basename($f) . ' : caractere accentue hors commentaire');
    }
    foreach (glob($root . '/public/css/*.css') as $f) {
        ok(!preg_match('/content\s*:\s*["\'][^"\']*[àâçéèêëîôùû][^"\']*["\']/ui', (string)file_get_contents($f)), basename($f) . ' : content: francais');
    }
});
