<?php
declare(strict_types=1);
// Lanceur de tests natif v4 : php tests/run.php [--http]  (exit 0 = ok, 1 = echec)

use Game\{Rules, GameState, Engine};

$root = dirname(__DIR__);
putenv('QA_PHP=' . PHP_BINARY);
require_once $root . '/src/bootstrap.php';

$GLOBALS['__t'] = ['pass' => 0, 'fail' => 0, 'cur' => ''];
function test(string $name, callable $fn): void {
    $GLOBALS['__t']['cur'] = $name;
    try { $fn(); } catch (Throwable $e) {
        $GLOBALS['__t']['fail']++;
        echo "FAIL [$name] exception " . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    }
}
function ok(bool $c, string $msg = ''): void {
    if ($c) { $GLOBALS['__t']['pass']++; return; }
    $GLOBALS['__t']['fail']++;
    echo "FAIL [{$GLOBALS['__t']['cur']}] $msg\n";
}
function eq(mixed $exp, mixed $act, string $msg = ''): void {
    ok($exp === $act, $msg . ' attendu=' . var_export($exp, true) . ' obtenu=' . var_export($act, true));
}
function near(float $exp, float $act, string $msg = ''): void {
    ok(abs($exp - $act) < 1e-6, $msg . " attendu=$exp obtenu=$act");
}

/** corps v5 historique (cells, sans gardens/blueprints/grid_size) : exerce la migration v5 -> v6. */
function legacy5(array $a): array { $a["v"] = 5; $a["cells"] = $a["gardens"][0] ?? []; unset($a["gardens"], $a["blueprints"]); return $a; }
// ---------- Catalogue factice ----------
function catalog(int $chanceBp = 500, int $minGrow = 30, int $wilt = 600): array {
    return [
        'plants' => [
            'a' => ['name' => ['en' => 'A', 'fr' => 'A fr'], 'grow_seconds' => 60, 'sell_price' => 5, 'seed_free' => true, 'seed_chance' => null, 'seed_price' => null, 'start_discovered' => true, 'wilt_seconds' => $wilt],
            'b' => ['name' => ['en' => 'B', 'fr' => 'B fr'], 'grow_seconds' => 180, 'sell_price' => 40, 'seed_free' => false, 'seed_chance' => 80, 'seed_price' => 100, 'start_discovered' => false, 'wilt_seconds' => $wilt],
            'c' => ['name' => ['en' => 'C', 'fr' => 'C fr'], 'grow_seconds' => 100, 'sell_price' => 7, 'seed_free' => false, 'seed_chance' => 50, 'seed_price' => 20, 'start_discovered' => false, 'wilt_seconds' => $wilt],
        ],
        'mutations' => [
            'a_sandwich' => ['result' => 'b', 'chance_bp' => $chanceBp, 'pattern' => ['kind' => 'sandwich', 'plant' => 'a', 'mature' => true], 'blueprint' => ['money' => 25, 'plants' => ['a' => 15]]],
        ],
        'upgrades' => [
            'a_speed' => [
                'name' => ['en' => 'Engrais', 'fr' => 'Engrais fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'],
                'effect' => ['type' => 'grow_time_pct', 'plant' => 'a', 'per_level' => 10],
                'max_level' => 5, 'min_grow_seconds' => $minGrow,
                'cost' => ['plants' => ['a' => 2], 'money' => 10],
            ],
        ],
    ];
}
$T = 1000000.0;
/** Etat construit uniquement via fromArray (contrat public, independant du constructeur). */
function mk(array $cat, float $T, array $over = []): GameState {
    $base = GameState::new($cat, $T)->toArray();
    if (array_key_exists('cells', $over)) { $over['gardens'] = [$over['cells']]; unset($over['cells']); }
    return GameState::fromArray(array_replace($base, $over), $cat, $T);
}
function mkc(string $p, float $planted, float $ready, int $wiltSec, ?string $origin = null): array {
    $c = ['plant' => $p, 'planted_at' => $planted, 'ready_at' => $ready, 'wilt_at' => $ready + $wiltSec];
    if ($origin !== null) { $c['origin'] = $origin; }
    return $c;
}
/** catalogue v5 complet : ajoute les 4 types d'effet. */
function catalog5(): array {
    $c = catalog();
    $c['upgrades'] += [
        'a_price' => ['name' => ['en' => 'Prix A', 'fr' => 'Prix A fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'], 'effect' => ['type' => 'sell_price_pct', 'plant' => 'a', 'per_level' => 10], 'max_level' => 5, 'cost' => ['plants' => ['a' => 10], 'money' => 20]],
        'b_price' => ['name' => ['en' => 'Prix B', 'fr' => 'Prix B fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'], 'effect' => ['type' => 'sell_price_pct', 'plant' => 'b', 'per_level' => 10], 'max_level' => 5, 'requires' => [['type' => 'discovered', 'plant' => 'b']], 'cost' => ['plants' => ['b' => 2], 'money' => 50]],
        'b_speed' => ['name' => ['en' => 'Vitesse B', 'fr' => 'Vitesse B fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'], 'effect' => ['type' => 'grow_time_pct', 'plant' => 'b', 'per_level' => 10], 'max_level' => 5, 'min_grow_seconds' => 90, 'requires' => [['type' => 'discovered', 'plant' => 'b']], 'cost' => ['plants' => ['b' => 1], 'money' => 40]],
        'b_mut' => ['name' => ['en' => 'Mutation', 'fr' => 'Mutation fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'], 'effect' => ['type' => 'mutation_chance_bp', 'recipe' => 'a_sandwich', 'per_level' => 100], 'max_level' => 5, 'max_bp' => 1000, 'requires' => [['type' => 'discovered', 'plant' => 'b']], 'cost' => ['plants' => ['b' => 3], 'money' => 100]],
        'b_seed' => ['name' => ['en' => 'Graine', 'fr' => 'Graine fr'], 'description' => ['en' => 'd', 'fr' => 'd fr'], 'effect' => ['type' => 'seed_chance_pct', 'plant' => 'b', 'per_level' => 5], 'max_level' => 4, 'max_pct' => 100, 'requires' => [['type' => 'discovered', 'plant' => 'b']], 'cost' => ['plants' => ['b' => 3], 'money' => 75]],
    ];
    return $c;
}
/** mur : fenetre de recolte [T-40, T+560) ; pas mur : [T+20, T+620) */
function cellA(float $T, bool $mature = true): array {
    return mkc('a', $T - 100, $mature ? $T - 40 : $T + 20, 600);
}
/** grille 3x3 : $map = [index => cellule] */
function grid(array $map): array {
    $g = array_fill(0, 9, null);
    foreach ($map as $i => $c) { $g[$i] = $c; }
    return $g;
}
/** RNG scripte : renvoie les valeurs en sequence (derniere valeur repetee), compte les appels et memorise les bornes. */
function seqRng(array $vals, ?array &$log): callable {
    $log = ['n' => 0, 'ranges' => []];
    $i = 0;
    return function (int $min, int $max) use (&$log, &$i, $vals): int {
        $log['n']++; $log['ranges'][] = [$min, $max];
        $v = $vals[min($i, count($vals) - 1)]; $i++;
        return $v;
    };
}
function boom(): callable { return function (int $a, int $b): int { throw new RuntimeException('rng ne doit pas etre appele'); }; }
const HIT = 1;      // rng => succes (<= chance_bp)
const MISS = 10000; // rng => echec

$cat = catalog();

// ---------- Catalogue ----------
test('validateCatalog', function () use ($cat) {
    Rules::validateCatalog($cat); ok(true);
    $bad = [];
    $c = $cat; $c['plants']['A'] = $c['plants']['a']; $bad['id majuscule'] = $c;
    $c = $cat; $c['plants']['a']['grow_seconds'] = 0; $bad['grow 0'] = $c;
    $c = $cat; $c['mutations']['a_sandwich']['result'] = 'zzz'; $bad['ref inconnue'] = $c;
    $c = $cat; $c['mutations']['a_sandwich']['pattern']['kind'] = 'diag'; $bad['kind inconnu'] = $c;
    $c = $cat; $c['plants']['a']['start_discovered'] = false; $bad['aucune plante de depart'] = $c;
    $c = $cat; $c['plants']['b']['start_discovered'] = true; $bad['deux plantes de depart'] = $c;
    $c = $cat; $c['upgrades']['a_speed']['effect']['plant'] = 'zzz'; $bad['upgrade ref inconnue'] = $c;
    foreach ($bad as $label => $c) {
        $thrown = false;
        try { Rules::validateCatalog($c); } catch (InvalidArgumentException) { $thrown = true; }
        ok($thrown, "catalogue invalide doit lever : $label");
    }
    Rules::validateCatalog(catalog(10000)); ok(true, '100 % (10000 bp) accepte');
});

// ---------- Rules ----------
test('growSeconds : niveaux 1..5 et plancher', function () use ($cat, $T) {
    $exp = [0 => 60, 1 => 54, 2 => 48, 3 => 42, 4 => 36, 5 => 30];
    foreach ($exp as $lvl => $sec) {
        $s = mk($cat, $T, ['upgrades' => ['a_speed' => $lvl]]);
        eq($sec, Rules::growSeconds($cat, $s, 'a'), "niveau $lvl");
    }
    $c2 = catalog(500, 50);
    foreach ([3 => 50, 4 => 50, 5 => 50] as $lvl => $sec) {
        $s = mk($c2, $T, ['upgrades' => ['a_speed' => $lvl]]);
        eq($sec, Rules::growSeconds($c2, $s, 'a'), "plancher niveau $lvl");
    }
    eq(180, Rules::growSeconds($cat, mk($cat, $T, ['upgrades' => ['a_speed' => 5]]), 'b'), 'autre plante inchangee');
});
test('upgradeCost', function () use ($cat) {
    // catalogue sans 'economy' : x1,5 par niveau, argent au multiple de 5, plantes arrondies au-dessus
    foreach ([1 => [10, 2], [15, 3], [25, 5], [35, 7], [50, 11]] as $n => [$m, $q]) {
        $c = Rules::upgradeCost($cat, 'a_speed', $n); eq($m, $c['money'], "argent n=$n"); eq($q, $c['plants']['a'], "plantes n=$n");
        $r = Rules::refundCost($cat['upgrades']['a_speed'], $n); eq([10 * $n, 2 * $n], [$r['money'], $r['plants']['a']], "remboursement a l'ancien tarif n=$n");
    }
});
test('status / isMature / isWilted : bornes semi-ouvertes exactes', function () use ($T) {
    ok(!Rules::isMature(null, $T)); eq(null, Rules::status(null, $T)); ok(!Rules::isWilted(null, $T));
    $c = mkc('a', $T - 10, $T, 600); // ready T, wilt T+600
    eq('growing', Rules::status($c, $T - 0.001)); ok(!Rules::isMature($c, $T - 0.001));
    eq('mature', Rules::status($c, $T), 'now == ready_at => mur'); ok(Rules::isMature($c, $T));
    eq('mature', Rules::status($c, $T + 599.999)); ok(Rules::isMature($c, $T + 599.999));
    eq('wilted', Rules::status($c, $T + 600), 'now == wilt_at => fanee'); ok(!Rules::isMature($c, $T + 600)); ok(Rules::isWilted($c, $T + 600));
    eq('wilted', Rules::status($c, $T + 1e9));
    ok(!Rules::isWilted($c, $T + 599.999));
});
test('cellIndex', function () {
    eq(0, Rules::cellIndex(3, 0, 0)); eq(4, Rules::cellIndex(3, 1, 1)); eq(8, Rules::cellIndex(3, 2, 2)); eq(5, Rules::cellIndex(3, 1, 2));
});

// ---------- Mutations : motifs (Rules::mutationCandidates pur) ----------
function cand(array $cat, array $cells, float $t, int $size = 3): array {
    return Rules::mutationCandidates($cat, $cells, $size, $t);
}
/** grille NxN : $map = [index => cellule] */
function gridN(int $n, array $map): array {
    $g = array_fill(0, $n * $n, null);
    foreach ($map as $i => $c) { $g[$i] = $c; }
    return $g;
}
test('motif horizontal', function () use ($cat, $T) {
    eq([['cell' => 4, 'recipe' => 'a_sandwich']], cand($cat, grid([3 => cellA($T), 5 => cellA($T)]), $T));
});
test('motif vertical', function () use ($cat, $T) {
    eq([['cell' => 4, 'recipe' => 'a_sandwich']], cand($cat, grid([1 => cellA($T), 7 => cellA($T)]), $T));
});
test('diagonale refusee', function () use ($cat, $T) {
    eq([], cand($cat, grid([0 => cellA($T), 8 => cellA($T)]), $T), 'diag \\');
    eq([], cand($cat, grid([2 => cellA($T), 6 => cellA($T)]), $T), 'diag /');
});
test('deux voisines collees : pas de motif', function () use ($cat, $T) {
    eq([], cand($cat, grid([3 => cellA($T), 4 => cellA($T)]), $T));
});
test('EXEMPLE UTILISATEUR 3x3 : 1,3,7,9 testent 2,4,6,8 et pas 5', function () use ($cat, $T) {
    // numerotation 1..9 => index 0..8 ; trefles en 1,3,7,9 = idx 0,2,6,8
    $g = grid([0 => cellA($T), 2 => cellA($T), 6 => cellA($T), 8 => cellA($T)]);
    $r = cand($cat, $g, $T);
    eq([1, 3, 5, 7], array_column($r, 'cell'), 'cases 2,4,6,8 (idx 1,3,5,7) uniquement');
    ok(!in_array(4, array_column($r, 'cell'), true), 'case 5 (centre) jamais testee');
    // tick complet : 4 tirages exactement, jamais sur le centre
    $s = mk($cat, $T, ['cells' => $g]);
    $n = Engine::tick($s, $cat, $T + 60, seqRng([HIT], $log));
    eq(4, $log['n'], 'un tirage par case candidate');
    eq(null, $n->gardens[0][4], 'le centre reste vide');
    foreach ([1, 3, 5, 7] as $i) { eq('b', $n->gardens[0][$i]['plant'], "case idx $i mutee"); }
    // Avec un 5e trefle au centre, plus aucune case vide candidate
    $s2 = mk($cat, $T, ['cells' => grid([0 => cellA($T), 2 => cellA($T), 4 => cellA($T), 6 => cellA($T), 8 => cellA($T)])]);
    // 1 (0,2) ; 3 (0,6) ; 5 (2,8) ; 7 (6,8) : toujours candidates meme avec le centre plante
    eq([1, 3, 5, 7], array_column(cand($cat, $s2->gardens[0], $T), 'cell'));
});
test('bords 3x3 : 0 et 2 sandwichent 1 ; pas de repliement de ligne', function () use ($cat, $T) {
    eq([['cell' => 1, 'recipe' => 'a_sandwich']], cand($cat, grid([0 => cellA($T), 2 => cellA($T)]), $T));
    eq([], cand($cat, grid([2 => cellA($T), 4 => cellA($T)]), $T), 'case 3 : 2 (fin de ligne) et 4 ne sandwichent pas');
    eq([], cand($cat, grid([5 => cellA($T), 7 => cellA($T)]), $T), '5 et 7 : diagonale de 4/8');
    eq([['cell' => 4, 'recipe' => 'a_sandwich']], cand($cat, grid([5 => cellA($T), 3 => cellA($T)]), $T), '3 et 5 sandwichent 4');
});
test('neighborAt : relatif, sans repliement, hors grille => null', function () {
    eq(null, Rules::neighborAt(3, 0, 0, -1), 'gauche de la col 0');
    eq(null, Rules::neighborAt(3, 3, 0, -1), 'gauche du debut de ligne 1 (pas fin de ligne 0)');
    eq(null, Rules::neighborAt(3, 2, 0, 1), 'droite de la derniere col');
    eq(null, Rules::neighborAt(3, 0, -1, 0), 'haut ligne 0');
    eq(null, Rules::neighborAt(3, 8, 1, 0), 'bas derniere ligne');
    eq(1, Rules::neighborAt(3, 0, 0, 1)); eq(3, Rules::neighborAt(3, 0, 1, 0)); eq(4, Rules::neighborAt(3, 4, 0, 0));
    foreach ([1, 2, 3, 4, 5, 8] as $n) {
        for ($i = 0; $i < $n * $n; $i++) {
            foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$dr, $dc]) {
                $r = Rules::neighborAt($n, $i, $dr, $dc);
                $er = intdiv($i, $n) + $dr; $ec = $i % $n + $dc;
                $exp = ($er >= 0 && $er < $n && $ec >= 0 && $ec < $n) ? $er * $n + $ec : null;
                eq($exp, $r, "n=$n i=$i d=($dr,$dc)");
            }
        }
    }
    foreach (Rules::SANDWICH_AXES as [$a, $b]) { eq([-$a[0], -$a[1]], $b, 'axes opposes'); ok($a[0] === 0 || $a[1] === 0, 'jamais de diagonale'); }
});
test('GRILLES 1x1..8x8 : motif generique, oracle independant, aucune position codee en dur', function () use ($cat, $T) {
    foreach ([1, 2, 3, 4, 5, 6, 8] as $n) {
        // 1) chaque case vide du milieu de 3 en ligne / colonne
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                $mid = $r * $n + $c;
                if ($c >= 1 && $c <= $n - 2) {
                    $g = gridN($n, [$mid - 1 => cellA($T), $mid + 1 => cellA($T)]);
                    eq([['cell' => $mid, 'recipe' => 'a_sandwich']], cand($cat, $g, $T, $n), "n=$n H autour de $mid");
                }
                if ($r >= 1 && $r <= $n - 2) {
                    $g = gridN($n, [$mid - $n => cellA($T), $mid + $n => cellA($T)]);
                    eq([['cell' => $mid, 'recipe' => 'a_sandwich']], cand($cat, $g, $T, $n), "n=$n V autour de $mid");
                }
            }
        }
        // 2) grille entierement pleine de parents sauf une case : oracle = au moins un axe complet
        for ($hole = 0; $hole < $n * $n; $hole++) {
            $all = []; for ($i = 0; $i < $n * $n; $i++) { $all[$i] = cellA($T); }
            unset($all[$hole]);
            $r = intdiv($hole, $n); $c = $hole % $n;
            $exp = (($c >= 1 && $c <= $n - 2) || ($r >= 1 && $r <= $n - 2)) ? [['cell' => $hole, 'recipe' => 'a_sandwich']] : [];
            eq($exp, cand($cat, gridN($n, $all), $T, $n), "n=$n trou $hole");
        }
        // 3) pas de repliement : dernier de la ligne r et premier de la ligne r+1 ne creent rien autour
        if ($n >= 2) {
            for ($r = 0; $r < $n - 1; $r++) {
                $g = gridN($n, [$r * $n + $n - 1 => cellA($T), ($r + 1) * $n => cellA($T)]);
                eq([], cand($cat, $g, $T, $n), "n=$n fin ligne $r + debut ligne " . ($r + 1));
            }
        }
        // 4) diagonales jamais
        if ($n >= 3) {
            eq([], cand($cat, gridN($n, [0 => cellA($T), 2 * $n + 2 => cellA($T)]), $T, $n), "n=$n diagonale");
        }
    }
});
test('4x4 : analogue de l exemple utilisateur', function () use ($cat, $T) {
    // parents aux 4 coins : testes = milieux des bords ? non, seulement les cases entre deux parents alignes adjacents-a-1
    $g = gridN(4, [0 => cellA($T), 2 => cellA($T), 8 => cellA($T), 10 => cellA($T)]);
    eq([1, 4, 6, 9], array_column(cand($cat, $g, $T, 4), 'cell'), 'cases 1 (0,2), 4 (0,8), 6 (2,10), 9 (8,10) ; 5 non testee');
    ok(!in_array(5, array_column(cand($cat, $g, $T, 4), 'cell'), true), 'centre 5 non teste');
});
test('5x5 : analogue de l exemple utilisateur', function () use ($cat, $T) {
    $g = gridN(5, [0 => cellA($T), 2 => cellA($T), 10 => cellA($T), 12 => cellA($T)]);
    eq([1, 5, 7, 11], array_column(cand($cat, $g, $T, 5), 'cell'));
    $g = gridN(5, [6 => cellA($T), 8 => cellA($T), 16 => cellA($T), 18 => cellA($T)]); // 3x3 interieur du 5x5
    eq([7, 11, 13, 17], array_column(cand($cat, $g, $T, 5), 'cell'), '3x3 decale au coeur de la grille 5x5 : meme motif');
    ok(!in_array(12, array_column(cand($cat, $g, $T, 5), 'cell'), true));
});
test('plante pas encore mure : pas de motif ; bornes exactes', function () use ($cat, $T) {
    eq([], cand($cat, grid([3 => cellA($T, false), 5 => cellA($T)]), $T), 'gauche pas mure');
    eq([], cand($cat, grid([3 => cellA($T), 5 => cellA($T, false)]), $T), 'droite pas mure');
    eq([], cand($cat, grid([3 => cellA($T, false), 5 => cellA($T, false)]), $T), 'les deux');
    $edge = mkc('a', $T - 60, $T, 600); // ready_at == T
    eq(1, count(cand($cat, grid([3 => $edge, 5 => $edge]), $T)), 'mur pile a ready_at (inclus)');
    eq([], cand($cat, grid([3 => $edge, 5 => $edge]), $T - 0.001), 'pas mur a ready_at - eps');
    eq([], cand($cat, grid([3 => $edge, 5 => cellA($T)]), $T - 0.001), 'un seul pas mur');
});
test('plante fanee : pas parent ; bornes exactes de fanaison', function () use ($cat, $T) {
    $w = mkc('a', $T - 700, $T - 600, 600);          // ready T-600, wilt T
    eq([], cand($cat, grid([3 => $w, 5 => cellA($T)]), $T), 'fanee pile a wilt_at (exclus) : gauche');
    eq([], cand($cat, grid([3 => cellA($T), 5 => $w]), $T), 'fanee droite');
    eq(1, count(cand($cat, grid([3 => $w, 5 => cellA($T)]), $T - 0.001)), 'encore mure a wilt_at - eps');
    $old = mkc('a', $T - 5000, $T - 4000, 600);       // fanee depuis longtemps
    eq([], cand($cat, grid([1 => $old, 7 => $old]), $T), 'deux fanees');
    eq([], cand($cat, grid([1 => $old, 7 => cellA($T), 3 => cellA($T), 5 => cellA($T, false)]), $T), 'axe V fane, axe H non mur');
    ok(count(cand($cat, grid([1 => $old, 7 => cellA($T), 3 => cellA($T), 5 => cellA($T)]), $T)) === 1, 'axe H valide suffit malgre axe V fane');
});
test('case cible occupee : pas de motif', function () use ($cat, $T) {
    $other = mkc('c', $T - 5, $T + 50, 600);
    eq([], cand($cat, grid([3 => cellA($T), 5 => cellA($T), 4 => $other]), $T));
    eq([], cand($cat, grid([3 => cellA($T), 5 => cellA($T), 4 => cellA($T)]), $T));
    $wilted = mkc('a', $T - 5000, $T - 4000, 600);
    eq([], cand($cat, grid([3 => cellA($T), 5 => cellA($T), 4 => $wilted]), $T), 'une fanee occupe la case (pas de mutation dessus)');
});
test('mauvaise plante : pas de motif', function () use ($cat, $T) {
    $c = mkc('c', $T - 500, $T - 400, 600);
    eq([], cand($cat, grid([3 => $c, 5 => $c]), $T));
    eq([], cand($cat, grid([3 => cellA($T), 5 => $c]), $T), 'une seule bonne');
});
test('H et V simultanes sur la meme case = une seule entree', function () use ($cat, $T) {
    eq([['cell' => 4, 'recipe' => 'a_sandwich']], cand($cat, grid([3 => cellA($T), 5 => cellA($T), 1 => cellA($T), 7 => cellA($T)]), $T));
});
test('mature:false => une plante fanee ou en pousse compte comme presente', function () use ($T) {
    $c = catalog(); $c['mutations']['a_sandwich']['pattern']['mature'] = false; Rules::validateCatalog($c);
    $w = mkc('a', $T - 5000, $T - 4000, 600);
    eq(1, count(cand($c, grid([3 => $w, 5 => cellA($T, false)]), $T)));
});

// ---------- Mutations : tick avec RNG deterministe (intervalle 60 s) ----------
function plantedPair(array $cat, float $T, array $extra = []): GameState {
    return mk($cat, $T, ['cells' => grid([3 => cellA($T), 5 => cellA($T)] + $extra)]);
}
const I = 60;
test('tick : mutation reussie (rng force a succes) + cellule complete', function () use ($cat, $T) {
    $s = plantedPair($cat, $T);
    $n = Engine::tick($s, $cat, $T + I, seqRng([HIT], $log));
    eq(1, $log['n'], 'un seul tirage');
    eq([[1, 10000]], $log['ranges'], 'bornes du tirage');
    $c = $n->gardens[0][4];
    ok(is_array($c) && $c['plant'] === 'b', 'case 4 = b');
    near($T + I, $c['planted_at']); near($T + I + 180, $c['ready_at']); near($T + I + 180 + 600, $c['wilt_at']);
    ok(isset($n->discovered['b']) && $n->discovered['b'] === true, 'b decouverte');
    ok($s->gardens[0][4] === null, 'immutabilite');
    eq(0, $n->seeds['b'] ?? 0, 'pas de graine offerte');
});
test('tick : mutation ratee', function () use ($cat, $T) {
    $n = Engine::tick(plantedPair($cat, $T), $cat, $T + I, seqRng([MISS], $log));
    eq(1, $log['n']); eq(null, $n->gardens[0][4]); ok(empty($n->discovered['b']));
});
test('tick : frontiere du seuil 5 % (500 reussit, 501 echoue)', function () use ($cat, $T) {
    ok(Engine::tick(plantedPair($cat, $T), $cat, $T + I, seqRng([500], $log))->gardens[0][4] !== null, '500');
    eq(null, Engine::tick(plantedPair($cat, $T), $cat, $T + I, seqRng([501], $log))->gardens[0][4], '501');
});
test('tick : 100 % force reussit', function () use ($T) {
    $c = catalog(10000);
    $n = Engine::tick(plantedPair($c, $T), $c, $T + I, seqRng([10000], $log));
    ok($n->gardens[0][4] !== null && $n->gardens[0][4]['plant'] === 'b');
});
test('tick : verticale reussit aussi', function () use ($cat, $T) {
    $n = Engine::tick(mk($cat, $T, ['cells' => grid([1 => cellA($T), 7 => cellA($T)])]), $cat, $T + I, seqRng([HIT], $log));
    ok($n->gardens[0][4] !== null && $n->gardens[0][4]['plant'] === 'b');
});
test('tick : diagonale / pas mur / fane / occupee => aucun appel rng', function () use ($cat, $T) {
    eq(null, Engine::tick(mk($cat, $T, ['cells' => grid([0 => cellA($T), 8 => cellA($T)])]), $cat, $T + 100 * I, boom())->gardens[0][4]);
    Engine::tick(mk($cat, $T, ['cells' => grid([3 => cellA($T, false), 5 => cellA($T)])]), $cat, $T + 1, boom());
    $s = plantedPair($cat, $T, [4 => mkc('c', $T, $T + 100, 600)]);
    eq('c', Engine::tick($s, $cat, $T + I, boom())->gardens[0][4]['plant'], 'case occupee intacte');
    ok(true);
});
test('tick : INTERVALLE 60 s exact (59.9 aucun pas, 60 un pas)', function () use ($cat, $T) {
    $s = plantedPair($cat, $T);
    $n = Engine::tick($s, $cat, $T + 59.9, boom());
    eq(null, $n->gardens[0][4]); near($T, $n->toArray()['mut_last']);
    $n = Engine::tick($s, $cat, $T + 10, boom()); eq(null, $n->gardens[0][4], 'plus de pas a 10 s (ancien intervalle v3)');
    $n = Engine::tick($s, $cat, $T + 60, seqRng([MISS], $log));
    eq(1, $log['n'], 'pile 60 s : un pas'); near($T + 60, $n->toArray()['mut_last']);
    Engine::tick($s, $cat, $T + 119.999, seqRng([MISS], $log)); eq(1, $log['n'], '119.999 : encore un seul pas');
    Engine::tick($s, $cat, $T + 120, seqRng([MISS], $log)); eq(2, $log['n'], '120 : deux pas');
});
test('tick : pas multiples et reste fractionnaire conserve', function () use ($cat, $T) {
    $s = plantedPair($cat, $T);
    $n = Engine::tick($s, $cat, $T + 150, seqRng([MISS], $log));
    eq(2, $log['n'], '2 pas'); near($T + 120, $n->toArray()['mut_last'], 'reste 30 s conserve');
    Engine::tick($n, $cat, $T + 179, boom());
    $n3 = Engine::tick($n, $cat, $T + 180, seqRng([MISS], $log)); eq(1, $log['n']); near($T + 180, $n3->toArray()['mut_last']);
});
test('tick : un seul test par case et par pas meme avec H et V valides', function () use ($cat, $T) {
    $s = mk($cat, $T, ['cells' => grid([3 => cellA($T), 5 => cellA($T), 1 => cellA($T), 7 => cellA($T)])]);
    $n = Engine::tick($s, $cat, $T + I, seqRng([MISS], $log));
    eq(1, $log['n'], 'un tirage pour la case 4 malgre deux axes');
    $n = Engine::tick($s, $cat, $T + 3 * I, seqRng([MISS], $log));
    eq(3, $log['n'], 'un tirage par pas');
});
test('tick : arret au premier succes ; planted_at = instant du pas reussi', function () use ($cat, $T) {
    $n = Engine::tick(plantedPair($cat, $T), $cat, $T + 10 * I, seqRng([MISS, MISS, HIT, MISS], $log));
    eq(3, $log['n']); eq('b', $n->gardens[0][4]['plant']); near($T + 3 * I, $n->gardens[0][4]['planted_at']);
});
test('tick : plafond de rattrapage M pas apres longue absence', function () use ($cat, $T) {
    $cat = catalog(500, 30, 10 ** 9); // fenetre de fanaison immense : les parents restent valides
    $s = mk($cat, $T, ['cells' => grid([3 => mkc('a', $T - 100, $T - 40, 10 ** 9), 5 => mkc('a', $T - 100, $T - 40, 10 ** 9)])]);
    ok($s->gardens[0][3] !== null, 'cellule conservee par fromArray');
    $n = Engine::tick($s, $cat, $T + 7 * 86400, seqRng([MISS], $log));
    ok($log['n'] <= Rules::MAX_MUTATION_STEPS, 'au plus M tirages');
    $steps = (int)floor(7 * 86400 / I);
    near($T + $steps * I, $n->toArray()['mut_last'], 'mutLast avance de steps*I');
    $t0 = microtime(true);
    Engine::tick($s, $cat, $T + 1e9, seqRng([MISS], $log2));
    ok(microtime(true) - $t0 < 2.0, 'pas de boucle geante'); ok($log2['n'] <= Rules::MAX_MUTATION_STEPS);
});
test('tick : settings factice (interval 5, max 3 pas)', function () use ($T) {
    $c = catalog(); $c['settings'] = ['mutation_interval' => 5, 'max_mutation_steps' => 3]; Rules::validateCatalog($c);
    $s = plantedPair($c, $T);
    Engine::tick($s, $c, $T + 4.9, boom()); ok(true);
    Engine::tick($s, $c, $T + 5, seqRng([MISS], $log)); eq(1, $log['n']);
    $n = Engine::tick($s, $c, $T + 100, seqRng([MISS], $log)); eq(3, $log['n'], 'plafond 3');
    near($T + 100, $n->toArray()['mut_last']);
});
test('tick : horloge reculee / now non fini', function () use ($cat, $T) {
    $n = Engine::tick(plantedPair($cat, $T), $cat, $T - 500, boom());
    near($T - 500, $n->toArray()['mut_last']); eq(null, $n->gardens[0][4]);
    foreach ([NAN, INF, -INF] as $bad) {
        $n = Engine::tick(plantedPair($cat, $T), $cat, $bad, boom());
        ok(is_finite($n->toArray()['mut_last'])); eq(null, $n->gardens[0][4]);
    }
});
test('tick : ordre row-major, un tirage par case', function () use ($cat, $T) {
    $s = mk($cat, $T, ['cells' => grid([0 => cellA($T), 2 => cellA($T), 6 => cellA($T), 8 => cellA($T)])]);
    $n = Engine::tick($s, $cat, $T + I, seqRng([MISS, HIT, MISS, HIT], $log));
    eq(4, $log['n']); eq(null, $n->gardens[0][1]); eq('b', $n->gardens[0][3]['plant']); eq(null, $n->gardens[0][5]); eq('b', $n->gardens[0][7]['plant']);
});
test('tick : case remplie pendant un pas n agit qu aux pas suivants', function () use ($T) {
    $c = catalog();
    $c['mutations']['b_sandwich'] = ['result' => 'c', 'chance_bp' => 10000, 'pattern' => ['kind' => 'sandwich', 'plant' => 'b', 'mature' => true], 'blueprint' => ['money' => 25, 'plants' => ['b' => 5]]];
    Rules::validateCatalog($c);
    $bm = mkc('b', $T - 500, $T - 300, 600);
    $s = mk($c, $T, ['discovered' => ['a' => true, 'b' => true], 'cells' => grid([3 => cellA($T), 5 => cellA($T), 1 => $bm, 7 => $bm])]);
    $n = Engine::tick($s, $c, $T + I, seqRng([HIT], $log));
    eq(1, $log['n'], 'premier succes => recette suivante non tentee'); eq('b', $n->gardens[0][4]['plant']);
});
test('tick : rng null => random_int utilisable', function () use ($cat, $T) {
    ok(Engine::tick(plantedPair($cat, $T), $cat, $T + 3600) instanceof GameState);
});

// ---------- Rattrapage par fenetres (V.6.4) ----------
/** Parents A (fenetre [100,700)) et B ([130,730)) en cases 3 et 5, mutLast = 0 ; pas tous les 60 s. */
function winState(array $cat, array $over = []): GameState {
    $A = ['plant' => 'a', 'planted_at' => 40.0, 'ready_at' => 100.0, 'wilt_at' => 700.0];
    $B = ['plant' => 'a', 'planted_at' => 70.0, 'ready_at' => 130.0, 'wilt_at' => 730.0];
    $base = legacy5(GameState::new($cat, 0.0)->toArray());
    return GameState::fromArray(array_replace($base, ['cells' => grid([3 => $A, 5 => $B]), 'mut_last' => 0.0], $over), $cat, 1000.0);
}
test('rattrapage : exemple V.6.4 => tirages uniquement a t = 180..660', function () use ($cat) {
    $s = winState($cat);
    near(0.0, $s->toArray()['mut_last'], 'mutLast conserve');
    $times = [];
    $rng = function (int $a, int $b) use (&$times): int { $times[] = count($times); return MISS; };
    $n = Engine::tick($s, $cat, 780.0, $rng); // pas : 60..780 (13 pas)
    // valides : 180,240,300,360,420,480,540,600,660 = 9 ; exclus 120 (B pas mur), 720 (A fane), 780
    eq(9, count($times), '9 pas valides sur 13');
    // identifier les instants : un rng qui reussit au 1er appel donne planted_at = 180
    $n = Engine::tick($s, $cat, 780.0, seqRng([HIT], $log)); near(180.0, $n->gardens[0][4]['planted_at'], 'premier test valide = 180 (pas 120)');
    // reussir seulement au dernier tirage valide (9e) => 660
    $n = Engine::tick($s, $cat, 780.0, seqRng([MISS, MISS, MISS, MISS, MISS, MISS, MISS, MISS, HIT], $log));
    eq(9, $log['n']); near(660.0, $n->gardens[0][4]['planted_at'], 'dernier test valide = 660 (pas 720)');
});
test('rattrapage : bornes exactes de maturite (t == ready_at) et de fanaison (t == wilt_at)', function () use ($cat) {
    // parents prets a 120 exactement et fanes a 600 exactement
    $P = ['plant' => 'a', 'planted_at' => 60.0, 'ready_at' => 120.0, 'wilt_at' => 600.0];
    $base = legacy5(GameState::new($cat, 0.0)->toArray());
    $s = GameState::fromArray(array_replace($base, ['cells' => grid([3 => $P, 5 => $P]), 'mut_last' => 0.0]), $cat, 1000.0);
    $n = Engine::tick($s, $cat, 1000.0 - 40, seqRng([MISS], $log)); // pas 60..960
    // valides : 120 (pile mur) .. 540 (600 exclu) => 120,180,...,540 = 8 pas
    eq(8, $log['n'], 'tests a t=120 (inclus) .. 540 ; pas a 600 (fane pile)');
    $n = Engine::tick($s, $cat, 960.0, seqRng([HIT], $log)); near(120.0, $n->gardens[0][4]['planted_at'], 't == ready_at accepte');
});
test('rattrapage : parent fane au milieu de l absence puis aucun test', function () use ($cat) {
    $s = winState($cat);
    Engine::tick($s, $cat, 900.0, seqRng([MISS], $log));
    eq(9, $log['n'], 'apres fanaison (>=700) plus aucun tirage meme si l absence continue');
});
test('rattrapage : parent mur au milieu (jamais mur avant son ready_at)', function () use ($cat) {
    $A = ['plant' => 'a', 'planted_at' => 0.0, 'ready_at' => 60.0, 'wilt_at' => 660.0];
    $B = ['plant' => 'a', 'planted_at' => 400.0, 'ready_at' => 460.0, 'wilt_at' => 1060.0];
    $base = legacy5(GameState::new($cat, 0.0)->toArray());
    $s = GameState::fromArray(array_replace($base, ['cells' => grid([3 => $A, 5 => $B]), 'mut_last' => 0.0]), $cat, 1000.0);
    $n = Engine::tick($s, $cat, 600.0, seqRng([HIT], $log)); // pas 60..600
    near(480.0, $n->gardens[0][4]['planted_at'], 'premier pas >= 460 est 480 (pas 420 ni 60)');
});
test('rattrapage : parents sans chevauchement de fenetres => jamais de test', function () use ($cat) {
    $A = ['plant' => 'a', 'planted_at' => 0.0, 'ready_at' => 60.0, 'wilt_at' => 120.0];
    $B = ['plant' => 'a', 'planted_at' => 100.0, 'ready_at' => 180.0, 'wilt_at' => 300.0];
    $base = legacy5(GameState::new($cat, 0.0)->toArray());
    $s = GameState::fromArray(array_replace($base, ['cells' => grid([3 => $A, 5 => $B]), 'mut_last' => 0.0]), $cat, 1000.0);
    Engine::tick($s, $cat, 600.0, boom()); ok(true, 'aucun tirage');
});
test('mutation puis pousse puis fanaison : plante mutee comme les autres', function () use ($cat, $T) {
    $n = Engine::tick(plantedPair($cat, $T), $cat, $T + I, seqRng([HIT], $log));
    $c = $n->gardens[0][4];
    eq('growing', Rules::status($c, $T + I + 179.9)); eq('mature', Rules::status($c, $T + I + 180));
    eq('mature', Rules::status($c, $T + I + 779.9)); eq('wilted', Rules::status($c, $T + I + 780));
    $r = Engine::harvest($n, $cat, $T + I + 100, 4, boom()); eq('not_mature', $r->error);
    $r = Engine::harvest($n, $cat, $T + I + 400, 4, fn($a, $b) => MISS); ok($r->ok, 'recoltable en fenetre'); eq(1, $r->state->plants['b']);
    $r = Engine::harvest($n, $cat, $T + I + 800, 4, fn($a, $b) => MISS); eq('wilted', $r->error, 'fanee');
});
test('parent fane de la grille : plus de parent apres wilt_at (tick reel)', function () use ($cat, $T) {
    // parents fanent a T+60 exactement : le pas a T+60 ne teste pas
    $P = mkc('a', $T - 700, $T - 540, 600); // ready T-540, wilt T+60
    $s = mk($cat, $T, ['cells' => grid([3 => $P, 5 => $P])]);
    Engine::tick($s, $cat, $T + 60, boom()); ok(true, 'pas a wilt_at : aucun tirage');
    Engine::tick($s, $cat, $T + 59.0, boom());
});

// ---------- Engine : ordre tick -> action ----------
test('ordre tick puis action : plant sur case qui vient de muter => cell_occupied', function () use ($cat, $T) {
    $s = plantedPair($cat, $T);
    $r = Engine::plant($s, $cat, $T + I, 'a', 4, seqRng([HIT], $log));
    ok(!$r->ok); eq('cell_occupied', $r->error);
    eq('b', $r->state->gardens[0][4]['plant'], 'etat = tick seul (mutation conservee)');
});
test('ordre tick puis action : harvest pile a maturite reussit', function () use ($cat, $T) {
    $s = mk($cat, $T, ['cells' => grid([0 => mkc('a', $T, $T + 60, 600)])]);
    $r = Engine::harvest($s, $cat, $T + 60, 0, boom());
    ok($r->ok, 'now == ready_at'); eq(1, $r->state->plants['a']); eq(null, $r->state->gardens[0][0]);
    $r = Engine::harvest($s, $cat, $T + 59.99, 0, boom());
    ok(!$r->ok); eq('not_mature', $r->error);
});
test('rng appele seulement par tick (actions sans motif => aucun appel)', function () use ($cat, $T) {
    $s = mk($cat, $T, ['plants' => ['a' => 3], 'money' => 100]);
    Engine::sell($s, $cat, $T + 1, 'a', 1, boom());
    Engine::plant($s, $cat, $T + 1, 'a', 0, boom());
    ok(true);
});

// ---------- Engine : plant ----------
test('plant : succes seed_free et graine consommee', function () use ($cat, $T) {
    $r = Engine::plant(mk($cat, $T), $cat, $T, 'a', 0, boom());
    ok($r->ok, (string)$r->error);
    $c = $r->state->gardens[0][0];
    eq('a', $c['plant']); near($T, $c['planted_at']); near($T + 60, $c['ready_at']);
    eq(0, $r->state->seeds['a'] ?? 0, 'aucun stock pour graine gratuite');
    $s = mk($cat, $T, ['discovered' => ['a' => true, 'b' => true], 'seeds' => ['b' => 2]]);
    $r = Engine::plant($s, $cat, $T, 'b', 8, boom());
    ok($r->ok); eq(1, $r->state->seeds['b']); near($T + 180, $r->state->gardens[0][8]['ready_at']);
});
test('plant : ready_at fige a la plantation (upgrade posterieur sans effet)', function () use ($cat, $T) {
    $r = Engine::plant(mk($cat, $T, ['money' => 100, 'plants' => ['a' => 10]]), $cat, $T, 'a', 0);
    $u = Engine::buyUpgrade($r->state, $cat, $T + 1, 'a_speed');
    ok($u->ok, (string)$u->error);
    near($T + 60, $u->state->gardens[0][0]['ready_at'], 'inchange');
    $p = Engine::plant($u->state, $cat, $T + 1, 'a', 1);
    near($T + 1 + 54, $p->state->gardens[0][1]['ready_at'], 'nouvelle plantation = 54 s');
});
test('plant : erreurs', function () use ($cat, $T) {
    $s = mk($cat, $T, ['seeds' => ['b' => 5]]);
    eq('unknown_plant', Engine::plant($s, $cat, $T, 'zzz', 0)->error);
    eq('unknown_plant', Engine::plant($s, $cat, $T, '', 0)->error);
    eq('not_discovered', Engine::plant($s, $cat, $T, 'b', 0)->error, 'graines possedees mais non decouvert');
    foreach ([-1, 9, 100, PHP_INT_MAX, PHP_INT_MIN] as $cell) {
        eq('cell_out_of_range', Engine::plant($s, $cat, $T, 'a', $cell)->error, "cell $cell");
    }
    $full = mk($cat, $T, ['cells' => grid([0 => cellA($T)])]);
    eq('cell_occupied', Engine::plant($full, $cat, $T, 'a', 0)->error);
    $nos = mk($cat, $T, ['discovered' => ['a' => true, 'b' => true]]);
    eq('no_seed', Engine::plant($nos, $cat, $T, 'b', 0)->error, 'graine non possedee');
    $r = Engine::plant($nos, $cat, $T, 'b', 0);
    ok(!$r->ok && $r->state->gardens[0][0] === null && ($r->state->seeds['b'] ?? 0) === 0, 'pas d effet partiel');
});

// ---------- Engine : harvest / remove ----------
test('harvest : succes, double harvest, erreurs', function () use ($cat, $T) {
    $s = mk($cat, $T, ['cells' => grid([2 => cellA($T), 3 => cellA($T, false)])]);
    $r = Engine::harvest($s, $cat, $T, 2);
    ok($r->ok); eq(1, $r->state->plants['a']); eq(null, $r->state->gardens[0][2]);
    $r2 = Engine::harvest($r->state, $cat, $T, 2);
    ok(!$r2->ok); eq('cell_empty', $r2->error); eq(1, $r2->state->plants['a'], 'pas de double gain');
    $r3 = Engine::harvest($s, $cat, $T, 3);
    eq('not_mature', $r3->error); ok($r3->state->gardens[0][3] !== null, 'plante intacte');
    foreach ([-1, 9, 1 << 40] as $c) { eq('cell_out_of_range', Engine::harvest($s, $cat, $T, $c)->error, "cell $c"); }
    eq('cell_empty', Engine::harvest($s, $cat, $T, 0)->error);
});
test('harvest : inventory_full', function () use ($cat, $T) {
    $s = mk($cat, $T, ['plants' => ['a' => Rules::MAX_COUNT], 'cells' => grid([0 => cellA($T)])]);
    $r = Engine::harvest($s, $cat, $T, 0);
    ok(!$r->ok); eq('inventory_full', $r->error); ok($r->state->gardens[0][0] !== null, 'plante non perdue');
});
test('remove', function () use ($cat, $T) {
    $s = mk($cat, $T, ['cells' => grid([0 => cellA($T), 1 => cellA($T, false)])]);
    foreach ([0, 1] as $i) {
        $r = Engine::remove($s, $cat, $T, $i);
        ok($r->ok); eq(null, $r->state->gardens[0][$i]); eq(0, $r->state->plants['a'] ?? 0, 'rien recupere');
    }
    eq('cell_empty', Engine::remove($s, $cat, $T, 5)->error);
    eq('cell_out_of_range', Engine::remove($s, $cat, $T, 9)->error);
    eq('cell_out_of_range', Engine::remove($s, $cat, $T, -3)->error);
    $r = Engine::remove($s, $cat, $T, 0);
    eq('cell_empty', Engine::remove($r->state, $cat, $T, 0)->error, 'double remove');
});

// ---------- Engine : sell / buySeed ----------
test('sell', function () use ($cat, $T) {
    $s = mk($cat, $T, ['plants' => ['a' => 5, 'b' => 2], 'money' => 1]);
    $r = Engine::sell($s, $cat, $T, 'a', 3);
    ok($r->ok); eq(16, $r->state->money); eq(2, $r->state->plants['a']);
    eq('insufficient_plants', Engine::sell($s, $cat, $T, 'a', 6)->error);
    eq('unknown_plant', Engine::sell($s, $cat, $T, 'zzz', 1)->error);
    foreach ([0, -1, Rules::MAX_QTY + 1, PHP_INT_MAX, PHP_INT_MIN] as $q) {
        $r = Engine::sell($s, $cat, $T, 'a', $q);
        eq('invalid_quantity', $r->error, "qty $q");
        eq(1, $r->state->money, 'pas de changement'); eq(5, $r->state->plants['a']);
    }
    $r = Engine::sell($s, $cat, $T, 'a', 5); ok($r->ok); eq(0, $r->state->plants['a']);
    eq('insufficient_plants', Engine::sell($r->state, $cat, $T, 'a', 1)->error, 'double vente');
});
test('sell : plafond MAX_MONEY', function () use ($cat, $T) {
    $s = mk($cat, $T, ['plants' => ['b' => 1000], 'money' => Rules::MAX_MONEY - 5]);
    $r = Engine::sell($s, $cat, $T, 'b', 1000);
    ok($r->ok); eq(Rules::MAX_MONEY, $r->state->money);
});

// ---------- Engine : upgrades ----------
test('buyUpgrade : niveaux 1..5, couts, puis max_level', function () use ($cat, $T) {
    $s = mk($cat, $T, ['money' => 1000, 'plants' => ['a' => 100]]);
    $money = 1000; $plants = 100;
    for ($n = 1; $n <= 5; $n++) {
        $r = Engine::buyUpgrade($s, $cat, $T, 'a_speed');
        ok($r->ok, "niveau $n : " . (string)$r->error);
        $k = Rules::upgradeCost($cat, 'a_speed', $n); $money -= $k['money']; $plants -= $k['plants']['a'];
        eq($money, $r->state->money, "argent n=$n"); eq($plants, $r->state->plants['a'], "plantes n=$n");
        eq($n, $r->state->upgrades['a_speed']);
        $s = $r->state;
    }
    $r = Engine::buyUpgrade($s, $cat, $T, 'a_speed');
    ok(!$r->ok); eq('max_level', $r->error); eq(5, $r->state->upgrades['a_speed']); eq($money, $r->state->money);
});
test('buyUpgrade : erreurs, tout ou rien', function () use ($cat, $T) {
    eq('unknown_upgrade', Engine::buyUpgrade(mk($cat, $T), $cat, $T, 'zzz')->error);
    $r = Engine::buyUpgrade(mk($cat, $T, ['money' => 9, 'plants' => ['a' => 50]]), $cat, $T, 'a_speed');
    eq('insufficient_funds', $r->error); eq(9, $r->state->money); eq(50, $r->state->plants['a']); eq(0, $r->state->upgrades['a_speed'] ?? 0);
    $r = Engine::buyUpgrade(mk($cat, $T, ['money' => 500, 'plants' => ['a' => 1]]), $cat, $T, 'a_speed');
    eq('insufficient_plants', $r->error); eq(500, $r->state->money, 'argent non debite'); eq(1, $r->state->plants['a']);
    $r = Engine::buyUpgrade(mk($cat, $T, ['money' => 10, 'plants' => ['a' => 2]]), $cat, $T, 'a_speed');
    ok($r->ok, 'exact'); eq(0, $r->state->money); eq(0, $r->state->plants['a']);
});
test('invariants : jamais de negatif apres suite d actions aleatoires', function () use ($cat, $T) {
    mt_srand(42);
    $s = mk($cat, $T, ['money' => 50, 'plants' => ['a' => 5], 'discovered' => ['a' => true, 'b' => true], 'seeds' => ['b' => 3]]);
    $now = $T;
    for ($i = 0; $i < 400; $i++) {
        $now += mt_rand(0, 40);
        $cell = mt_rand(-2, 10);
        $r = match (mt_rand(0, 6)) {
            0 => Engine::plant($s, $cat, $now, ['a', 'b', 'c', 'x'][mt_rand(0, 3)], $cell, fn($a, $b) => mt_rand($a, $b)),
            1 => Engine::harvest($s, $cat, $now, $cell, fn($a, $b) => mt_rand($a, $b)),
            2 => Engine::remove($s, $cat, $now, $cell, fn($a, $b) => mt_rand($a, $b)),
            3 => Engine::sell($s, $cat, $now, ['a', 'b', 'c'][mt_rand(0, 2)], mt_rand(-1, 4), fn($a, $b) => mt_rand($a, $b)),
            4 => Engine::sell($s, $cat, $now, 'b', mt_rand(-1, 3), fn($a, $b) => mt_rand($a, $b)),
            5 => Engine::buyUpgrade($s, $cat, $now, 'a_speed', fn($a, $b) => mt_rand($a, $b)),
            default => new \Game\ActionResult(Engine::tick($s, $cat, $now, fn($a, $b) => mt_rand($a, $b)), true),
        };
        $s = $r->state;
        $bad = $s->money < 0;
        foreach ([$s->seeds, $s->plants, $s->upgrades] as $arr) { foreach ($arr as $v) { if ($v < 0) $bad = true; } }
        ok(!$bad, "negatif a l'iteration $i");
        eq(9, count($s->gardens[0]), 'taille grille');
        if ($bad) break;
    }
});

// ---------- GameState ----------
test('GameState new / roundtrip', function () use ($cat, $T) {
    $s = GameState::new($cat, $T);
    eq(0, $s->money); eq(3, $s->gridSize); eq(9, count($s->gardens[0]));
    ok($s->discovered['a'] === true && empty($s->discovered['b']), 'seule la plante de depart');
    $a = $s->toArray(); eq(\Game\GameState::VERSION, $a['v']);
    foreach (['money', 'seeds', 'plants', 'discovered', 'upgrades', 'grid_size', 'gardens', 'blueprints', 'mut_last'] as $k) { ok(array_key_exists($k, $a), "cle $k"); }
    $s2 = mk($cat, $T, ['money' => 42, 'cells' => grid([4 => cellA($T)])]);
    $r = GameState::fromArray($s2->toArray(), $cat, $T);
    eq(42, $r->money); eq('a', $r->gardens[0][4]['plant']);
});
test('GameState fromArray hostile', function () use ($cat, $T) {
    foreach ([null, 'x', 5, [], ['v' => 2], ['v' => 1, 'money' => 99], ['v' => '3'], ['money' => 5]] as $i => $raw) {
        $s = GameState::fromArray($raw, $cat, $T);
        eq(0, $s->money, "raw#$i"); eq(9, count($s->gardens[0]), "raw#$i");
    }
    $base = legacy5(GameState::new($cat, $T)->toArray());
    $h = fn(array $o) => GameState::fromArray(array_replace($base, $o), $cat, $T);
    eq(0, $h(['money' => '999'])->money, 'string numerique');
    eq(0, $h(['money' => -5])->money, 'negatif');
    eq(0, $h(['money' => NAN])->money, 'NaN');
    eq(0, $h(['money' => INF])->money, 'INF');
    ok($h(['money' => PHP_INT_MAX])->money <= Rules::MAX_MONEY, 'clamp money');
    ok($h(['plants' => ['a' => PHP_INT_MAX, 'zzz' => 3, 'b' => -4]])->plants['a'] <= Rules::MAX_COUNT, 'clamp plantes');
    $p = $h(['plants' => ['a' => PHP_INT_MAX, 'zzz' => 3, 'b' => -4]])->plants;
    ok(!array_key_exists('zzz', $p), 'id inconnu ignore'); eq(0, $p['b'] ?? 0, 'negatif => 0');
    eq(5, $h(['upgrades' => ['a_speed' => 999]])->upgrades['a_speed'], 'clamp max_level');
    eq(0, $h(['upgrades' => ['a_speed' => -3]])->upgrades['a_speed'] ?? 0);
    ok(($h(['discovered' => []])->discovered['a'] ?? false) === true, 'plante de depart toujours decouverte');
    eq(9, count($h(['cells' => [null, null]])->gardens[0]), 'longueur incorrecte => 9 vides');
    eq(null, $h(['cells' => grid([0 => ['plant' => 'zzz', 'planted_at' => $T, 'ready_at' => $T + 1]])])->gardens[0][0], 'plante inconnue en grille');
    $c = $h(['cells' => grid([0 => ['plant' => 'a', 'planted_at' => $T + 999, 'ready_at' => $T + 1e9]])])->gardens[0][0];
    ok($c === null || ($c['planted_at'] <= $T && $c['ready_at'] <= $T + 60 + 1e-6), 'planted_at futur / ready_at clampes');
    ok($h(['mut_last' => $T + 5000])->toArray()['mut_last'] <= $T, 'mutLast futur => now');
    ok(is_finite($h(['mut_last' => NAN])->toArray()['mut_last']));
    $g = $h(['grid_size' => 1000])->gridSize; ok($g >= 1 && $g <= Rules::MAX_GRID_SIZE, 'clamp grid');
    $c = $h(['cells' => grid([0 => ['plant' => 'a', 'planted_at' => $T, 'ready_at' => NAN]])])->gardens[0][0];
    ok($c === null || is_finite($c['ready_at']), 'ready_at NaN');
});

// ---------- Fanaison : Engine ----------
test('harvest : growing => not_mature, mature => ok, wilted => wilted (bornes exactes)', function () use ($cat, $T) {
    $c = mkc('a', $T, $T + 60, 600); // ready T+60, wilt T+660
    $s = mk($cat, $T, ['cells' => grid([0 => $c])]);
    eq('not_mature', Engine::harvest($s, $cat, $T + 59.999, 0, fn($a, $b) => MISS)->error);
    $r = Engine::harvest($s, $cat, $T + 60, 0, fn($a, $b) => MISS); ok($r->ok, 'pile a ready_at'); eq(1, $r->state->plants['a']);
    $r = Engine::harvest($s, $cat, $T + 659.999, 0, fn($a, $b) => MISS); ok($r->ok, 'wilt_at - eps');
    $r = Engine::harvest($s, $cat, $T + 660, 0, fn($a, $b) => MISS);
    ok(!$r->ok); eq('wilted', $r->error, 'pile a wilt_at => fanee');
    ok($r->state->gardens[0][0] !== null, 'plante fanee conservee'); eq(0, $r->state->plants['a'] ?? 0, 'rien recolte');
    eq('wilted', Engine::harvest($s, $cat, $T + 1e7, 0, fn($a, $b) => MISS)->error, 'tres longtemps apres');
});
test('harvest : ordre des erreurs (range -> empty -> not_mature -> wilted -> inventory_full)', function () use ($cat, $T) {
    $w = mk($cat, $T, ['plants' => ['a' => Rules::MAX_COUNT], 'cells' => grid([0 => mkc('a', $T - 5000, $T - 4000, 600)])]);
    eq('wilted', Engine::harvest($w, $cat, $T, 0)->error, 'fanee prime sur inventory_full');
    eq('cell_empty', Engine::harvest($w, $cat, $T, 1)->error);
    eq('cell_out_of_range', Engine::harvest($w, $cat, $T, 9)->error);
    $g = mk($cat, $T, ['plants' => ['a' => Rules::MAX_COUNT], 'cells' => grid([0 => cellA($T)])]);
    eq('inventory_full', Engine::harvest($g, $cat, $T, 0)->error, 'mure + inventaire plein');
});
test('remove sur plante fanee OK ; plant sur case occupee par une fanee => cell_occupied', function () use ($cat, $T) {
    $w = mk($cat, $T, ['cells' => grid([0 => mkc('a', $T - 5000, $T - 4000, 600)])]);
    $r = Engine::remove($w, $cat, $T, 0); ok($r->ok); eq(null, $r->state->gardens[0][0]); eq(0, $r->state->plants['a'] ?? 0);
    $r = Engine::plant($w, $cat, $T, 'a', 0); ok(!$r->ok); eq('cell_occupied', $r->error);
    $r2 = Engine::plant($r->state, $cat, $T, 'a', 0); eq('cell_occupied', $r2->error);
    $after = Engine::plant(Engine::remove($w, $cat, $T, 0)->state, $cat, $T, 'a', 0); ok($after->ok, 'replantable apres remove');
});
test('plant : ready_at et wilt_at figes (wilt = ready + wilt_seconds, non ameliorable)', function () use ($cat, $T) {
    $c = catalog(500, 30, 777);
    $r = Engine::plant(mk($c, $T), $c, $T, 'a', 0);
    near($T + 60, $r->state->gardens[0][0]['ready_at']); near($T + 60 + 777, $r->state->gardens[0][0]['wilt_at']);
    $s = mk($c, $T, ['money' => 100, 'plants' => ['a' => 10]]);
    $r = Engine::plant($s, $c, $T, 'a', 0);
    $u = Engine::buyUpgrade($r->state, $c, $T + 1, 'a_speed');
    near($T + 60 + 777, $u->state->gardens[0][0]['wilt_at'], 'upgrade sans effet sur la cellule existante');
    $p = Engine::plant($u->state, $c, $T + 1, 'a', 1);
    near($T + 1 + 54 + 777, $p->state->gardens[0][1]['wilt_at'], 'wilt_seconds constant malgre la pousse plus rapide');
});
test('une plante recoltee ne fane pas (inventaire) et la vente n est pas affectee', function () use ($cat, $T) {
    $s = mk($cat, $T, ['plants' => ['a' => 3]]);
    $r = Engine::sell($s, $cat, $T + 1e7, 'a', 3, boom()); ok($r->ok); eq(15, $r->state->money);
});

// ---------- GameState v4 ----------
test('fromArray : v3 / v2 / sans version => etat neuf (migration assumee)', function () use ($cat, $T) {
    $base = legacy5(GameState::new($cat, $T)->toArray());
    foreach ([3, 2, 1, 0, GameState::VERSION + 1, 99, -5, '4', '5', null, 4.0, 5.0, true, [], 'x'] as $v) {
        $raw = array_replace($base, ['v' => $v, 'money' => 999, 'cells' => grid([0 => cellA($T)])]);
        $s = GameState::fromArray($raw, $cat, $T);
        eq(0, $s->money, 'v=' . var_export($v, true) . ' repart a neuf'); eq(null, $s->gardens[0][0]);
    }
    $raw = array_replace($base, ['money' => 999]); unset($raw['v']);
    eq(0, GameState::fromArray($raw, $cat, $T)->money, 'sans v');
    eq(999, GameState::fromArray(array_replace($base, ['money' => 999]), $cat, $T)->money, 'v=5 conserve');
    eq(999, GameState::fromArray(array_replace($base, ['v' => 4, 'money' => 999]), $cat, $T)->money, 'v=4 MIGRE (conserve)');
});
test('fromArray : wilt_at absent/invalide/hors bornes', function () use ($cat, $T) {
    $base = legacy5(GameState::new($cat, $T)->toArray());
    $h = fn(array $cell) => GameState::fromArray(array_replace($base, ['cells' => grid([0 => $cell])]), $cat, $T)->gardens[0][0];
    $ok = ['plant' => 'a', 'planted_at' => $T - 10, 'ready_at' => $T + 50];
    eq(null, $h($ok), 'wilt_at absent => case videe');
    foreach (['x', null, [], NAN, INF, -INF, '123'] as $bad) { eq(null, $h($ok + ['wilt_at' => $bad]), 'wilt_at ' . var_export($bad, true)); }
    $c = $h($ok + ['wilt_at' => $T + 1e12]); near($T + 50 + 600, $c['wilt_at'], 'clamp haut = ready + wilt_seconds');
    $c = $h($ok + ['wilt_at' => $T - 1e12]); near($T + 51, $c['wilt_at'], 'clamp bas = ready_at + 1 (fenetre jamais vide)');
    $c = $h($ok + ['wilt_at' => $T + 50]); ok($c['wilt_at'] > $c['ready_at'], 'wilt_at == ready_at => fenetre non vide');
    $c = $h($ok + ['wilt_at' => $T + 300]); near($T + 300, $c['wilt_at'], 'valeur valide conservee');
    $c = $h(['plant' => 'a', 'planted_at' => $T - 10, 'ready_at' => $T + 1e9, 'wilt_at' => $T + 1e9 + 5]);
    ok($c !== null && $c['ready_at'] <= $T + 60 + 1e-6 && $c['wilt_at'] <= $c['ready_at'] + 600 + 1e-6, 'ready_at hostile clampe, wilt_at suit');
});
test('toArray/fromArray : aller-retour conserve wilt_at (aucune perte entre requetes)', function () use ($cat, $T) {
    $s = Engine::tick(plantedPair($cat, $T), $cat, $T + I, seqRng([HIT], $log));
    $r = GameState::fromArray($s->toArray(), $cat, $T + I);
    eq($s->gardens[0][4], $r->gardens[0][4], 'cellule mutee identique');
    near($s->toArray()['mut_last'], $r->toArray()['mut_last']);
    $r = GameState::fromArray(json_decode(json_encode($s->toArray()), true), $cat, $T + I);
    ok($r->gardens[0][4] !== null && $r->gardens[0][4]['plant'] === 'b', 'aller-retour JSON/session');
});

// ---------- Catalogue v4 ----------
test('validateCatalog : wilt_seconds et settings', function () use ($cat) {
    $try = function (array $c): bool { try { Rules::validateCatalog($c); return false; } catch (InvalidArgumentException) { return true; } };
    $c = $cat; unset($c['plants']['a']['wilt_seconds']); ok($try($c), 'wilt_seconds manquant');
    foreach ([0, -1, 1.5, '600', null, true] as $v) { $c = $cat; $c['plants']['b']['wilt_seconds'] = $v; ok($try($c), 'wilt_seconds=' . var_export($v, true)); }
    $c = $cat; $c['plants']['b']['wilt_seconds'] = 1; ok(!$try($c), 'wilt_seconds=1 accepte');
    ok(!$try($cat), 'settings absent accepte');
    foreach ([['mutation_interval' => 0, 'max_mutation_steps' => 1], ['mutation_interval' => 5, 'max_mutation_steps' => 0], ['mutation_interval' => 1.5, 'max_mutation_steps' => 3], ['mutation_interval' => 5], 'x'] as $st) {
        $c = $cat; $c['settings'] = $st; ok($try($c), 'settings invalide ' . json_encode($st));
    }
    $c = $cat; $c['settings'] = ['mutation_interval' => 5, 'max_mutation_steps' => 3]; ok(!$try($c), 'settings valide');
    eq(60, Rules::mutationInterval($cat), 'defaut 60'); eq(360, Rules::maxMutationSteps($cat), 'defaut 360');
    eq(5, Rules::mutationInterval($c)); eq(3, Rules::maxMutationSteps($c));
});
test('VRAI catalogue : valide, 60 s, 5 %, Trefle a 4 feuilles, wilt 600', function () {
    $real = \Http\Boot::catalog();
    eq(60, Rules::mutationInterval($real)); eq(700, $real['mutations']['clover_sandwich']['chance_bp']);
    eq('Four-Leaf Clover', $real['plants']['lucky_clover']['name']['en']);
    eq(600, $real['plants']['clover']['wilt_seconds']); eq(600, $real['plants']['lucky_clover']['wilt_seconds']);
    eq('sandwich', $real['mutations']['clover_sandwich']['pattern']['kind']); ok($real['mutations']['clover_sandwich']['pattern']['mature'] === true);
});
test('VRAI catalogue, integration : 2 trefles murs + case vide => mutation apres 61 s (load -> tick -> save -> load)', function () {
    $real = \Http\Boot::catalog();
    $T = 5000000.0;
    $arr = []; $session = [];
    $store = new \Http\SessionStateStore($session);
    $s = GameState::new($real, $T);
    foreach ([0, 2, 6, 8] as $i) { $s = Engine::plant($s, $real, $T, 'clover', $i, boom())->state; }
    $store->save($s);
    // ni mur : aucun test
    $s = Engine::tick($store->load($real, $T + 30), $real, $T + 30, boom()); $store->save($s);
    // maturite a T+60 ; pas global a T+60 (mutLast = T) : parents murs pile => teste
    $rngLog = []; $rng = function (int $a, int $b) use (&$rngLog): int { $rngLog[] = [$a, $b]; return 1; };
    $s = Engine::tick($store->load($real, $T + 61), $real, $T + 61, $rng); $store->save($s);
    $s = $store->load($real, $T + 61);
    eq(4, count($rngLog), '4 cases testees (1,3,5,7), pas le centre');
    foreach ([1, 3, 5, 7] as $i) { eq('lucky_clover', $s->gardens[0][$i]['plant'] ?? null, "case $i mutee"); }
    eq(null, $s->gardens[0][4]); ok(($s->discovered['lucky_clover'] ?? false) === true);
    near($T + 60, $s->gardens[0][1]['planted_at']); $lg = (int)$real['plants']['lucky_clover']['grow_seconds']; near($T + 60 + $lg, $s->gardens[0][1]['ready_at']); near($T + 60 + $lg + 600, $s->gardens[0][1]['wilt_at']);
    $v = \View\StateView::build($s, $real, $T + 61);
    eq('Four-Leaf Clover', $v['plants_catalog']->lucky_clover['name']);
    eq('growing', $v['grid']['cells'][1]['status']);
});

// ---------- StateView v4 ----------
test('StateView : status, wilt_at, mature, progress, server_time, wilt_seconds, message wilted', function () use ($T) {
    $real = \Http\Boot::catalog();
    $s = GameState::new($real, $T);
    $s = GameState::fromArray(array_replace($s->toArray(), ['gardens' => [grid([
        0 => mkc('clover', $T - 10, $T + 50, 600), 1 => mkc('clover', $T - 100, $T, 600), 2 => mkc('clover', $T - 700, $T - 600, 600), 3 => mkc('clover', $T - 700, $T - 601, 600),
    ])]]), $real, $T);
    $v = \View\StateView::build($s, $real, $T);
    eq($T, $v['server_time']);
    $c = $v['grid']['cells'];
    eq('growing', $c[0]['status']); eq(false, $c[0]['mature']); ok($c[0]['progress'] > 0 && $c[0]['progress'] < 1);
    eq('mature', $c[1]['status']); eq(true, $c[1]['mature']); eq(1.0, $c[1]['progress'], 'progress 1 si mure');
    eq('wilted', $c[2]['status'], 'pile a wilt_at'); eq(false, $c[2]['mature']); eq(1.0, $c[2]['progress'], 'progress 1 si fanee');
    eq('wilted', $c[3]['status']);
    ok(array_key_exists('wilt_at', $c[0]) && array_key_exists('ready_at', $c[0]) && array_key_exists('planted_at', $c[0]));
    near($T + 50 + 600, (float)$c[0]['wilt_at']);
    eq(null, $c[4]);
    eq(600, $v['plants_catalog']->clover['wilt_seconds']); eq(null, $v['plants_catalog']->lucky_clover['wilt_seconds'], 'masque tant que non decouverte');
    eq('???', $v['plants_catalog']->lucky_clover['name']);
    eq('The plant has withered.', \View\StateView::message('wilted'));
    ok(\View\StateView::message('wilted') !== \View\StateView::message('server_error'));
    $j = json_encode($v); ok($j !== false && !str_contains($j, 'NAN') && !str_contains($j, 'INF'), 'JSON valide');
});

// ---------- JS (node) ----------
test('JS : node --check de chaque module + tests purs (formatHMS, localStorage hostile, garde-fous)', function () use ($root) {
    $node = null;
    foreach (['node', 'C:\\Program Files\\nodejs\\node.exe'] as $cand) {
        $out = []; $rc = 1; @exec(escapeshellarg($cand) . ' --version 2>&1', $out, $rc);
        if ($rc === 0) { $node = $cand; break; }
    }
    if ($node === null) { echo "SKIP JS : node introuvable\n"; ok(true); return; }
    $files = array_merge(glob($root . '/public/js/*.js'), glob($root . '/public/js/*/*.js'));
    ok(count($files) >= 8, 'modules JS presents');
    foreach ($files as $f) {
        $out = []; exec(escapeshellarg($node) . ' --check ' . escapeshellarg($f) . ' 2>&1', $out, $rc);
        ok($rc === 0, 'node --check ' . basename($f) . ' ' . implode(' ', $out));
    }
    $out = []; exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js_unit.mjs') . ' 2>&1', $out, $rc);
    foreach ($out as $l) { if (str_starts_with($l, 'FAIL')) { ok(false, $l); } }
    ok($rc === 0, 'js_unit.mjs : ' . end($out));
    $out = []; exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js_v7.mjs') . ' 2>&1', $out, $rc);
    foreach ($out as $l) { if (str_starts_with($l, 'FAIL')) { ok(false, $l); } }
    ok($rc === 0, 'js_v7.mjs : ' . end($out));
    $out = []; exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js_v7b.mjs') . ' 2>&1', $out, $rc);
    foreach ($out as $l) { if (str_starts_with($l, 'FAIL')) { ok(false, $l); } }
    ok($rc === 0, 'js_v7b.mjs : ' . end($out));
    $out = []; exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/mobile_css.mjs') . ' 2>&1', $out, $rc);
    foreach ($out as $l) { if (str_starts_with($l, 'FAIL')) { ok(false, $l); } }
    ok($rc === 0, 'mobile_css.mjs : ' . end($out));
    $out = []; exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js_v8.mjs') . ' 2>&1', $out, $rc);
    foreach ($out as $l) { if (str_starts_with($l, 'FAIL')) { ok(false, $l); } }
    ok($rc === 0, 'js_v8.mjs : ' . end($out));
    $out = []; exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/static_smoke.mjs') . ' 2>&1', $out, $rc);
    foreach ($out as $l) { if (str_starts_with($l, 'FAIL')) { echo $l, "\n"; } }
    ok($rc === 0, 'static_smoke.mjs : ' . end($out));
});

// ---------- Source ----------
test('Source : Game/ sans time()/superglobales/echo/random_int, strict_types partout', function () use ($root) {
    foreach (glob($root . '/src/Game/*.php') as $f) {
        $c = (string)file_get_contents($f);
        ok(!preg_match('/\b(time|microtime|date|mt_rand|rand)\s*\(|\$_(SESSION|POST|GET|SERVER|COOKIE|REQUEST)\b|\becho\b|\bprint\b/', $c), basename($f) . ' fonction interdite');
        ok(str_contains($c, 'declare(strict_types=1)'), basename($f) . ' strict_types');
    }
    foreach (array_merge(glob($root . '/src/*/*.php'), glob($root . '/public/*.php')) as $f) {
        ok(str_contains((string)file_get_contents($f), 'declare(strict_types=1)'), basename($f) . ' strict_types');
    }
});
test('Source : JS sans innerHTML/eval/document.write/insertAdjacentHTML', function () use ($root) {
    $files = array_merge(glob($root . '/public/js/*.js'), glob($root . '/public/js/*/*.js'));
    ok(count($files) > 0, 'fichiers JS presents');
    foreach ($files as $f) {
        $c = (string)file_get_contents($f);
        ok(!preg_match('/\.(innerHTML|outerHTML)\s*=|insertAdjacentHTML|document\.write|\beval\s*\(|new\s+Function\s*\(/', $c), basename($f) . ' API dangereuse');
    }
});

// ---------- v5 ----------
require __DIR__ . '/v5.php';
require __DIR__ . '/v6.php';
require __DIR__ . '/v7.php';
require __DIR__ . '/v8.php';
require __DIR__ . '/v9.php';
require __DIR__ . '/v11.php';

// ---------- Classes optionnelles (ApiRequest, StateView) : testees si presentes ----------
if (is_file(__DIR__ . '/api_unit.php')) { require __DIR__ . '/api_unit.php'; }

// ---------- HTTP ----------
if (in_array('--http', $argv, true) || getenv('QA_HTTP')) {
    require __DIR__ . '/http.php';
}

$t = $GLOBALS['__t'];
echo "\nTests: {$t['pass']} assertions ok, {$t['fail']} echec(s)\n";
exit($t['fail'] > 0 ? 1 : 0);
