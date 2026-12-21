<?php
declare(strict_types=1);
// Tests v9 (inclus par run.php) : motifs offsets, multi-jardins, grille, blueprints, migration/import, fuites, catalogue.
// Helpers : test, ok, eq, mk, mkc, gridN, seqRng, boom, HIT/MISS, legacy5, dec7, codeArr, base7 (v7.php).

use Game\{Rules, GameState, Engine, SaveCodec};

$real9 = \Http\Boot::catalog();
// Les tests du moteur generique gardent les motifs v9 d origine (melanges, rotations 4, 5x5) ; le vrai catalogue est verifie a part.
$real9['mutations'] = require __DIR__ . '/fixtures/mutations_v9_legacy.php';
unset($real9['upgrades']['grid_size']['level_requires']); // palier lie au plan du lotus, absent de ces motifs ; verifie avec $cat9Live (test v12)
$cat9Live = \Http\Boot::catalog();
$T9 = 1000000.0;
const MATURE_OFF = [-1000.0, -500.0, 600];
function m9(string $p, float $T, bool $mature = true, string $origin = 'seed'): array {
    return $mature ? mkc($p, $T - 1000, $T - 500, 600, $origin) : mkc($p, $T - 100, $T + 500, 600, $origin);
}
function st9(array $over = []): GameState { global $real9, $T9; return mk($real9, $T9, $over); }
function cand9(array $cells, int $size, string $recipe): array {
    global $real9, $T9;
    return array_values(array_map(fn($c) => $c['cell'], array_filter(Rules::mutationCandidates($real9, $cells, $size, $T9), fn($c) => $c['recipe'] === $recipe)));
}
const SUN = ['clover' => true, 'lucky_clover' => true, 'sunflower' => true];

test('v9 motifs : min_grid derive (3, 3, 4, 5) et rotations declarees', function () use ($real9) {
    $exp = ['clover_sandwich' => 3, 'sunflower_cross' => 3, 'moon_lily_line' => 4, 'golden_orchid_corners' => 5];
    foreach ($exp as $id => $g) { eq($g, Rules::patternMinGrid($real9['mutations'][$id]['pattern']), "min_grid $id"); }
    eq(2, count(Rules::patternVariants($real9['mutations']['sunflower_cross']['pattern'])));
    eq(4, count(Rules::patternVariants($real9['mutations']['moon_lily_line']['pattern'])));
});
test('v9 sunflower_cross : croix 3x3, rotation 180, melange impossible, fanee/en pousse refuse', function () use ($real9, $T9) {
    $L = m9('lucky_clover', $T9); $C = m9('clover', $T9);
    $g = gridN(3, [1 => $L, 7 => $L, 3 => $C, 5 => $C]);
    eq([4], cand9($g, 3, 'sunflower_cross'), 'motif nominal');
    $g2 = gridN(3, [1 => $C, 7 => $C, 3 => $L, 5 => $L]);
    eq([], cand9($g2, 3, 'sunflower_cross'), 'axes inverses : rotations 2 seulement, pas 90');
    $g3 = gridN(3, [1 => $L, 7 => m9('lucky_clover', $T9, false), 3 => $C, 5 => $C]);
    eq([], cand9($g3, 3, 'sunflower_cross'), 'un lucky en pousse => aucun candidat');
    $g4 = gridN(3, [1 => $L, 7 => mkc('lucky_clover', $T9 - 2000, $T9 - 1500, 600), 3 => $C, 5 => $C]);
    eq([], cand9($g4, 3, 'sunflower_cross'), 'fanee => aucun candidat');
    $g5 = $g; $g5[4] = $C; eq([], cand9($g5, 3, 'sunflower_cross'), 'cible occupee');
});
test('v9 moon_lily_line : rotations 4, case du milieu en melange, bords et grille 3x3', function () use ($real9, $T9) {
    $S = m9('sunflower', $T9); $C = m9('clover', $T9); $L = m9('lucky_clover', $T9);
    eq([0], cand9(gridN(4, [1 => $S, 2 => $C, 3 => $S]), 4, 'moon_lily_line'), 'horizontale (0,1)(0,2)(0,3)');
    eq([0], cand9(gridN(4, [4 => $S, 8 => $L, 12 => $S]), 4, 'moon_lily_line'), 'verticale, melange lucky accepte');
    eq([3], cand9(gridN(4, [2 => $S, 1 => $C, 0 => $S]), 4, 'moon_lily_line'), 'retournee (cible a droite)');
    eq([12], cand9(gridN(4, [8 => $S, 4 => $C, 0 => $S]), 4, 'moon_lily_line'), 'vers le haut');
    eq([], cand9(gridN(4, [1 => $S, 2 => $S, 3 => $S]), 4, 'moon_lily_line'), 'milieu non autorise (sunflower)');
    eq([], cand9(gridN(4, [1 => $S, 2 => $C]), 4, 'moon_lily_line'), 'case manquante');
    eq([], cand9(gridN(3, [1 => $S, 2 => $C]), 3, 'moon_lily_line'), '3x3 : aucun motif large, aucune erreur');
    // un motif qui deborde du bord ne correspond jamais (pas de repli torique)
    eq([7], cand9(gridN(4, [4 => $S, 5 => $C, 6 => $S]), 4, 'moon_lily_line'), 'ligne 1 : seule la cible (1,3) (rotation 180), la case 3 ne s enroule jamais');
});
test('v9 golden_orchid_corners : 5x5 seulement, 6 cases, coins et milieu', function () use ($real9, $T9) {
    $M = m9('moon_lily', $T9); $S = m9('sunflower', $T9); $C = m9('clover', $T9);
    $map = [4 => $M, 20 => $M, 24 => $M, 12 => $S, 2 => $C, 10 => $C];
    eq([0], cand9(gridN(5, $map), 5, 'golden_orchid_corners'), 'cible dans le coin haut-gauche');
    $bad = $map; $bad[24] = m9('moon_lily', $T9, false);
    eq([], cand9(gridN(5, $bad), 5, 'golden_orchid_corners'), 'un lys en pousse');
    eq([], cand9(gridN(4, [3 => $M, 12 => $M, 15 => $M, 5 => $S]), 4, 'golden_orchid_corners'), '4x4 : jamais');
});
test('v9 tick : un tirage par (case vide, recette correspondante), 1 jardin = suite v8, decouverte globale', function () use ($real9, $T9) {
    $L = m9('lucky_clover', $T9); $C = m9('clover', $T9);
    $s = st9(['discovered' => ['clover' => true, 'lucky_clover' => true], 'gardens' => [gridN(3, [1 => $L, 7 => $L, 3 => $C, 5 => $C])], 'mut_last' => $T9]);
    $n = Engine::tick($s, $real9, $T9 + 60, seqRng([MISS, HIT], $log));
    eq(2, $log['n'], 'deux recettes correspondent (sandwich puis croix) : un tirage chacune, ordre du catalogue'); eq([1, 10000], $log['ranges'][0]); eq('sunflower', $n->gardens[0][4]['plant']); eq('mutation', $n->gardens[0][4]['origin']);
    ok(isset($n->discovered['sunflower']), 'sunflower decouverte');
    $m = Engine::tick($s, $real9, $T9 + 60, seqRng([MISS, MISS], $log2)); eq(null, $m->gardens[0][4]); eq(2, $log2['n']);
    eq('lucky_clover', Engine::tick($s, $real9, $T9 + 60, seqRng([HIT], $l0))->gardens[0][4]['plant'], 'sandwich d abord : premiere recette gagne la case');
    // chance effective : 1200 bp de base pour sunflower_cross (X.15) => 1200 reussit, 1201 echoue
    $bp = $real9['mutations']['sunflower_cross']['chance_bp'];
    ok(Engine::tick($s, $real9, $T9 + 60, seqRng([MISS, $bp], $l))->gardens[0][4] !== null, 'frontiere chance_bp reussit');
    ok(Engine::tick($s, $real9, $T9 + 60, seqRng([MISS, $bp + 1], $l))->gardens[0][4] === null, 'chance_bp + 1 echoue');
});
test('v9 deux jardins : mutations independantes, ordre des tirages jardin 0 puis 1', function () use ($real9, $T9) {
    $L = m9('lucky_clover', $T9); $C = m9('clover', $T9);
    $pat = [1 => $L, 7 => $L, 3 => $C, 5 => $C];
    $s = st9(['discovered' => ['clover' => true, 'lucky_clover' => true], 'upgrades' => ['second_garden' => 1], 'gardens' => [gridN(3, []), gridN(3, $pat)], 'mut_last' => $T9]);
    eq(2, count($s->gardens));
    $n = Engine::tick($s, $real9, $T9 + 60, seqRng([MISS, HIT], $log));
    eq(2, $log['n'], 'un seul jardin concerne => deux tirages (sandwich, croix)'); eq(null, $n->gardens[0][4], 'jardin 0 intact'); eq('sunflower', $n->gardens[1][4]['plant']);
    $s2 = st9(['discovered' => ['clover' => true, 'lucky_clover' => true], 'upgrades' => ['second_garden' => 1], 'gardens' => [gridN(3, $pat), gridN(3, $pat)], 'mut_last' => $T9]);
    $n2 = Engine::tick($s2, $real9, $T9 + 60, seqRng([MISS, HIT, MISS, MISS], $log3));
    eq(4, $log3['n']); eq('sunflower', $n2->gardens[0][4]['plant']); eq(null, $n2->gardens[1][4], 'second tirage rate : jardin 1 inchange');
});
test('v9 jardins : garden_out_of_range avant cell_out_of_range, jardin 1 sans amelioration, plant/harvest/remove adressent le bon jardin', function () use ($real9, $T9) {
    $s = st9(['discovered' => SUN, 'seeds' => ['lucky_clover' => 2], 'mut_last' => $T9]);
    foreach (['plant' => fn($g, $c) => Engine::plant($s, $real9, $T9, 'clover', $c, boom(), $g), 'harvest' => fn($g, $c) => Engine::harvest($s, $real9, $T9, $c, boom(), $g), 'remove' => fn($g, $c) => Engine::remove($s, $real9, $T9, $c, boom(), $g)] as $name => $f) {
        eq('garden_out_of_range', $f(1, 0)->error, "$name jardin 1 absent"); eq('garden_out_of_range', $f(-1, 0)->error, "$name jardin -1");
        eq('garden_out_of_range', $f(1, 999)->error, "$name : jardin avant case");
        eq('cell_out_of_range', $f(0, 999)->error, "$name : case hors grille jardin 0");
    }
    $s2 = st9(['discovered' => SUN, 'upgrades' => ['second_garden' => 1], 'mut_last' => $T9]);
    $r = Engine::plant($s2, $real9, $T9, 'clover', 3, boom(), 1); ok($r->ok); eq(null, $r->state->gardens[0][3]); eq('clover', $r->state->gardens[1][3]['plant']);
    $h = Engine::harvest(st9(['discovered' => SUN, 'upgrades' => ['second_garden' => 1], 'gardens' => [gridN(3, []), gridN(3, [3 => m9('clover', $T9)])], 'mut_last' => $T9]), $real9, $T9, 3, boom(), 0);
    eq('cell_empty', $h->error, 'meme index, jardin 0 vide');
});
test('v9 agrandissement de grille : re-mappage (ligne,colonne), rien perdu, 2 jardins, nouvelles cases vides', function () use ($real9, $T9) {
    $L = m9('lucky_clover', $T9);
    $s = st9(['discovered' => SUN + ['moon_lily' => true, 'golden_orchid' => true, 'celestial_lotus' => true], 'money' => 100000, 'plants' => ['sunflower' => 100, 'clover' => 500, 'moon_lily' => 50], 'upgrades' => ['second_garden' => 1],
        'gardens' => [gridN(3, [0 => $L, 4 => m9('clover', $T9), 8 => $L]), gridN(3, [5 => $L])], 'mut_last' => $T9]);
    $r = Engine::buyUpgrade($s, $real9, $T9, 'grid_size', boom()); ok($r->ok, (string)$r->error);
    $n = $r->state; eq(4, $n->gridSize); eq(16, count($n->gardens[0])); eq($s->gardens[1], $n->gardens[1], 'le second jardin garde sa taille et ses plantes');
    eq('lucky_clover', $n->gardens[0][0]['plant']); eq('clover', $n->gardens[0][5]['plant'], '(1,1) -> 5'); eq('lucky_clover', $n->gardens[0][10]['plant'], '(2,2) -> 10');
    eq($L, $n->gardens[0][0], 'timings conserves');
    eq(3, count(array_filter($n->gardens[0], fn($c) => $c !== null))); eq(1, count(array_filter($n->gardens[1], fn($c) => $c !== null)));
    $r2 = Engine::buyUpgrade($n, $real9, $T9, 'grid_size', boom()); ok($r2->ok); eq(5, $r2->state->gridSize); eq('clover', $r2->state->gardens[0][6]['plant'], '(1,1) -> 6 en 5x5');
    eq('max_level', Engine::buyUpgrade($r2->state, $real9, $T9, 'grid_size', boom())->error);
    // second_garden : jardin vide en 3x3, quelle que soit la taille du premier
    $g = Engine::buyUpgrade(st9(['discovered' => SUN + ['moon_lily' => true, 'golden_orchid' => true, 'celestial_lotus' => true], 'money' => 100000, 'plants' => ['sunflower' => 100, 'clover' => 500, 'moon_lily' => 50], 'upgrades' => ['grid_size' => 1], 'mut_last' => $T9]), $real9, $T9, 'second_garden', boom());
    ok($g->ok); eq(2, count($g->state->gardens)); eq(9, count($g->state->gardens[1])); ok(array_filter($g->state->gardens[1]) === []);
    eq('max_level', Engine::buyUpgrade($g->state, $real9, $T9, 'second_garden', boom())->error);
});
test('v12 paliers : 4x4 au tournesol, second jardin au lys lunaire, 5x5 avec le plan du lotus', function () use ($cat9Live, $T9) {
    $real9 = $cat9Live;
    $buy = fn(array $disc, array $ups, string $u) => Engine::buyUpgrade(st9(['discovered' => $disc, 'money' => 1000000, 'plants' => ['sunflower' => 100, 'clover' => 500, 'moon_lily' => 50], 'upgrades' => $ups, 'mut_last' => $T9]), $real9, $T9, $u, boom());
    $lys = SUN + ['moon_lily' => true]; $orc = $lys + ['golden_orchid' => true];
    ok($buy(SUN, [], 'grid_size')->ok, '4x4 des le tournesol'); eq('locked', $buy(SUN, [], 'second_garden')->error);
    ok($buy($lys, [], 'second_garden')->ok, 'second jardin au lys'); eq('locked', $buy($lys, ['grid_size' => 1], 'grid_size')->error, '5x5 trop tot');
    eq('locked', $buy($orc, ['grid_size' => 1], 'grid_size')->error, 'orchidee sans plan : encore verrouille');
    // pas de blocage definitif : le plan du lotus s'achete en 4x4 (marche ouvert), puis le 5x5 s'ouvre, puis la recette tient
    $s = st9(['discovered' => $orc, 'money' => 1000000, 'plants' => ['moon_lily' => 50, 'golden_orchid' => 5], 'upgrades' => ['grid_size' => 1], 'mut_last' => $T9]);
    $r = Engine::openMarket($s, $real9, $T9, boom()); ok($r->ok, 'marche ouvert : ' . (string)$r->error);
    $r = Engine::buyBlueprint($r->state->with(['tokens' => 500]), $real9, $T9, Rules::opaqueRecipe($real9, 'celestial_alignment'), boom()); ok($r->ok, 'plan du lotus en 4x4 : ' . (string)$r->error);
    $r = Engine::buyUpgrade($r->state, $real9, $T9, 'grid_size', boom()); ok($r->ok, '5x5 debloque par le plan'); eq(5, $r->state->gridSize);
    ok(Rules::patternMinGrid($real9['mutations']['celestial_alignment']['pattern']) <= 5, 'la recette du lotus tient en 5x5');
    ok($buy($orc + ['celestial_lotus' => true], ['grid_size' => 1], 'grid_size')->ok, 'lotus deja decouvert : 5x5 accessible sans plan');
    $c = $real9; $c['upgrades']['grid_size']['level_requires'][2] = [['type' => 'blueprint', 'recipe' => 'inconnu']]; $ko = false; try { Rules::validateCatalog($c); } catch (\Throwable) { $ko = true; } ok($ko, 'recette inconnue refusee');
    $v = (string)json_encode(((array)\View\StateView::build(st9(['discovered' => SUN, 'upgrades' => ['grid_size' => 1]]), $real9, $T9, 'en'))['upgrades']);
    ok(str_contains($v, '"next_locked":true') && str_contains($v, '"next_lock_kind":"blueprint"') && !preg_match('/orchid|moon_lily|Moon Lily|lotus|celestial/i', $v), 'palier verrouille sans nommer la plante');
    $old = st9(['discovered' => SUN, 'upgrades' => ['grid_size' => 2, 'second_garden' => 1], 'mut_last' => $T9]); eq(5, $old->gridSize, 'partie existante : 5x5 conserve'); eq(2, count($old->gardens));
});
test('v9 ameliorations de structure : verrouillees tant que sunflower non decouvert (absentes du state)', function () use ($real9, $T9) {
    $s = st9(['money' => 1000000, 'plants' => ['sunflower' => 50]]);
    eq('locked', Engine::buyUpgrade($s, $real9, $T9, 'grid_size', boom())->error); eq('locked', Engine::buyUpgrade($s, $real9, $T9, 'second_garden', boom())->error);
    $v = json_encode(\View\StateView::build($s, $real9, $T9, 'en'));
    ok(!preg_match('/second_garden|Garden Size|Second Garden/', $v), 'aucune trace');
    $d = st9(['discovered' => SUN, 'money' => 0, 'plants' => ['sunflower' => 50]]);
    eq('insufficient_funds', Engine::buyUpgrade($d, $real9, $T9, 'grid_size', boom())->error);
    eq('insufficient_plants', Engine::buyUpgrade(st9(['discovered' => SUN, 'money' => 1000000]), $real9, $T9, 'grid_size', boom())->error);
});
test('v9 buyBlueprint : 5 erreurs dans l ORDRE, debit exact, jamais de fuite d information de cout', function () use ($real9, $T9) {
    $bp = fn(GameState $s, string $id) => Engine::buyBlueprint($s, $real9, $T9, $id, boom());
    foreach (['', 'bp0', 'bp99', 'bpx', 'clover_sandwich', 'BP1', 'bp-1', 'bp01'] as $id) { eq('unknown_recipe', $bp(st9(), $id)->error, "id '$id'"); }
    // bp3 = moon_lily_line (prev sunflower) non decouverte => locked, meme riche et deja possede
    eq('blueprint_locked', $bp(st9(['money' => 1e9, 'plants' => ['sunflower' => 99]]), 'bp3')->error, 'prev non decouverte');
    eq('blueprint_locked', $bp(st9(['money' => 0, 'blueprints' => ['moon_lily_line']]), 'bp3')->error, 'locked avant owned');
    $d = ['clover' => true, 'lucky_clover' => true];
    eq('blueprint_owned', $bp(st9(['discovered' => $d, 'money' => 0, 'blueprints' => ['clover_sandwich']]), 'bp1')->error, 'owned avant funds');
    eq('insufficient_funds', $bp(st9(['discovered' => $d, 'money' => 24, 'plants' => ['clover' => 0]]), 'bp1')->error, 'funds avant plants');
    eq('insufficient_plants', $bp(st9(['discovered' => $d, 'money' => 25, 'plants' => ['clover' => 14], 'blueprints' => []]), 'bp1')->error);
    $r = $bp(st9(['discovered' => $d, 'money' => 30, 'plants' => ['clover' => 20], 'blueprints' => []]), 'bp1');
    ok($r->ok); eq(5, $r->state->money); eq(5, $r->state->plants['clover']); ok(in_array('clover_sandwich', $r->state->blueprints, true));
    $e = $bp(st9(['discovered' => $d, 'money' => 1, 'blueprints' => []]), 'bp1'); eq(1, $e->state->money, 'echec : rien debite');
    eq('blueprint_owned', $bp($r->state, 'bp1')->error, 'deuxieme achat');
});
test('v9 StateView : blueprints sans fuite (recettes N-1 non decouverte absentes, pas de pattern/min_grid/chance sans plan)', function () use ($real9, $T9) {
    $none = json_decode((string)json_encode(\View\StateView::build(GameState::new($real9, $T9), $real9, $T9, 'en')), true);
    eq(['bp1'], array_column($none['blueprints'], 'recipe'), 'partie neuve : seul le plan lucky_clover (prev=clover)');
    $e = $none['blueprints'][0]; eq(false, $e['owned']); ok(!isset($e['pattern']) && !isset($e['min_grid']) && !isset($e['chance_bp']), 'pas de motif sans plan'); ok(isset($e['cost']));
    $j = json_encode($none['blueprints']);
    foreach (['sunflower', 'moon_lily', 'golden_orchid', 'Sunflower', 'Moon Lily', 'Golden Orchid', 'Tournesol', 'Lys', 'Orchid', 'sunflower_cross', 'moon_lily_line', 'golden_orchid_corners', '"dr"'] as $w) { ok(strpos($j, $w) === false, "partie neuve : plans sans trace de $w"); }
    $all = json_encode($none); foreach (['Sunflower', 'Moon Lily', 'Golden Orchid'] as $w) { ok(strpos($all, $w) === false, "partie neuve : nom $w absent de tout le state"); }
    $s = st9(['discovered' => ['clover' => true, 'lucky_clover' => true], 'blueprints' => []]);
    $v = json_decode((string)json_encode(\View\StateView::build($s, $real9, $T9, 'en')), true);
    eq(['bp1', 'bp2'], array_column($v['blueprints'], 'recipe'), 'lucky decouvert => plan sunflower visible');
    $bp2 = $v['blueprints'][1]; ok(!isset($bp2['result_name']) || $bp2['result_name'] === null, 'nom de la plante non decouverte masque'); ok(!isset($bp2['pattern']) && !isset($bp2['min_grid']) && !isset($bp2['chance_bp']));
    $vj = json_encode($v['blueprints']); ok(strpos($vj, 'moon_lily') === false && strpos($vj, 'golden_orchid') === false, 'plan N+1 absent');
    $o = json_decode((string)json_encode(\View\StateView::build(st9(['discovered' => $s->discovered, 'blueprints' => ['clover_sandwich']]), $real9, $T9, 'en')), true);
    $b1 = $o['blueprints'][0]; eq(true, $b1['owned']); ok(isset($b1['pattern']) && isset($b1['min_grid']) && isset($b1['chance_bp']), 'plan acquis : motif expose'); ok(!isset($b1['cost']), 'plus de cout une fois acquis');
    eq(700, $b1['chance_bp'], 'chance effective');
    // le motif ne figure dans aucun autre endroit du state (effets d ameliorations comprises)
    $up = json_encode($o['upgrades']); ok(!preg_match('/"dr"|"cells"|rotations/', $up), 'pas de motif dans upgrades');
});
test('v9 migration : v5 -> v6 (plan clover_sandwich offert, 1 jardin 3x3), grid_size derive des niveaux, reset', function () use ($real9, $T9) {
    $old = legacy5(GameState::new($real9, $T9)->toArray()); $old['money'] = 321; $old['cells'][4] = m9('clover', $T9);
    $s = GameState::fromArray($old, $real9, $T9);
    eq(\Game\GameState::VERSION, $s->toArray()['v']); eq(['clover_sandwich'], $s->blueprints); eq(1, count($s->gardens)); eq(3, $s->gridSize); eq('clover', $s->gardens[0][4]['plant']); eq(321, $s->money);
    $new = GameState::new($real9, $T9); eq([], $new->blueprints, 'partie neuve : aucun plan');
    // grid_size brut > niveau : taille derivee du niveau ; jamais de crash
    $a = $new->toArray(); $a['grid_size'] = 5; $r = GameState::fromArray($a, $real9, $T9); eq(3, $r->gridSize); eq(9, count($r->gardens[0]));
    $a['upgrades']['grid_size'] = 2; $a['gardens'] = [array_fill(0, 25, null)]; $a['grid_size'] = 5; $r = GameState::fromArray($a, $real9, $T9); eq(5, $r->gridSize); eq(25, count($r->gardens[0]));
    $a['upgrades']['grid_size'] = 9; $r = GameState::fromArray($a, $real9, $T9); eq(5, $r->gridSize, 'niveau > max clampe');
    $b = $new->toArray(); $b['blueprints'] = ['zzz', 'clover_sandwich', 'clover_sandwich', 5, null]; $r = GameState::fromArray($b, $real9, $T9); eq(['clover_sandwich'], $r->blueprints, 'inconnus et doublons ignores');
    $b = $new->toArray(); $b['gardens'] = 'x'; $r = GameState::fromArray($b, $real9, $T9); eq(1, count($r->gardens)); eq(9, count($r->gardens[0]));
    $b = $new->toArray(); $b['upgrades']['second_garden'] = 1; $b['gardens'] = [array_fill(0, 9, null)]; $r = GameState::fromArray($b, $real9, $T9); eq(2, count($r->gardens), 'second jardin derive du niveau');
    $b['gardens'] = array_fill(0, 500, array_fill(0, 9, null)); $r = GameState::fromArray($b, $real9, $T9); eq(2, count($r->gardens), 'jardins en trop ignores');
    $rst = Engine::reset($real9, $T9 + 5)->state; eq(3, $rst->gridSize); eq(1, count($rst->gardens)); eq([], $rst->blueprints); eq(0, $rst->upgrades['grid_size'] ?? 0);
});
test('v9 import JDM7 : corps v5 et v6, round-trip, import hostile borne', function () use ($real9, $T9) {
    $v5 = base7(['money' => 55, 'cells' => array_replace(array_fill(0, 9, null), [4 => m9('clover', $T9)])]);
    $s = dec7(codeArr($v5)); ok($s instanceof GameState, 'JDM7 v5 importable : ' . (is_string($s) ? $s : '')); eq(55, $s->money); eq(['clover_sandwich'], $s->blueprints);
    $st = st9(['money' => 9, 'blueprints' => ['clover_sandwich'], 'upgrades' => ['grid_size' => 1, 'second_garden' => 1]]);
    $code = SaveCodec::encode($st); $back = dec7($code); ok($back instanceof GameState, 'v6 round-trip'); eq($st->toArray(), $back->toArray());
    eq(4, $back->gridSize); eq(2, count($back->gardens));
    $huge = $st->toArray(); $huge['gardens'] = array_fill(0, 2000, array_fill(0, 16, null));
    $r = dec7(codeArr($huge)); ok($r instanceof GameState || is_string($r), 'import enorme : pas d exception'); if ($r instanceof GameState) { eq(2, count($r->gardens)); }
    $junk = $st->toArray(); $junk['gardens'] = [[1, 2, 3], 'x'];
    $r = dec7(codeArr($junk)); ok($r instanceof GameState || is_string($r), 'jardins mal formes : pas d exception'); if ($r instanceof GameState) { eq(16, count($r->gardens[0])); }
});
test('v10 motifs simplifies : couronne de 8 lucky, croix tournesol/lucky, X de lys ; tout tient en 3x3', function () use ($cat9Live, $T9) {
    $c = $cat9Live; $T = $T9;
    foreach (['sunflower_cross' => 3, 'moon_lily_line' => 3, 'golden_orchid_corners' => 3] as $rid => $g) { eq($g, Rules::patternMinGrid($c['mutations'][$rid]['pattern']), "min_grid $rid"); }
    $cand = fn(array $cells, string $rid) => array_values(array_map(fn($x) => $x['cell'], array_filter(Rules::mutationCandidates($c, $cells, 3, $T), fn($x) => $x['recipe'] === $rid)));
    $L = m9('lucky_clover', $T); $S = m9('sunflower', $T); $M = m9('moon_lily', $T);
    eq([4], $cand([$L, $L, $L, $L, null, $L, $L, $L, $L], 'sunflower_cross'), 'couronne complete');
    eq([], $cand([$L, $L, $L, $L, null, $L, $L, $L, null], 'sunflower_cross'), 'couronne incomplete');
    eq([], $cand([$L, $L, $L, $L, null, $L, $L, $L, m9('lucky_clover', $T, false)], 'sunflower_cross'), 'couronne : une plante en pousse');
    eq([4], $cand([null, $L, null, $S, null, $S, null, $L, null], 'moon_lily_line'), 'croix horizontale');
    eq([4], $cand([null, $S, null, $L, null, $L, null, $S, null], 'moon_lily_line'), 'croix tournee de 90');
    eq([], $cand([null, $S, null, $S, null, $L, null, $L, null], 'moon_lily_line'), 'croix melangee refusee');
    eq([4], $cand([$M, null, $M, null, null, null, $M, null, $M], 'golden_orchid_corners'), 'X de lys');
    eq([], $cand([$M, null, $M, null, null, null, $M, null, $S], 'golden_orchid_corners'), 'X incomplet');
});
test('v9 catalogue reel : invariants (prev, prix, graines, max_bp, min_grid, blueprint obligatoire)', function () use ($cat9Live, $T9) {
    $real9 = $cat9Live;
    Rules::validateCatalog($real9);
    $ids = array_keys($real9['plants']); eq(['clover', 'lucky_clover', 'sunflower', 'moon_lily', 'golden_orchid', 'celestial_lotus'], $ids);
    foreach ($real9['mutations'] as $rid => $m) {
        $prev = $ids[array_search($m['result'], $ids, true) - 1];
        if (isset($m['blueprint']['tokens'])) { ok($m['blueprint']['tokens'] >= 1 && $m['blueprint']['requires_market'] === true, "plan $rid : jetons"); }
        else { eq([$prev], array_keys($m['blueprint']['plants']), "plan $rid : plante N-1"); ok($m['blueprint']['money'] >= 1, "plan $rid : argent"); }
         ok(Rules::patternMinGrid($m['pattern']) <= 5, "min_grid $rid <= 5");
        $mut = $real9['upgrades'][$m['result'] . '_mutation'] ?? ($rid === 'clover_sandwich' ? $real9['upgrades']['lucky_mutation'] : null);
        if ($mut) { eq($m['chance_bp'] + $mut['max_level'] * $mut['effect']['per_level'], $mut['max_bp'], "max_bp = chance_bp + max_level x per_level ($rid)"); }
    }
    // bases choisies par l'utilisateur : plus la plante est avancee, plus sa graine est rare
    foreach (['lucky_clover' => 70, 'sunflower' => 60, 'moon_lily' => 60, 'golden_orchid' => 50, 'celestial_lotus' => 5] as $p => $pct) { eq($pct, $real9['plants'][$p]['seed_chance'], "$p : chance de graine de base"); }
    // aucun niveau payant sans effet : 100 % n'est jamais atteint avant le dernier niveau
    foreach ($real9['upgrades'] as $uid => $u) {
        if ($u['effect']['type'] !== 'seed_chance_pct') { continue; }
        ok($real9['plants'][$u['effect']['plant']]['seed_chance'] + $u['max_level'] * $u['effect']['per_level'] <= 100, "$uid : chaque niveau a un effet");
    }
    eq(2, $real9['upgrades']['grid_size']['max_level']); eq(1, $real9['upgrades']['second_garden']['max_level']);
    // catalogue invalide : plan manquant, motif hors limites, plante en avance, rotations invalides
    $c = $real9; unset($c['mutations']['sunflower_cross']['blueprint']);
    $thr = function (array $c): bool { try { Rules::validateCatalog($c); return false; } catch (\InvalidArgumentException $e) { return true; } };
    ok($thr($c), 'plan obligatoire');
    $c = $real9; $c['mutations']['sunflower_cross']['pattern']['rotations'] = 3; ok($thr($c), 'rotations 3 invalide');
    $c = $real9; $c['mutations']['sunflower_cross']['pattern']['cells'][0]['dr'] = 5; ok($thr($c), '|dr| > 4');
    $c = $real9; $c['mutations']['sunflower_cross']['pattern']['cells'][] = ['dr' => 0, 'dc' => 0, 'plant' => 'clover']; ok($thr($c), 'offset (0,0) interdit');
    $c = $real9; $c['mutations']['sunflower_cross']['pattern']['cells'][0]['plant'] = 'moon_lily'; ok($thr($c), 'plante d indice >= result');
    $c = $real9; $c['mutations']['sunflower_cross']['pattern']['cells'][1] = $c['mutations']['sunflower_cross']['pattern']['cells'][0]; ok($thr($c), 'offsets en double');
    $c = $real9; $c['mutations']['sunflower_cross']['blueprint']['plants'] = ['clover' => 1]; ok($thr($c), 'plan : doit etre la plante N-1');
    $c = $real9; $c['upgrades']['grid_size']['max_level'] = 3; ok($thr($c), 'grid_size max_level != 2');
});

// ---------- v10 : Jardinier ----------
function gd(array $over = []): GameState {
    global $cat9Live, $T9;
    $base = ['v' => 8, 'money' => 0, 'mut_last' => $T9 - 60, 'upgrades' => ['gardener' => 1],
        'discovered' => ['clover' => true, 'lucky_clover' => true, 'sunflower' => true]];
    return mk($cat9Live, $T9, array_replace($base, $over));
}
function ripe(string $p, float $T, string $origin = 'seed'): array { return mkc($p, $T - 400, $T - 100, 600, $origin); }
const WIN = 1; const LOSE = 100;

test('v10 jardinier : zones 1 / croix 5 / carre 9, bords ignores, aucune sans amelioration', function () use ($cat9Live) {
    $z = fn(array $o) => Rules::gardenerZone($cat9Live, gd($o));
    eq([4], $z([]), 'niveau 1, case par defaut (1,1)');
    eq([1, 3, 4, 5, 7], $z(['upgrades' => ['gardener' => 2], 'discovered' => ['moon_lily' => true, 'sunflower' => true, 'clover' => true]]), 'niveau 2 : croix');
    eq([0, 1, 2, 3, 4, 5, 6, 7, 8], $z(['upgrades' => ['gardener' => 3]]), 'niveau 3 : carre');
    eq([0, 1, 3, 4], $z(['upgrades' => ['gardener' => 3], 'gardener' => ['g' => 0, 'r' => 0, 'c' => 0]]), 'coin : hors grille ignore');
    eq([1, 2, 5], $z(['upgrades' => ['gardener' => 2], 'gardener' => ['g' => 0, 'r' => 0, 'c' => 2]]), 'croix au coin');
    eq([], $z(['upgrades' => ['gardener' => 0]]), 'pas de jardinier');
    eq(null, Rules::gardenerPos($cat9Live, gd(['upgrades' => ['gardener' => 0]])));
});

test('v10 jardinier : recolte + graine + replantation, sans graine, stock multiple, replantation off, recolte off', function () use ($cat9Live, $T9) {
    $T = $T9;
    $run = fn(GameState $s, callable $rng) => Engine::tick($s, $cat9Live, $T, $rng);
    // graine obtenue puis consommee : replante, stock de graines inchange
    $s = $run(gd(['gardens' => [grid([4 => ripe('sunflower', $T)])]]), seqRng([WIN], $log));
    eq(1, $s->plants['sunflower']); eq(0, $s->seeds['sunflower'], 'graine gagnee puis consommee'); eq('sunflower', $s->gardens[0][4]['plant'] ?? null, 'replantee');
    near($T, $s->gardens[0][4]['planted_at']); eq('seed', $s->gardens[0][4]['origin']); eq(1, $log['n'], 'un seul tirage de graine');
    // aucune graine : case vide, jamais de stock negatif, jamais d achat
    $s = $run(gd(['money' => 99999, 'gardens' => [grid([4 => ripe('sunflower', $T)])]]), seqRng([LOSE], $log));
    eq(1, $s->plants['sunflower']); eq(0, $s->seeds['sunflower']); eq(null, $s->gardens[0][4], 'reste vide'); eq(99999, $s->money, 'aucun achat');
    // plusieurs graines en stock, tirage perdu : une seule consommee
    $s = $run(gd(['seeds' => ['sunflower' => 5], 'gardens' => [grid([4 => ripe('sunflower', $T)])]]), seqRng([LOSE], $log));
    eq(4, $s->seeds['sunflower']); eq('sunflower', $s->gardens[0][4]['plant'] ?? null);
    // plante de mutation : graine garantie, aucun tirage
    $s = $run(gd(['gardens' => [grid([4 => ripe('sunflower', $T, 'mutation')])]]), boom());
    eq('sunflower', $s->gardens[0][4]['plant'] ?? null, 'mutation => graine sure => replantee'); eq(0, $s->seeds['sunflower']);
    // replantation desactivee : la graine gagnee reste en stock
    $s = $run(gd(['cell_cfg' => ['0:0' => 1], 'gardens' => [grid([4 => ripe('sunflower', $T)])]]), seqRng([WIN], $log));
    eq(null, $s->gardens[0][4]); eq(1, $s->seeds['sunflower']); eq(1, $s->plants['sunflower']);
    // recolte desactivee (OFF/ON et OFF/OFF) : rien, aucun tirage
    foreach ([2, 0] as $cfg) {
        $s0 = gd(['seeds' => ['sunflower' => 3], 'cell_cfg' => ['0:0' => $cfg], 'gardens' => [grid([4 => ripe('sunflower', $T)])]]);
        $s = $run($s0, boom());
        eq($s0->gardens[0][4], $s->gardens[0][4], "cfg $cfg : plante intacte"); eq(0, $s->plants['sunflower']); eq(3, $s->seeds['sunflower']);
    }
    // trefle : graines infinies, replante sans tirage
    $s = $run(gd(['gardens' => [grid([4 => ripe('clover', $T)])]]), boom());
    eq(1, $s->plants['clover']); eq('clover', $s->gardens[0][4]['plant'] ?? null);
});

test('v10 jardinier : en pousse / fanee / hors zone intactes ; deux jardins ; agrandissement', function () use ($cat9Live, $T9) {
    $T = $T9;
    $growing = mkc('sunflower', $T - 10, $T + 500, 600); $wilted = mkc('sunflower', $T - 2000, $T - 1500, 600);
    $s0 = gd(['upgrades' => ['gardener' => 3], 'gardens' => [grid([0 => $growing, 1 => $wilted])]]);
    $s = Engine::tick($s0, $cat9Live, $T, boom());
    eq($s0->gardens[0][0], $s->gardens[0][0], 'en pousse intacte'); eq($s0->gardens[0][1], $s->gardens[0][1], 'fanee intacte (manuel)'); eq(0, $s->plants['sunflower']);
    $s = Engine::tick(gd(['gardens' => [grid([0 => ripe('sunflower', $T)])]]), $cat9Live, $T, boom());
    eq(0, $s->plants['sunflower'], 'niveau 1 : coin hors zone');
    // deux jardins : seul le jardin du jardinier est traite
    $o = ['upgrades' => ['gardener' => 1, 'second_garden' => 1], 'gardener' => ['g' => 1, 'r' => 1, 'c' => 1],
        'gardens' => [grid([4 => ripe('clover', $T)]), grid([4 => ripe('clover', $T)])]];
    $s = Engine::tick(gd($o), $cat9Live, $T, boom());
    ok($s->gardens[0][4]['planted_at'] < $T, 'jardin 1 intact'); near($T, $s->gardens[1][4]['planted_at']); eq(1, $s->plants['clover']);
    // agrandissement : position et configuration suivent (ligne, colonne)
    $s0 = gd(['money' => 10000, 'plants' => ['clover' => 200], 'cell_cfg' => ['0:0' => 1]]);
    $r = Engine::buyUpgrade($s0, $cat9Live, $T, 'grid_size', boom()); ok($r->ok);
    eq(4, $r->state->gridSize); eq([5], Rules::gardenerZone($cat9Live, $r->state), 'case (1,1) = index 5 en 4x4'); eq(1, Rules::cellCfg($r->state, 0, 5));
});

test('v10 jardinier : hors ligne 3 h = 180 cycles exacts, idempotent, mutation tiree AVANT la recolte', function () use ($cat9Live, $T9) {
    $T = $T9;
    $s0 = gd(['mut_last' => $T - 3 * 3600, 'gardens' => [grid([4 => mkc('clover', $T - 3 * 3600 - 100, $T - 3 * 3600 - 40, 600)])]]);
    $s = Engine::tick($s0, $cat9Live, $T, boom());
    eq(180, $s->plants['clover'], 'une recolte par pas de 60 s'); eq('clover', $s->gardens[0][4]['plant'] ?? null); near($T, $s->gardens[0][4]['planted_at']);
    eq($s->toArray(), Engine::tick($s, $cat9Live, $T, boom())->toArray(), 'second tick au meme instant : rien de plus');
    // sandwich de trefles autour d une case vide, jardinier niveau 3 au centre : la mutation a sa chance d abord
    $o = ['upgrades' => ['gardener' => 3], 'gardens' => [grid([1 => ripe('clover', $T), 7 => ripe('clover', $T)])]];
    $s = Engine::tick(gd($o), $cat9Live, $T, seqRng([HIT], $log));
    eq([1, 10000], $log['ranges'][0], 'premier tirage = mutation'); eq('lucky_clover', $s->gardens[0][4]['plant'] ?? null); eq('mutation', $s->gardens[0][4]['origin']);
    eq(2, $s->plants['clover'], 'puis les supports sont recoltes'); near($T, $s->gardens[0][1]['planted_at']);
    // supports proteges par la configuration : le motif survit
    $o['cell_cfg'] = ['-1:0' => 0, '1:0' => 0];
    $s = Engine::tick(gd($o), $cat9Live, $T, seqRng([MISS], $log));
    eq(0, $s->plants['clover']); ok(Rules::isMature($s->gardens[0][1], $T) && Rules::isMature($s->gardens[0][7], $T), 'supports conserves');
});

test('v10 jardinier : deplacement et configuration (erreurs, persistance, sauvegarde, ancienne partie)', function () use ($cat9Live, $T9) {
    $T = $T9;
    $r = Engine::moveGardener(gd(['upgrades' => ['gardener' => 0]]), $cat9Live, $T, 0, boom()); ok(!$r->ok); eq('gardener_locked', $r->error);
    $r = Engine::configureCell(gd(['upgrades' => ['gardener' => 0]]), $cat9Live, $T, 0, false, false, boom()); eq('gardener_locked', $r->error);
    $s0 = gd(['gardens' => [grid([2 => ripe('sunflower', $T)])]]);
    eq('garden_out_of_range', Engine::moveGardener($s0, $cat9Live, $T, 0, boom(), 1)->error);
    eq('cell_out_of_range', Engine::moveGardener($s0, $cat9Live, $T, 9, boom())->error);
    eq('cell_out_of_range', Engine::configureCell($s0, $cat9Live, $T, 2, false, true, boom())->error, 'hors de sa zone : refuse');
    $r = Engine::configureCell($s0, $cat9Live, $T, 4, false, true, boom()); ok($r->ok); eq(['0:0' => 2], $r->state->cellCfg, 'cle relative');
    $r = Engine::moveGardener($r->state, $cat9Live, $T, 8, boom()); ok($r->ok);
    eq(['g' => 0, 'r' => 2, 'c' => 2], $r->state->gardener); eq(['0:0' => 2], $r->state->cellCfg, 'config conservee'); eq($s0->gardens, $r->state->gardens, 'aucune plante touchee');
    eq(2, Rules::cellCfg($r->state, 0, 8), 'la config suit le jardinier'); eq(3, Rules::cellCfg($r->state, 0, 4), 'ancienne case : defaut');
    $r3 = Engine::moveGardener(gd(['upgrades' => ['gardener' => 3], 'cell_cfg' => ['-1:-1' => 0, '1:1' => 1]]), $cat9Live, $T, 0, boom(), 0);
    eq([3, 1], [Rules::cellCfg($r3->state, 0, 0), Rules::cellCfg($r3->state, 0, 4)], 'coin : la config suit, -1:-1 hors grille sans effet'); eq(['-1:-1' => 0, '1:1' => 1], $r3->state->cellCfg, 'mais conserves');
    eq(1, Rules::cellCfg(Engine::moveGardener($r3->state, $cat9Live, $T, 4, boom())->state, 0, 8), 'retrouves au retour au centre');
    $r2 = Engine::configureCell($r->state, $cat9Live, $T, 8, true, true, boom()); eq([], $r2->state->cellCfg, 'defaut non stocke');
    // sauvegarde : aller-retour JDM7
    $back = \Game\SaveCodec::decode(\Game\SaveCodec::encode($r->state), $cat9Live, $T);
    eq($r->state->gardener, $back->gardener); eq($r->state->cellCfg, $back->cellCfg); eq(\Game\GameState::VERSION, $back->toArray()['v']);
    // valeurs hostiles ignorees
    $h = gd(['gardener' => ['g' => 5, 'r' => 1, 'c' => 1], 'cell_cfg' => ['2:0' => 1, '0:0' => 7, 'x' => 1, '0:1:1' => 1, '-1:1' => 0]]);
    eq(null, $h->gardener); eq(['-1:1' => 0], $h->cellCfg);
    // migration v7 : cles absolues => relatives autour du jardinier ; hors voisinage ou autre jardin abandonne
    $m7 = gd(['v' => 7, 'upgrades' => ['gardener' => 3], 'gardener' => ['g' => 0, 'r' => 2, 'c' => 2], 'cell_cfg' => ['0:1:1' => 0, '0:2:2' => 1, '0:0:0' => 2, '1:2:2' => 0]]);
    eq(['-1:-1' => 0, '0:0' => 1], $m7->cellCfg, 'v7 migre en relatif'); eq(1, Rules::cellCfg($m7, 0, 8)); eq(0, Rules::cellCfg($m7, 0, 4));
    $m7d = gd(['v' => 7, 'cell_cfg' => ['0:1:1' => 1, '0:1:2' => 0]]);
    eq(['0:0' => 1, '0:1' => 0], $m7d->cellCfg, 'v7 sans position : autour de (1,1)');
    // ancienne partie v6 : aucun jardinier, aucune config
    $old = array_replace(GameState::new($cat9Live, $T)->toArray(), ['v' => 6]); unset($old['gardener'], $old['cell_cfg']);
    $o = GameState::fromArray($old, $cat9Live, $T); eq(null, $o->gardener); eq([], $o->cellCfg); eq(0, Rules::gardenerLevel($cat9Live, $o));
});

test('v10 jardinier : achat des 3 niveaux, paliers lys, aucune fuite avant decouverte', function () use ($cat9Live, $T9) {
    $T = $T9;
    $s = mk($cat9Live, $T, ['money' => 100000, 'plants' => ['sunflower' => 50, 'moon_lily' => 50]]);
    eq('locked', Engine::buyUpgrade($s, $cat9Live, $T, 'gardener', boom())->error, 'tournesol requis');
    $s = gd(['upgrades' => ['gardener' => 0], 'money' => 100000, 'plants' => ['sunflower' => 50, 'moon_lily' => 50, 'lucky_clover' => 300]]);
    $r = Engine::buyUpgrade($s, $cat9Live, $T, 'gardener', boom()); ok($r->ok); eq(100000 - 1200, $r->state->money); eq(45, $r->state->plants['sunflower']);
    $v = \View\StateView::build($r->state, $cat9Live, $T);
    $u = $v['upgrades']->gardener; ok($u['next_locked']); eq(null, $u['next_cost']); eq(1, $u['current']); eq('gardener', $u['unit']);
    ok(!str_contains(json_encode($u), 'moon_lily') && !str_contains(json_encode($u), 'Moon'), 'amelioration : aucune trace du lys non decouvert');
    eq(['level' => 1, 'garden' => 0, 'cell' => 4, 'zone' => [4]], $v['gardener']); eq(array_fill(0, 9, 3), $v['gardens'][0]['auto']);
    eq('locked', Engine::buyUpgrade($r->state, $cat9Live, $T, 'gardener', boom())->error, 'niveau 2 : lys requis');
    $s2 = $r->state->with(['discovered' => $r->state->discovered + ['moon_lily' => true]]);
    $r = Engine::buyUpgrade($s2, $cat9Live, $T, 'gardener', boom()); ok($r->ok); eq(47, $r->state->plants['moon_lily']); eq(100000 - 9200, $r->state->money);
    $r = Engine::buyUpgrade($r->state, $cat9Live, $T, 'gardener', boom()); ok($r->ok); eq(3, $r->state->upgrades['gardener']); eq(100000 - 29200, $r->state->money); eq(100, $r->state->plants['lucky_clover'], 'niveau 3 : 200 trefles a 4 feuilles');
    eq('max_level', Engine::buyUpgrade($r->state, $cat9Live, $T, 'gardener', boom())->error);
    eq(null, \View\StateView::build(gd(['upgrades' => ['gardener' => 0]]), $cat9Live, $T)['gardener']);
});

// ---------- v10 : Terreau durable (wilt_time) et niveaux max diversifies ----------
test('v10 wiltSeconds : niveaux 0-4 (600/540/480 s), arrondi, plancher 1', function () use ($cat9Live) {
    $w = fn(string $p, int $lv) => Rules::wiltSeconds($cat9Live, ['wilt_time' => $lv], $p);
    $exp = ['clover' => [600, 900, 1200, 1500, 1800], 'lucky_clover' => [600, 900, 1200, 1500, 1800], 'sunflower' => [600, 900, 1200, 1500, 1800], 'moon_lily' => [540, 810, 1080, 1350, 1620], 'golden_orchid' => [480, 720, 960, 1200, 1440]];
    foreach ($exp as $p => $row) { foreach ($row as $lv => $v) { eq($v, $w($p, $lv), "$p niveau $lv"); } }
    eq(Rules::wiltSeconds($cat9Live, ['wilt_time' => 2], 'clover'), Rules::wiltSeconds($cat9Live, mk($cat9Live, 1.0, ['upgrades' => ['wilt_time' => 2]]), 'clover'), 'tableau = GameState');
    $c = $cat9Live; $c['plants']['clover']['wilt_seconds'] = 541;
    eq(812, Rules::wiltSeconds($c, ['wilt_time' => 1], 'clover'), '541 x 1,5 = 811,5 arrondi a 812');
    eq(541, Rules::wiltSeconds($c, [], 'clover'), 'niveau absent = 0');
    $c['plants']['clover']['wilt_seconds'] = 1; ok(Rules::wiltSeconds($c, ['wilt_time' => 4], 'clover') >= 1);
    $cell = Rules::newCell($cat9Live, mk($cat9Live, 1.0, ['upgrades' => ['wilt_time' => 4]]), 'moon_lily', 1000.0);
    eq(1620.0, $cell['wilt_at'] - $cell['ready_at'], 'newCell utilise le niveau'); ok($cell['wilt_at'] > $cell['ready_at']);
});
test('v10 achat wilt_time : etend wilt_at des cases vivantes (2 jardins), case fanee a now == wilt_at intacte, echec = tick seul', function () use ($cat9Live, $T9) {
    $T = $T9; $c = $cat9Live;
    $live = mkc('clover', $T - 300, $T - 100, 600); $grow = mkc('moon_lily', $T - 10, $T + 100, 540); $edge = mkc('clover', $T - 700, $T - 600, 600); $old = mkc('clover', $T - 2000, $T - 1500, 600);
    eq((float)$T, $edge['wilt_at']);
    $s = mk($c, $T, ['money' => 100000, 'plants' => ['lucky_clover' => 20, 'clover' => 200], 'discovered' => ['clover' => true, 'lucky_clover' => true, 'sunflower' => true],
        'upgrades' => ['second_garden' => 1], 'gardens' => [gridN(3, [0 => $live, 1 => $edge, 2 => $old]), gridN(3, [4 => $grow, 5 => $live])]]);
    $r = Engine::buyUpgrade($s, $c, $T, 'wilt_time', boom()); ok($r->ok, (string)$r->error); eq(1, $r->state->upgrades['wilt_time']);
    $g = $r->state->gardens;
    eq($live['ready_at'] + 900, $g[0][0]['wilt_at'], 'jardin 0 vivante : x1,5'); eq($live['ready_at'] + 900, $g[1][5]['wilt_at'], 'jardin 1 vivante');
    eq($grow['ready_at'] + 810, $g[1][4]['wilt_at'], 'en pousse : base 540 x 1,5');
    eq($s->gardens[0][1], $g[0][1], 'now == wilt_at : reste fanee, strictement identique'); eq($s->gardens[0][2], $g[0][2], 'fanee ancienne identique');
    ok($T >= $g[0][1]['wilt_at'], 'jamais ressuscitee');
    // niveau 2 : calcule depuis ready_at (pas cumule sur la valeur deja etendue)
    $r2 = Engine::buyUpgrade($r->state, $c, $T, 'wilt_time', boom()); ok($r2->ok, (string)$r2->error);
    eq($live['ready_at'] + 1200, $r2->state->gardens[0][0]['wilt_at'], 'niveau 2 : x2 sur la base, pas x2 sur x1,5');
    // echec : argent insuffisant => seul le tick change (etat identique)
    $poor = $s->with(['money' => 0]); $f = Engine::buyUpgrade($poor, $c, $T, 'wilt_time', boom());
    ok(!$f->ok); eq('insufficient_funds', $f->error); eq($poor->toArray(), $f->state->toArray(), 'echec : rien ne change');
    $lk = Engine::buyUpgrade(mk($c, $T, ['money' => 100000, 'plants' => ['lucky_clover' => 20]]), $c, $T, 'wilt_time', boom()); eq('locked', $lk->error, 'lucky non decouvert');
});
test('v10 wilt_time : jardinier replante avec la bonne duree, import JDM7 niveau 4 non rogne', function () use ($cat9Live, $T9) {
    $T = $T9; $c = $cat9Live;
    $s = gd(['upgrades' => ['gardener' => 1, 'wilt_time' => 2], 'gardens' => [grid([4 => ripe('clover', $T)])]]);
    $n = Engine::tick($s, $c, $T, boom()); $cell = $n->gardens[0][4];
    eq('clover', $cell['plant'] ?? null, 'replantee'); eq(1200.0, $cell['wilt_at'] - $cell['ready_at'], 'duree niveau 2 (600 x 2)');
    $mk = fn(int $lv) => mk($c, $T, ['discovered' => ['clover' => true, 'moon_lily' => true], 'upgrades' => ['wilt_time' => $lv], 'gardens' => [gridN(3, [0 => mkc('moon_lily', $T - 5, $T + 50, 1620)])]]);
    $st = $mk(4); eq(1620.0, $st->gardens[0][0]['wilt_at'] - $st->gardens[0][0]['ready_at'], 'niveau 4 : 1620 conserve');
    $back = dec7(SaveCodec::encode($st), $c, $T); ok($back instanceof GameState, 'JDM7 niveau 4 : ' . (is_string($back) ? $back : ''));
    foreach ($st->toArray() as $k => $v) { eq($v, $back->toArray()[$k], "round-trip cle $k"); } eq(1620.0, $back->gardens[0][0]['wilt_at'] - $back->gardens[0][0]['ready_at']);
    $low = $mk(1); eq(810.0, $low->gardens[0][0]['wilt_at'] - $low->gardens[0][0]['ready_at'], 'niveau 1 : borne a 810 (import hostile rogne)');
    $zero = $mk(0); eq(540.0, $zero->gardens[0][0]['wilt_at'] - $zero->gardens[0][0]['ready_at'], 'niveau 0 : borne a 540');
});
test('v10 migration : niveaux > max bornes + rembourses, idempotent, plafonds, gardener et wilt_time', function () use ($cat9Live, $T9) {
    $T = $T9; $c = $cat9Live;
    $refund = function (string $id, int $from, int $to) use ($c): array {
        $m = 0; $p = [];
        for ($l = $from; $l <= $to; $l++) { $k = Rules::refundCost($c['upgrades'][$id], $l); $m += $k['money']; foreach ($k['plants'] as $pid => $q) { $p[$pid] = ($p[$pid] ?? 0) + $q; } }
        return [$m, $p];
    };
    $max = $c['upgrades']['sunflower_seed']['max_level']; ok($max < 5, 'sunflower_seed diversifie');
    [$m, $p] = $refund('sunflower_seed', $max + 1, 5);
    $base = GameState::new($c, $T)->toArray();
    $raw = array_replace($base, ['money' => 10, 'discovered' => ['clover' => true, 'sunflower' => true], 'plants' => ['sunflower' => 3], 'upgrades' => ['sunflower_seed' => 5]]);
    $s = GameState::fromArray($raw, $c, $T);
    eq($max, $s->upgrades['sunflower_seed']); eq(10 + $m, $s->money, 'argent rembourse'); eq(3 + ($p['sunflower'] ?? 0), $s->plants['sunflower'] ?? 0, 'plantes remboursees');
    $s2 = GameState::fromArray($s->toArray(), $c, $T); eq($s->toArray(), $s2->toArray(), 'idempotent : pas de second remboursement');
    $s3 = dec7(SaveCodec::encode($s), $c, $T); foreach ($s->toArray() as $k => $v) { eq($v, $s3->toArray()[$k], "JDM7 idempotent cle $k"); }
    // niveau au max ou en dessous : aucun remboursement
    $ok = GameState::fromArray(array_replace($base, ['money' => 10, 'upgrades' => ['sunflower_seed' => $max]]), $c, $T); eq(10, $ok->money);
    // wilt_time > 4 et gardener > 3 : bornes + remboursement des niveaux supplementaires (max_level+1.. = ancien tarif : n x base)
    foreach (['wilt_time' => 9, 'gardener' => 6] as $id => $raw_lvl) {
        $mx = $c['upgrades'][$id]['max_level']; [$m, $p] = $refund($id, $mx + 1, $raw_lvl);
        $z = GameState::fromArray(array_replace($base, ['money' => 0, 'plants' => [], 'upgrades' => [$id => $raw_lvl]]), $c, $T);
        eq($mx, $z->upgrades[$id], "$id borne"); eq($m, $z->money, "$id : argent rembourse");
        foreach ($p as $pid => $q) { eq($q, $z->plants[$pid] ?? 0, "$id : $pid rembourse"); }
        eq($z->toArray(), GameState::fromArray($z->toArray(), $c, $T)->toArray(), "$id idempotent");
    }
    // plafonds : plantes a MAX_COUNT et argent a MAX_MONEY ne depassent jamais
    $cap = GameState::fromArray(array_replace($base, ['money' => Rules::MAX_MONEY, 'plants' => ['sunflower' => Rules::MAX_COUNT], 'upgrades' => ['sunflower_seed' => 5, 'wilt_time' => 9]]), $c, $T);
    eq(Rules::MAX_MONEY, $cap->money); eq(Rules::MAX_COUNT, $cap->plants['sunflower']);
    // valeurs invalides : pas de remboursement, pas d exception
    foreach ([-3, 1.5, '5', null, true, [5], PHP_INT_MAX] as $bad) {
        $b = GameState::fromArray(array_replace($base, ['money' => 7, 'upgrades' => ['sunflower_seed' => $bad]]), $c, $T);
        ok($b->upgrades['sunflower_seed'] <= $max, 'niveau borne'); ok($b->money >= 7);
    }
    $huge = GameState::fromArray(array_replace($base, ['money' => 0, 'upgrades' => ['sunflower_seed' => PHP_INT_MAX]]), $c, $T);
    ok($huge->money <= Rules::MAX_MONEY, 'niveau enorme : remboursement borne (pas de boucle infinie)');
    // id d amelioration inconnu : ignore
    $u = GameState::fromArray(array_replace($base, ['upgrades' => ['inconnue' => 99]]), $c, $T); ok(!isset($u->upgrades['inconnue']));
});
test('v10 validateCatalog wilt_time_pct : doublon, cible presente, per_level, produit > 300, et invariants du catalogue reel', function () use ($cat9Live) {
    $c0 = $cat9Live; Rules::validateCatalog($c0);
    $thr = function (array $c): bool { try { Rules::validateCatalog($c); return false; } catch (\InvalidArgumentException $e) { return true; } };
    $c = $c0; $c['upgrades']['wilt_time2'] = $c['upgrades']['wilt_time']; ok($thr($c), 'deux wilt_time_pct => rejet');
    $c = $c0; $c['upgrades']['wilt_time']['effect']['plant'] = 'clover'; ok($thr($c), 'plant present');
    $c = $c0; $c['upgrades']['wilt_time']['effect']['recipe'] = 'clover_sandwich'; ok($thr($c), 'recipe present');
    $c = $c0; $c['upgrades']['wilt_time']['effect']['per_level'] = 101; ok($thr($c), 'per_level > 100');
    $c = $c0; $c['upgrades']['wilt_time']['effect']['per_level'] = 0; ok($thr($c), 'per_level 0');
    $c = $c0; $c['upgrades']['wilt_time']['effect']['per_level'] = 1.5; ok($thr($c), 'per_level non entier');
    $c = $c0; $c['upgrades']['wilt_time']['max_level'] = 7; unset($c['upgrades']['wilt_time']['level_costs'], $c['upgrades']['wilt_time']['level_requires']); ok($thr($c), '7 x 50 = 350 > 300');
    $c = $c0; $c['upgrades']['wilt_time']['max_level'] = 6; unset($c['upgrades']['wilt_time']['level_costs'], $c['upgrades']['wilt_time']['level_requires']); Rules::validateCatalog($c); ok(true, '6 x 50 = 300 accepte');
    // invariants diversification
    $up = $c0['upgrades']; $levels = [];
    foreach ($up as $id => $u) { $levels[$id] = $u['max_level']; $e = $u['effect'];
        if (str_ends_with($id, '_speed')) { ok($u['max_level'] * $e['per_level'] <= 50, "$id : <= 50 %"); }
        if (str_ends_with($id, '_seed')) { $pl = $c0['plants'][$e['plant']]; ok($pl['seed_chance'] + $u['max_level'] * $e['per_level'] <= 100, "$id : aucun niveau inutile"); }
    }
    ok(count(array_unique($levels)) >= 4, 'niveaux max diversifies');
    eq(4, $up['wilt_time']['max_level']); eq(50, $up['wilt_time']['effect']['per_level']);
});
test('v10 fuite : wilt_time verrouillee absente du state, apparait apres decouverte de lucky_clover', function () use ($cat9Live, $T9) {
    $T = $T9; $c = $cat9Live;
    $before = json_encode(\View\StateView::build(mk($c, $T, ['money' => 99999]), $c, $T));
    foreach (['wilt_time', 'Everlasting', 'Terreau', 'wither'] as $needle) { ok(!str_contains($before, $needle), "rien de '$needle' avant decouverte"); }
    $d = ['clover' => true, 'lucky_clover' => true];
    $v = \View\StateView::build(mk($c, $T, ['money' => 99999, 'discovered' => $d]), $c, $T);
    ok(isset(((array)$v['upgrades'])['wilt_time']), 'visible apres decouverte');
    $pc = (array)$v['plants_catalog']; eq(600, $pc['clover']['wilt_seconds'], 'niveau 0 : base');
    eq(null, $pc['moon_lily']['wilt_seconds'], 'non decouverte : null'); eq('???', $pc['moon_lily']['name']);
    $v2 = (array)\View\StateView::build(mk($c, $T, ['upgrades' => ['wilt_time' => 2], 'discovered' => $d]), $c, $T)['plants_catalog'];
    eq(1200, $v2['clover']['wilt_seconds'], 'effectif niveau 2'); eq(null, $v2['golden_orchid']['wilt_seconds']);
    $und = json_encode($v2['moon_lily'] + $v2['golden_orchid']); ok(!str_contains($und, '540') && !str_contains($und, '480'), 'aucune duree de plante non decouverte');
});
test('v12 vente de graines plante par plante : verrou, prix masque, deblocage isole, sans blocage', function () use ($cat9Live, $T9) {
    $c = $cat9Live; $shops = [];
    foreach ($c['upgrades'] as $id => $u) { if ($u['effect']['type'] === 'seed_shop') { $shops[$u['effect']['plant']] = $id; } }
    eq(array_values(array_filter(array_keys($c['plants']), fn($p) => !$c['plants'][$p]['seed_free'])), array_keys($shops), 'une vente par plante payante');
    $prevMoney = 0; $disc = [];
    foreach (array_keys($c['plants']) as $p) { $disc[$p] = true; }
    foreach ($shops as $p => $id) {
        $u = $c['upgrades'][$id]; $cost = $u['cost'];
        eq([$p], array_keys($cost['plants']), "$id : se paie avec la plante elle-meme (jamais de blocage)"); ok($cost['plants'][$p] >= 1);
        ok($cost['money'] >= 300 && $cost['money'] > $prevMoney, "$id : cout eleve et croissant"); $prevMoney = $cost['money'];
        eq([['type' => 'discovered', 'plant' => $p]], $u['requires']);
        $price = Rules::seedPrice($c, GameState::new($c, $T9), $p);
        $s = mk($c, $T9, ['discovered' => $disc, 'money' => $cost['money'] + $price, 'plants' => $cost['plants'], 'mut_last' => $T9]);
        $r = Engine::buySeed($s, $c, $T9, $p, boom()); eq('seed_shop_locked', $r->error, $p); eq($s->money, $r->state->money); eq(0, $r->state->seeds[$p]);
        $v = toA(\View\StateView::build($s, $c, $T9, 'en')); eq(null, $v['plants_catalog'][$p]['seed_price'], 'prix masque');
        eq('lock', $v['upgrades'][$id]['unit']); eq($p, $v['upgrades'][$id]['target']['plant_id'], 'rangee avec sa plante');
        $few = mk($c, $T9, ['discovered' => $disc, 'money' => $cost['money'], 'plants' => [$p => $cost['plants'][$p] - 1], 'mut_last' => $T9]);
        ok(!Engine::buyUpgrade($few, $c, $T9, $id, boom())->ok, 'plantes insuffisantes');
        $poor = mk($c, $T9, ['discovered' => $disc, 'money' => $cost['money'] - 1, 'plants' => $cost['plants'], 'mut_last' => $T9]);
        ok(!Engine::buyUpgrade($poor, $c, $T9, $id, boom())->ok, 'argent insuffisant');
        $b = Engine::buyUpgrade($s, $c, $T9, $id, boom()); ok($b->ok, (string)$b->error); eq($price, $b->state->money); eq(0, $b->state->plants[$p]);
        eq('max_level', Engine::buyUpgrade($b->state, $c, $T9, $id, boom())->error);
        $g = Engine::buySeed($b->state, $c, $T9, $p, boom()); ok($g->ok, "$p achetable"); eq(1, $g->state->seeds[$p]);
        $pc = toA(\View\StateView::build($b->state, $c, $T9, 'en'))['plants_catalog'];
        foreach ($shops as $q => $_) { eq($q === $p ? $price : null, $pc[$q]['seed_price'], "$id n'ouvre que $p ($q)"); }
        // plante non decouverte : amelioration verrouillee et invisible
        $d2 = $disc; unset($d2[$p]); $h = mk($c, $T9, ['discovered' => $d2, 'money' => 999999, 'mut_last' => $T9]);
        eq('locked', Engine::buyUpgrade($h, $c, $T9, $id, boom())->error); ok(!isset(toA(\View\StateView::build($h, $c, $T9, 'en'))['upgrades'][$id]), "$id invisible");
        // plante sans amelioration de vente au catalogue : achat toujours ouvert
        $c2 = $c; unset($c2['upgrades'][$id]); ok(Rules::seedShopOpen($c2, $s, $p));
    }
    $thr = function (array $x): bool { try { Rules::validateCatalog($x); return false; } catch (\InvalidArgumentException $e) { return true; } };
    $x = $c; $x['upgrades']['seed_shop']['effect']['plant'] = 'clover'; ok($thr($x), 'vente sur plante gratuite'); $x = $c; $x['upgrades']['seed_shop']['max_level'] = 2; ok($thr($x), 'max_level 2');
    $x = $c; unset($x['upgrades']['seed_shop']['effect']['plant']); ok($thr($x), 'plante manquante');
});
test('v14 tout vendre : stock entier, bonus, autres plantes intactes, refus sans effet', function () use ($cat9Live, $T9) {
    $c = $cat9Live; $o = ['discovered' => SUN, 'money' => 10, 'mut_last' => $T9, 'plants' => ['clover' => 7, 'lucky_clover' => 2500], 'upgrades' => ['lucky_price' => 3]];
    $s = mk($c, $T9, $o); ok(2500 < Rules::MAX_QTY);
    $r = Engine::sellAll($s, $c, $T9, 'lucky_clover', boom()); ok($r->ok, (string)$r->error);
    eq(10 + Rules::sellValue($c, $s, 'lucky_clover', 2500), $r->state->money); eq(0, $r->state->plants['lucky_clover']); eq(7, $r->state->plants['clover']);
    $e = Engine::sellAll($r->state, $c, $T9, 'lucky_clover', boom()); eq('insufficient_plants', $e->error); eq($r->state->toArray(), $e->state->toArray());
    eq('unknown_plant', Engine::sellAll($s, $c, $T9, 'nope', boom())->error);
    $rich = mk($c, $T9, ['money' => Rules::MAX_MONEY - 1] + $o); eq(Rules::MAX_MONEY, Engine::sellAll($rich, $c, $T9, 'lucky_clover', boom())->state->money, 'plafond');
});
test('v16 detail des niveaux : couts et effets exacts, paliers verrouilles sans fuite', function () use ($cat9Live, $T9) {
    $c = $cat9Live; $disc = array_fill_keys(array_keys($c['plants']), true);
    $s = mk($c, $T9, ['discovered' => $disc, 'money' => Rules::MAX_MONEY, 'plants' => array_fill_keys(array_keys($c['plants']), 5000), 'upgrades' => ['gardener' => 1, 'second_garden' => 1, 'clover_speed' => 2, 'lucky_speed' => 2, 'sunflower_speed' => 2, 'moon_lily_speed' => 2, 'golden_orchid_speed' => 2, 'lotus_speed' => 2], 'blueprints' => array_keys($c['mutations']), 'mut_last' => $T9]);
    $ups = toA(\View\StateView::build($s, $c, $T9, 'en'))['upgrades']; eq(count($c['upgrades']), count($ups));
    foreach ($ups as $id => $u) {
        eq($u['max_level'] + 1, count($u['levels']), "$id : un niveau par ligne + depart"); eq($u['current'], $u['levels'][$u['level']]['value'], "$id : valeur actuelle"); eq(null, $u['levels'][0]['cost']);
        $n = $u['level'] + 1; eq($u['next'], $u['levels'][$n]['value'] ?? null); eq($u['next_cost'], $u['levels'][$n]['cost'] ?? null, "$id : cout suivant");
        // achat reel de tous les niveaux : le detail annoncait exactement le prix debite et l'effet obtenu
        for ($st = $s; $n <= $u['max_level']; $n++) {
            $st = $st->with(['money' => Rules::MAX_MONEY, 'plants' => array_fill_keys(array_keys($c['plants']), 5000)]);
            $b = Engine::buyUpgrade($st, $c, $T9, $id, boom()); ok($b->ok, "$id $n " . $b->error);
            eq($u['levels'][$n]['cost']['money'], Rules::MAX_MONEY - $b->state->money, "$id niveau $n"); eq($u['levels'][$n]['value'], Rules::effectValue($c, $b->state, $id)); $st = $b->state;
        }
    }
    $w = toA(\View\StateView::build(mk($c, $T9, ['discovered' => ['clover' => true, 'lucky_clover' => true], 'mut_last' => $T9]), $c, $T9, 'en'))['upgrades']['wilt_time'];
    eq([['locked' => true], ['locked' => true]], array_slice($w['levels'], 3), 'niveaux 3 et 4 caches'); ok(!preg_match('/sunflower|moon_lily|4000|15000/', (string)json_encode($w)), 'aucune fuite');
});
test('v17 graines a 50 % du prix de vente entierement ameliore, quel que soit le niveau (Mastery comprise), ordre des ameliorations identique pour chaque plante', function () use ($cat9Live, $T9) {
    $c = $cat9Live; $disc = array_fill_keys(array_keys($c['plants']), true);
    foreach ($c['plants'] as $p => $def) {
        if ($def['seed_free']) { eq(null, Rules::seedPrice($c, mk($c, $T9, []), $p)); continue; }
        $pre = $p === 'lucky_clover' ? 'lucky' : ($p === 'celestial_lotus' ? 'lotus' : $p); $shop = $p === 'lucky_clover' ? 'seed_shop' : $pre . '_shop';
        $own = array_keys(array_filter($c['upgrades'], fn($u) => ($u['effect']['plant'] ?? $c['mutations'][$u['effect']['recipe'] ?? '']['result'] ?? null) === $p));
        eq([$pre . '_speed', $pre . '_price', $pre . '_mutation', $pre . '_seed', $shop], $own, "ordre $p");
        $max = $c['upgrades'][$pre . '_price']['max_level'];
        foreach ([0, 1, $max] as $lv) {
            $s = mk($c, $T9, ['discovered' => $disc, 'money' => 10000000, 'upgrades' => [$shop => 1, $pre . '_price' => $lv], 'mut_last' => $T9]);
            $full = $s->with(['upgrades' => array_replace($s->upgrades, [$pre . '_price' => $max])]); $want = (int)round(Rules::sellValue($c, $full, $p, 1) * 0.5);
            eq($want, Rules::seedPrice($c, $s, $p), "$p niveau $lv"); eq($want, toA(\View\StateView::build($s, $c, $T9, 'en'))['plants_catalog'][$p]['seed_price']);
            eq(10000000 - $want, Engine::buySeed($s, $c, $T9, $p, boom())->state->money); ok($want <= Rules::sellValue($c, $s, $p, 1), 'jamais plus cher que la vente'); $ms = $s->with(['market' => ['ups' => ['mastery_price' => 2]] + $s->market]); eq($want, Rules::seedPrice($c, $ms, $p), 'Mastery sans effet');
        }
    }
    foreach ([0, 1001, '95', 1.5] as $v) { $x = $c; $x['plants']['sunflower']['seed_price_pct'] = $v; try { Rules::validateCatalog($x); ok(false, 'pct invalide'); } catch (\InvalidArgumentException $e) { ok(true); } }
});
test('v18 ressources : monnaies et plantes decrites par le catalogue, sans fuite', function () use ($cat9Live, $T9) {
    $c = $cat9Live; $view = fn($c, $o, $l = 'en') => toA(\View\StateView::build(mk($c, $T9, $o + ['mut_last' => $T9]), $c, $T9, $l));
    $v = $view($c, ['money' => 77]);
    eq(['money'], array_column($v['currencies'], 'id'), 'jetons caches tant que le marche est ferme'); eq(77, $v['currencies'][0]['amount']); eq(true, $v['currencies'][0]['main']);
    ok(!str_contains((string)json_encode($v['currencies']), 'Golden'), 'aucune fuite de monnaie');
    foreach ($v['plants_catalog'] as $id => $p) {
        if ($p['discovered']) ok($p['icon'] !== null && in_array($p['tint'], Rules::TINTS, true) && isset($p['category']['name']), "presentation $id");
        else ok(!isset($p['icon']) && !isset($p['tint']) && !isset($p['category']), "rien d'expose pour $id");
    }
    // une plante ou une monnaie s'ajoute par les donnees seules ; presentation facultative
    $x = $c; for ($i = 0; $i < 100; $i++) { $x['plants']["extra_$i"] = $c['plants']['sunflower']; unset($x['plants']["extra_$i"]['icon'], $x['plants']["extra_$i"]['tint'], $x['plants']["extra_$i"]['category']); }
    $x['currencies']['gems'] = ['main' => false] + $c['currencies']['money'];
    Rules::validateCatalog($x); $w = $view($x, ['discovered' => array_fill_keys(array_keys($x['plants']), true)]);
    eq(count($c['plants']) + 100, count($w['plants_catalog'])); eq(['money', 'gems'], array_column($w['currencies'], 'id'));
    foreach ([['plants', 'clover', 'tint', 'pink'], ['plants', 'clover', 'category', 'nope'], ['plants', 'clover', 'icon', ''], ['currencies', 'money', 'field', 'nope'], ['currencies', 'money', 'main', false], ['currencies', 'tokens', 'main', true]] as [$a, $b, $k, $val]) {
        $x = $c; $x[$a][$b][$k] = $val; try { Rules::validateCatalog($x); ok(false, "accepte $b.$k"); } catch (\InvalidArgumentException $e) { ok(true); }
    }
});
test('v19 second jardin : 3x3 au depart, 4x4 a l orchidee, 5x5 au lotus, independant du premier', function () use ($cat9Live, $T9) {
    $c = $cat9Live; $T = $T9; $lys = ['clover' => true, 'lucky_clover' => true, 'sunflower' => true, 'moon_lily' => true]; $orc = $lys + ['golden_orchid' => true]; $lot = $orc + ['celestial_lotus' => true];
    $m = fn(array $disc, array $ups, array $o = []) => mk($c, $T, $o + ['discovered' => $disc, 'money' => 1000000, 'plants' => array_fill_keys(array_keys($disc), 5000), 'upgrades' => $ups, 'mut_last' => $T]);
    $buy = fn(GameState $s, string $u = 'second_garden_size') => Engine::buyUpgrade($s, $c, $T, $u, boom());
    eq('locked', $buy($m($lys, ['second_garden' => 1]))->error, 'pas avant l orchidee'); eq('locked', $buy($m($orc, []))->error, 'pas sans second jardin');
    ok(!str_contains((string)json_encode(\View\StateView::build($m($lys, ['second_garden' => 1]), $c, $T, 'en')), 'second_garden_size'), 'rien d expose avant');
    $P = mkc('clover', $T - 10, $T + 50, 600, 'seed');
    $s = $m($orc, ['grid_size' => 2, 'second_garden' => 1], ['gardens' => [array_fill(0, 25, null), gridN(3, [4 => $P, 8 => $P])], 'grid_size' => 5]);
    eq(5, $s->gridSize); eq(5, $s->sizeOf(0)); eq(3, $s->sizeOf(1));
    $r = $buy($s); ok($r->ok, (string)$r->error); $a = $r->state; eq(4, $a->sizeOf(1)); eq(5, $a->sizeOf(0)); eq($P, $a->gardens[1][5]); eq($P, $a->gardens[1][10]);
    eq([1000000 - 60000, 4000], [$a->money, $a->plants['clover']], 'prix : 1000 trefles');
    $k = $buy($a); eq('locked', $k->error, '5x5 : lotus requis'); $u = toA(\View\StateView::build($a, $c, $T, 'en'))['upgrades']['second_garden_size']; ok($u['next_locked'] && $u['next_cost'] === null && !preg_match('/lotus|400000/i', (string)json_encode($u)), 'palier 5x5 sans fuite');
    $r = $buy($a->with(['discovered' => $lot])); ok($r->ok); eq(5, $r->state->sizeOf(1)); eq('max_level', $buy($r->state)->error);
    // bornes : chaque jardin a les siennes
    eq('cell_out_of_range', Engine::plant($s, $c, $T, 'clover', 9, boom(), 1)->error); ok(Engine::plant($s, $c, $T, 'clover', 24, boom(), 0)->ok); ok(Engine::plant($a, $c, $T, 'clover', 15, boom(), 1)->ok);
    $v = toA(\View\StateView::build($a, $c, $T, 'en')); eq([5, 4], array_column($v['gardens'], 'size'));
    // jardinier : position et zone suivent la taille du jardin ou il se trouve
    $gs = $m($orc, ['grid_size' => 2, 'second_garden' => 1, 'gardener' => 3]); $mv = Engine::moveGardener($gs, $c, $T, 8, boom(), 1)->state;
    eq(['g' => 1, 'r' => 2, 'c' => 2], $mv->gardener); eq([4, 5, 7, 8], Rules::gardenerZone($c, $mv)); eq(8, toA(\View\StateView::build($mv, $c, $T, 'en'))['gardener']['cell']);
    // mutation dans un second jardin 3x3 alors que le premier est en 5x5
    $mut = $m($orc, ['grid_size' => 2, 'second_garden' => 1], ['gardens' => [array_fill(0, 25, null), gridN(3, [3 => mkc('clover', $T - 100, $T - 40, 600), 5 => mkc('clover', $T - 100, $T - 40, 600)])]]);
    $w = Engine::tick($mut, $c, $T + Rules::mutationInterval($c), fn($x, $y) => $x); eq('lucky_clover', $w->gardens[1][4]['plant'] ?? null, 'mutation au centre du 3x3');
    // aller-retour, puis migration v9 : le second jardin garde la taille et les plantes d'avant
    eq($a->toArray(), GameState::fromArray($a->toArray(), $c, $T)->toArray()); eq($a->toArray(), dec7(SaveCodec::encode($a))->toArray());
    $g5 = array_fill(0, 25, null); $g5[24] = $P; $old = $m($orc, ['grid_size' => 2, 'second_garden' => 1])->toArray(); $old['v'] = 9; $old['gardens'] = [$g5, $g5]; unset($old['upgrades']['second_garden_size']);
    foreach ([GameState::fromArray($old, $c, $T), dec7(codeArr($old))] as $n) { eq(5, $n->sizeOf(1), 'v9 : 5x5 conserve'); eq($P, $n->gardens[1][24]); eq(2, $n->upgrades['second_garden_size']); eq($n->toArray(), GameState::fromArray($n->toArray(), $c, $T)->toArray()); }
    $old['upgrades']['second_garden'] = 0; eq(0, GameState::fromArray($old, $c, $T)->upgrades['second_garden_size'], 'sans second jardin : rien d offert');
    $bad = $a->toArray(); $bad['gardens'][1] = array_fill(0, 7, null); eq(16, count(GameState::fromArray($bad, $c, $T)->gardens[1]), 'forme forgee : jardin vide a la bonne taille');
});
test('v20 statistiques : chaque action est comptee une fois, un echec ne compte rien', function () use ($cat9Live, $T9) {
    $c = $cat9Live; $T = $T9; $one = fn($a, $b) => $a; $all = array_fill_keys(array_keys($c['plants']), true);
    $n = GameState::new($c, $T); eq(true, $n->stats['complete']); eq(['clover' => $T], $n->stats['found']);
    $s = mk($c, $T, ['discovered' => $all, 'money' => 100000, 'plants' => array_fill_keys(array_keys($c['plants']), 100), 'seeds' => ['lucky_clover' => 5], 'upgrades' => ['lucky_seed' => 5, 'seed_shop' => 1], 'mut_last' => $T]);
    $p = fn(GameState $s, string $id = 'lucky_clover') => array_filter($s->stats['plants'][$id]);
    $do = function (callable $f) use (&$s) { $r = $f($s); ok($r->ok, (string)$r->error); $s = $r->state; };
    $do(fn($x) => Engine::plant($x, $c, $T, 'lucky_clover', 0, $one)); eq(['planted' => 1], $p($s));
    $f = Engine::plant($s, $c, $T, 'lucky_clover', 0, $one); eq('cell_occupied', $f->error); eq($s->stats, $f->state->stats, 'echec : rien compte');
    $do(fn($x) => Engine::remove($x, $c, $T, 0, $one)); eq(['planted' => 1, 'pulled' => 1], $p($s));
    $s = $s->with(['gardens' => [gridN(3, [0 => mkc('lucky_clover', $T - 300, $T - 100, 600, 'seed'), 1 => mkc('lucky_clover', $T - 2000, $T - 1500, 600, 'seed')])]]);
    $do(fn($x) => Engine::harvest($x, $c, $T, 0, $one)); $do(fn($x) => Engine::remove($x, $c, $T, 1, $one));
    eq(['planted' => 1, 'harvested' => 1, 'lost' => 1, 'pulled' => 1, 'seeds_won' => 1], $p($s));
    $m = $s->money; $do(fn($x) => Engine::sell($x, $c, $T, 'lucky_clover', 3, $one)); $do(fn($x) => Engine::sellAll($x, $c, $T, 'clover', $one));
    eq($s->money - $m, $s->stats['earned']); eq(2, $s->stats['sales']); $ci = 100 * (int)$c['plants']['clover']['sell_price']; eq($ci, $s->stats['best_sale']); eq($s->money, $s->stats['max_money']); eq(['sold' => 100, 'income' => $ci], $p($s, 'clover')); eq(3 * (int)$c['plants']['lucky_clover']['sell_price'], $s->stats['plants']['lucky_clover']['income']);
    $m = $s->money; $do(fn($x) => Engine::buySeed($x, $c, $T, 'lucky_clover', $one)); eq($m - $s->money, $s->stats['spent_seeds']); eq(1, $s->stats['plants']['lucky_clover']['seeds_bought']);
    $m = $s->money; $do(fn($x) => Engine::buyUpgrade($x, $c, $T, 'sunflower_speed', $one)); eq($m - $s->money, $s->stats['spent_upgrades']); eq(1, $s->stats['upgrades_bought']); eq(['used' => 2], $p($s, 'sunflower'));
    $m = $s->money; $do(fn($x) => Engine::buyBlueprint($x, $c, $T, 'bp2', $one)); eq($m - $s->money, $s->stats['spent_blueprints']);
    $t = $s->stats['tokens_spent']; $do(fn($x) => Engine::openMarket($x, $c, $T, $one)); ok(($p($s, 'golden_orchid')['used'] ?? 0) > 0);
    $s = $s->with(['tokens' => 5000]); $do(fn($x) => Engine::buyMarketUpgrade($x, $c, $T, 'market_frequency', $one)); eq(5000 - $s->tokens, $s->stats['tokens_spent'] - $t);
    // tout survit a une sauvegarde
    eq($s->stats, dec7(SaveCodec::encode($s), $c, $T)->stats);
    ok(strlen(SaveCodec::encode($s)) < SaveCodec::MAX_LEN / 2, 'code de sauvegarde raisonnable');
    eq(GameState::new($c, $T + 9)->stats, Engine::reset($c, $T + 9)->state->stats, 'remise a zero');
});
test('v20 statistiques : mutation, Jardinier, temps de jeu, ancienne partie, valeurs forgees, aucune fuite', function () use ($cat9Live, $T9) {
    $c = $cat9Live; $T = $T9; $i = Rules::mutationInterval($c); $one = fn($a, $b) => $a;
    $s = mk($c, $T, ['mut_last' => $T, 'gardens' => [gridN(3, [3 => mkc('clover', $T - 100, $T - 40, 600), 5 => mkc('clover', $T - 100, $T - 40, 600)])]]);
    $a = Engine::tick($s, $c, $T + $i, $one); eq(1, $a->stats['plants']['lucky_clover']['mutated']); eq($T + $i, $a->stats['found']['lucky_clover']); eq($i, $a->stats['play_seconds']);
    eq($a->stats, Engine::tick($a, $c, $T + $i + 1, $one)->stats, 'rien de plus avant le cycle suivant');
    eq(0, Engine::tick($s, $c, $T + 10 * $i, $one)->stats['play_seconds'], 'absence : pas du temps de jeu');
    $g = gd(['gardens' => [grid([4 => ripe('clover', $T)])]]); $b = $g->stats['plants']['clover']; $x = Engine::tick($g, $c, $T, $one)->stats['plants']['clover']; eq([1, 1, 0], [$x['auto'] - $b['auto'], $x['planted'] - $b['planted'], $x['harvested']], 'Jardinier');
    $old = $s->toArray(); unset($old['stats']); $o = GameState::fromArray($old, $c, $T); eq([false, $T, []], [$o->stats['complete'], $o->stats['since'], $o->stats['found']]); eq($o->stats, GameState::fromArray($o->toArray(), $c, $T + 50)->stats, 'date de depart conservee');
    foreach ([7, 'x', [], ['since' => INF, 'earned' => -5, 'sales' => '9', 'plants' => 3, 'found' => 'z'], ['since' => 1e30, 'earned' => PHP_INT_MAX, 'plants' => ['clover' => ['sold' => -1, 'evil' => 5], 'nope' => []], 'found' => ['sunflower' => 1.0]]] as $bad) {
        $r = GameState::fromArray(['stats' => $bad] + $s->toArray(), $c, $T)->stats;
        eq(array_keys($s->stats), array_keys($r)); ok($r['earned'] >= 0 && $r['earned'] <= Game\Stats::MAX && $r['since'] <= $T && $r['sales'] === 0); eq(array_keys($c['plants']), array_keys($r['plants'])); eq(Game\Stats::PLANT, array_keys($r['plants']['clover'])); ok(!isset($r['found']['sunflower']));
    }
    $v = toA(\View\StateView::build($s, $c, $T, 'en'))['stats']; eq(['clover'], array_keys($v['plants'])); ok(!preg_match('/lucky|sunflower|orchid|lotus|lily/', (string)json_encode($v)), 'plante inconnue absente');
});
test('v22 Jardinier : nettoyage des plantes fanees, replantation selon le reglage et les graines', function () use ($cat9Live, $T9) {
    $c = $cat9Live; $T = $T9; $w = fn(string $p) => mkc($p, $T - 2000, $T - 1500, 600, 'seed');
    $run = fn(array $cfg, array $seeds, int $clean = 1, string $p = 'sunflower') => Engine::tick(gd(['upgrades' => ['gardener' => 1, 'gardener_cleanup' => $clean], 'seeds' => $seeds, 'cell_cfg' => $cfg, 'gardens' => [grid([0 => $w($p), 4 => $w($p)])]]), $c, $T, boom());
    $s = $run([], ['sunflower' => 2]); eq('sunflower', $s->gardens[0][4]['plant']); ok($s->gardens[0][4]['ready_at'] > $T, 'replantee'); eq(1, $s->seeds['sunflower'], 'une graine depensee'); eq(0, $s->plants['sunflower'], 'ne rapporte rien');
    eq($w('sunflower'), $s->gardens[0][0], 'hors de portee : intacte'); eq([1, 1, 0], [$s->stats['plants']['sunflower']['lost'], $s->stats['plants']['sunflower']['planted'], $s->stats['plants']['sunflower']['auto']]);
    eq('seed', $s->gardens[0][4]['origin']); eq(null, $run([], [])->gardens[0][4], 'sans graine : retiree seulement'); eq('clover', $run([], [], 1, 'clover')->gardens[0][4]['plant'], 'trefle : graines gratuites');
    $s = $run(['0:0' => Rules::CFG_HARVEST], ['sunflower' => 2]); eq(null, $s->gardens[0][4], 'replantation coupee : retiree seulement'); eq(2, $s->seeds['sunflower']);
    $s = $run(['0:0' => Rules::CFG_REPLANT], ['sunflower' => 2]); ok($s->gardens[0][4]['ready_at'] > $T, 'recolte coupee : nettoyee et replantee');
    eq($w('sunflower'), $run([], ['sunflower' => 2], 0)->gardens[0][4], 'sans l amelioration : intacte');
    $r = Engine::tick(gd(['upgrades' => ['gardener' => 1, 'gardener_cleanup' => 1], 'cell_cfg' => ['0:0' => Rules::CFG_REPLANT], 'gardens' => [grid([4 => ripe('clover', $T)])]]), $c, $T, boom()); eq(ripe('clover', $T), $r->gardens[0][4], 'mure mais recolte coupee : intacte');
    // achat et affichage
    $p = ['money' => 4000, 'plants' => ['clover' => 250]]; eq('locked', Engine::buyUpgrade(gd(['upgrades' => []] + $p), $c, $T, 'gardener_cleanup', boom())->error);
    ok(!str_contains((string)json_encode(\View\StateView::build(gd(['upgrades' => []] + $p), $c, $T, 'en')), 'gardener_cleanup'), 'rien d expose sans jardinier');
    $b = Engine::buyUpgrade(gd($p), $c, $T, 'gardener_cleanup', boom()); ok($b->ok); eq([0, 0], [$b->state->money, $b->state->plants['clover']]);
    $u = toA(\View\StateView::build($b->state, $c, $T, 'en'))['upgrades']; eq(['gardener', 'gardener', 'auto', 1], [$u['gardener_cleanup']['target']['kind'], $u['gardener']['target']['kind'], $u['gardener_cleanup']['unit'], $u['gardener_cleanup']['current']]); eq('garden', $u['wilt_time']['target']['kind']);
    eq(1, dec7(SaveCodec::encode($b->state), $c, $T)->upgrades['gardener_cleanup'], 'sauvegarde');
});
