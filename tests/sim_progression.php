<?php
declare(strict_types=1);
// Simulateur de progression v9 (deterministe : RNG LCG a graine fixe, now injecte, vrai Engine).
// Usage : php tests/sim_progression.php [nbGraines=11] [horizonHeures=6]
// Joueur "raisonnable" actif toutes les 30 s : recolte, vend le surplus, achete (plan > grille > vitesse/graine/prix > 2e jardin),
// place les plantes selon le motif cible (variante 0, derive du catalogue : aucune disposition codee en dur).
// Sortie : temps de decouverte de chaque plante (minutes), medianes, ecart au jalon vise.
use Game\{GameState, Engine, Rules};

require_once dirname(__DIR__) . '/src/bootstrap.php';

$cat = \Http\Boot::catalog();
// Surcharges de valeurs sans toucher src/config : SIMOVR='{"plants.sunflower.sell_price":500,"mutations.sunflower_cross.blueprint.money":400}'
foreach ((array)json_decode((string)getenv("SIMOVR"), true) as $path => $val) {
    $ref = &$cat;
    foreach (explode(".", (string)$path) as $k) { $ref = &$ref[$k]; }
    $ref = $val; unset($ref);
}
$N = (int)($argv[1] ?? 11);
$SIMLOTUS = (bool)getenv('SIMLOTUS');   // etend le sim : marche, livraisons, plan lotus (jetons), motif 5x5 jusqu'au lotus
$HORIZON = (float)($argv[2] ?? ($SIMLOTUS ? 10 : 6)) * 3600;
const STEP = 30;
// Profil de joueur (SIMPROFILE) : frequence a laquelle il revient agir sur son jardin (le temps de jeu, lui, avance toujours par 30 s).
// opti = toutes les 30 s ; normal = toutes les 90 s ; novice = toutes les 3 min et n'achete pas les ameliorations de mutation.
$PROFILE = (string)(getenv('SIMPROFILE') ?: 'opti');
$ACT_EVERY = ['opti' => 1, 'normal' => 3, 'novice' => 6][$PROFILE] ?? 1;
$TARGET_MIN = ['lucky_clover' => 13, 'sunflower' => 58, 'moon_lily' => 110, 'golden_orchid' => 150];   // equilibrage 5 h (profil opti)
if ($SIMLOTUS) { $TARGET_MIN['celestial_lotus'] = 290; }   // profil opti ; normal ~340 min, novice ~410 min

function lcg(int $seed): callable {
    $x = $seed;
    return function (int $min, int $max) use (&$x): int {
        $x = ($x * 1103515245 + 12345) & 0x7fffffff;
        return $min + (int)(($x >> 8) % ($max - $min + 1));
    };
}

/** Variante 0 du motif : liste de [dr, dc, plantes[]] */
function patternCells(array $p): array {
    if (($p['kind'] ?? '') === 'sandwich') {
        return [[-1, 0, [$p['plant']]], [1, 0, [$p['plant']]]];
    }
    $out = [];
    foreach ($p['cells'] as $c) { $out[] = [$c['dr'], $c['dc'], (array)$c['plant']]; }
    return $out;
}

/** Plan de jardin pour une recette : [targetIdx, [idx => plantes[]]] ou null si la grille est trop petite. */
function layout(array $cells, int $size): ?array {
    $minR = 0; $minC = 0; $maxR = 0; $maxC = 0;
    foreach ($cells as [$dr, $dc]) { $minR = min($minR, $dr); $minC = min($minC, $dc); $maxR = max($maxR, $dr); $maxC = max($maxC, $dc); }
    $tr = -$minR; $tc = -$minC;
    if ($tr + $maxR >= $size || $tc + $maxC >= $size) { return null; }
    $sup = [];
    foreach ($cells as [$dr, $dc, $pl]) { $sup[($tr + $dr) * $size + ($tc + $dc)] = $pl; }
    return [$tr * $size + $tc, $sup];
}

function runSim(array $cat, int $seed, float $horizon): array {
    $SIMLOTUS_ON = (bool)getenv('SIMLOTUS');
    global $ACT_EVERY, $PROFILE;
    $stepNo = 0;
    $rng = lcg($seed);
    $t0 = 1000000.0;
    $now = $t0;
    $s = GameState::new($cat, $now);
    $order = array_slice(array_keys($cat['plants']), 0, (int)array_search('golden_orchid', array_keys($cat['plants']), true) + 1);   // le sim s'arrete a l'orchid
    $found = []; $events = []; $delivered = 0; $earned = 0;
    if (getenv('SIMLOTUS')) { $order = array_keys($cat['plants']); }
    $recipes = [];   // result => recipe id
    foreach ($cat['mutations'] as $rid => $m) { $recipes[$m['result']] = (string)$rid; }
    $recipeRank = array_flip(array_map('strval', array_keys($cat['mutations'])));
    $poor = false;
    $shops = [];   // plante => amelioration de vente de graines
    foreach ($cat['upgrades'] as $uid => $u) { if ($u['effect']['type'] === 'seed_shop') { $shops[$u['effect']['plant']] = (string)$uid; } }
    $shopMust = match ((string)getenv('SIMSHOP')) { '' => $PROFILE === 'novice' ? ['lucky_clover', 'sunflower'] : ['lucky_clover', 'sunflower', 'moon_lily'], 'all' => array_keys($shops), 'none' => [], default => explode(',', (string)getenv('SIMSHOP')) };
    $act = function (callable $f) use (&$s) { $r = $f($s); $s = $r->state; return $r->ok; };

    while ($now - $t0 < $horizon) {
        $now += STEP;
        if (getenv("SIMTL") && (int)(($now - $t0) / STEP) % max(2, (int)getenv("SIMTL")) === 0) { fwrite(STDERR, sprintf("t=%.0f money=%d plants=%s seeds=%s cells=%s\n", ($now-$t0)/60, $s->money, json_encode($s->plants), json_encode($s->seeds), json_encode(array_map(fn($c) => $c === null ? "_" : substr($c["plant"],0,3), $s->gardens[0])))); }
        if (getenv('SIMGARDENER')) { $off = []; for ($dr = -1; $dr <= 1; $dr++) { for ($dc = -1; $dc <= 1; $dc++) { $off[$dr . ':' . $dc] = 0; } } $s = $s->with(['cellCfg' => $off]); }
        $s = Engine::tick($s, $cat, $now, $rng);
        if (++$stepNo % $ACT_EVERY !== 0) { continue; }
        $size = $s->gridSize;
        // cible = prochaine plante non decouverte
        $next = null;
        foreach ($order as $pid) { if (!isset($s->discovered[$pid])) { $next = $pid; break; } }
        foreach ($order as $pid0) { if (isset($s->discovered[$pid0]) && !isset($found[$pid0])) { $found[$pid0] = ($now - $t0) / 60; } }
        if ($next === null) { break; }
        $rid = $recipes[$next] ?? null;
        $lay = null; $lay0 = null; $prev = null; $bpT = false;
        if ($rid !== null) {
            $lay0 = layout(patternCells($cat['mutations'][$rid]['pattern']), $size);
            $lay = in_array($rid, $s->blueprints, true) ? $lay0 : null;   // sans plan, le joueur ignore le motif
            $bpT = isset($cat['mutations'][$rid]['blueprint']['tokens']);
            $prev = $bpT ? (string)Rules::prevPlant($cat, $next) : (string)array_key_first($cat['mutations'][$rid]['blueprint']['plants']);
        }
        // plante a produire en priorite : celle qui manque au prochain achat obligatoire (plan, puis grille)
        $forced = null;
        $must = [];
        if ($rid !== null && !$bpT && $prev !== null && isset($s->discovered[$prev]) && !in_array($rid, $s->blueprints, true)) { $must = $cat["mutations"][$rid]["blueprint"]["plants"]; }
        if ($rid !== null && $lay0 === null && isset($cat["upgrades"]["grid_size"]) && Rules::levelUnlocked($cat, $s, 'grid_size', ($s->upgrades['grid_size'] ?? 0) + 1)) { $must = Rules::upgradeCost($cat, "grid_size", ($s->upgrades["grid_size"] ?? 0) + 1)["plants"]; }
        foreach ($must as $p => $q) { if (($s->plants[$p] ?? 0) < $q) { $forced = (string)$p; } }
        // 4x4 : des que l'argent est la, le joueur cultive expres la vieille plante demandee
        $g1 = isset($cat['upgrades']['grid_size']) && ($s->upgrades['grid_size'] ?? 0) === 0 && Rules::isUnlocked($cat, $s, 'grid_size') ? Rules::upgradeCost($cat, 'grid_size', 1) : null;
        if ($forced === null && $g1 !== null && $s->money >= $g1['money']) { foreach ($g1['plants'] as $p => $q) { if (($s->plants[$p] ?? 0) < $q) { $forced = (string)$p; } } }
        if ($forced === null && $SIMLOTUS_ON && isset($s->discovered['golden_orchid']) && !$s->market['open'] && ($s->plants['golden_orchid'] ?? 0) < ($cat['market']['open_cost']['golden_orchid'] ?? 5)) { $forced = 'golden_orchid'; }
        if ($forced === null && $SIMLOTUS_ON && ($s->market['customer'] ?? null) !== null) { foreach ($s->market['customer']['items'] as $it) { if (($s->plants[$it['plant']] ?? 0) < $it['qty']) { $forced = $it['plant']; break; } } }
        // Graines vendues plante par plante (seed_shop). SIMSHOP = plantes dont le bot vise la vente en priorite
        // (defaut : lucky_clover,sunflower ; "all" ou "none" ; les autres sont achetees des que le cout est reuni).
        $open = fn(string $p): bool => $cat['plants'][$p]['seed_free'] || Rules::seedShopOpen($cat, $s, $p);
        foreach ($shops as $p => $uid) {
            if (!isset($s->discovered[$p]) || $open($p) || !in_array($p, $shopMust, true)) { continue; }
            $cost = Rules::upgradeCost($cat, $uid, 1);
            if (($s->plants[$p] ?? 0) < $cost['plants'][$p]) { $forced = $p; } elseif ($s->money < $cost['money']) { $forced = null; $lay = null; }
            break;
        }
        // Vente fermee et pas assez de graines : elever la plante voulue en rejouant sa mutation (recursif sur les ingredients).
        $breed = [];
        $stock = function (string $p) use (&$s): int {
            $n = $s->seeds[$p] ?? 0;
            foreach ($s->gardens as $cs) { foreach ($cs as $c) { $n += ($c !== null && $c['plant'] === $p) ? 1 : 0; } }
            return $n;
        };
        $missing = function (array $l) use ($open, $stock): ?string {
            $need = [];
            foreach ($l[1] as $pl) { $need[$pl[0]] = ($need[$pl[0]] ?? 0) + 1; }
            foreach ($need as $p => $q) { if (!$open((string)$p) && $stock((string)$p) < $q) { return (string)$p; } }
            return null;
        };
        $want = null;
        if ($forced !== null) { if (!$open($forced) && ($s->seeds[$forced] ?? 0) < 1) { $want = $forced; } } elseif ($lay !== null) { $want = $missing($lay); }
        // ruine en plein motif : revenir au trefle gratuit jusqu'a pouvoir racheter une couronne de graines
        $poor = $next !== 'lucky_clover' && $s->money < ($poor ? 400 : 50);
        if ($poor && $want === null) { $lay = null; }
        $hold = $forced === null ? [] : [$forced => false];   // graines mises de cote pour le motif vise (pas de remplissage avec)
        while ($want !== null) {
            $hold[$want] ??= true;
            $forced = null;
            if ($want === 'lucky_clover') {   // trefles sur les lignes paires, cibles vides entre elles
                $sup = [];
                for ($i = 0; $i < $size * $size; $i++) {
                    if (intdiv($i, $size) % 2 === 0) { $sup[$i] = ['clover']; } elseif (($s->seeds['lucky_clover'] ?? 0) < 1 || $i % $size !== 0) { $breed[$i] = true; }
                }
                $lay = [-1, $sup];
                break;
            }
            $lay = layout(patternCells($cat['mutations'][$recipes[$want]]['pattern']), $size);
            if ($lay === null) { break; }
            $want = $missing($lay);
            if ($want === null) { $breed[$lay[0]] = true; }
        }
        // -- reserves pour achats
        $reserve = [];
        $need = function (array $pl) use (&$reserve) { foreach ($pl as $p => $q) { $reserve[$p] = max($reserve[$p] ?? 0, $q); } };
        // -- jardins
        foreach ($s->gardens as $g => $_) {
            $cells = $s->gardens[$g];
            $gs0 = $s->sizeOf((int)$g);
            foreach ($cells as $ci => $c) {
                $i = intdiv($ci, $gs0) * 100 + $ci % $gs0;   // case du motif : calcule pour le jardin 1, reporte ligne/colonne
                $i = intdiv($i, 100) >= $size || $i % 100 >= $size ? -2 - $ci : intdiv($i, 100) * $size + $i % 100;
                if (isset($breed[$i]) && ($c === null || Rules::status($c, $now) === 'growing')) { continue; }
                if ($breed !== [] && $c !== null && $c['plant'] !== 'clover' && Rules::status($c, $now) === 'growing') { continue; }
                $isTarget = $lay !== null && $i === $lay[0];
                $planned = $lay !== null ? ($lay[1][$i] ?? null) : null;
                // Graines du motif hors de portee pour l'instant : la case produit de l'argent en attendant (comme un vrai joueur).
                if ($planned !== null) {
                    $reach = false;
                    foreach ($planned as $pid) {
                        if (isset($s->discovered[$pid]) && ($cat['plants'][$pid]['seed_free'] || ($s->seeds[$pid] ?? 0) > 0 || ($open($pid) && $s->money >= (int)Rules::seedPrice($cat, $s, $pid)))) { $reach = true; }
                    }
                    if (!$reach && ($c === null || !in_array($c['plant'], $planned, true))) { $planned = null; }
                }
                if ($c !== null) {
                    $st = Rules::status($c, $now);
                    $wrong = $isTarget || ($planned !== null && !in_array($c['plant'], $planned, true));
                    if ($st === 'wilted') { $act(fn($x) => Engine::remove($x, $cat, $now, $ci, $rng, $g)); continue; }
                    if ($wrong) {
                        if ($st === 'mature') { $act(fn($x) => Engine::harvest($x, $cat, $now, $ci, $rng, $g)); }
                        else { $act(fn($x) => Engine::remove($x, $cat, $now, $ci, $rng, $g)); }
                        continue;
                    }
                    if ($planned !== null) {
                        // support : on le garde jusqu'au bord de la fanaison puis on replante
                        if ($st === 'mature' && $now >= $c['wilt_at'] - STEP * $ACT_EVERY) { $act(fn($x) => Engine::harvest($x, $cat, $now, $ci, $rng, $g)); }
                        else { continue; }
                    } elseif ($st === 'mature') {
                        $act(fn($x) => Engine::harvest($x, $cat, $now, $ci, $rng, $g));
                    } else { continue; }
                }
                if ($isTarget || isset($breed[$i])) { continue; }
                $s2 = $s->gardens[$g][$ci];
                if ($s2 !== null) { continue; }
                // plante a poser
                $choice = null;
                if ($planned !== null) {
                    foreach ($planned as $pid) {
                        if (!isset($s->discovered[$pid])) { continue; }
                        if ($cat['plants'][$pid]['seed_free'] || ($s->seeds[$pid] ?? 0) > 0) { $choice = $pid; break; }
                        $price = (int)Rules::seedPrice($cat, $s, $pid);
                        if ($open($pid) && $s->money >= $price && $price <= max(60, $s->money * 0.5)) {
                            $act(fn($x) => Engine::buySeed($x, $cat, $now, $pid, $rng));
                            if (($s->seeds[$pid] ?? 0) > 0) { $choice = $pid; break; }
                        }
                    }
                } else {
                    $best = null; $bv = -1.0;
                    if ($forced !== null && isset($s->discovered[$forced]) && ($cat["plants"][$forced]["seed_free"] || ($s->seeds[$forced] ?? 0) > 0 || ($open($forced) && $s->money >= (int)Rules::seedPrice($cat, $s, $forced)))) { $best = $forced; $bv = 1e9; }
                    foreach ($order as $pid) {
                        if (!isset($s->discovered[$pid])) { continue; }
                        $pd = $cat['plants'][$pid];
                        $gs = Rules::growSeconds($cat, $s, $pid);
                        $val = Rules::sellValue($cat, $s, $pid, 1) / ($gs + 60);
                        $free = $pd['seed_free'];
                        if (!$free && ($hold[$pid] ?? false)) { continue; }
                        $have = $s->seeds[$pid] ?? 0;
                        if (!$free && $have < 1) {
                            $price = (int)Rules::seedPrice($cat, $s, $pid);
                            // achat de graine pour le remplissage : seulement si confortable
                            if (!$open($pid) || $s->money < $price * 1.5) { continue; }
                            $val *= 0.5;
                        }
                        if ($val > $bv) { $bv = $val; $best = $pid; }
                    }
                    if ($best !== null) {
                        if (!$cat['plants'][$best]['seed_free'] && ($s->seeds[$best] ?? 0) < 1) { $act(fn($x) => Engine::buySeed($x, $cat, $now, $best, $rng)); }
                        $choice = $best;
                    }
                }
                if ($choice !== null) { $act(fn($x) => Engine::plant($x, $cat, $now, $choice, $ci, $rng, $g)); }
            }
        }
        // -- liste d'achats (priorite) : [kind, id, cout(money, plants), mustSave]
        $items = [];
        if ($rid !== null && $lay0 === null && isset($cat['upgrades']['grid_size']) && Rules::levelUnlocked($cat, $s, 'grid_size', ($s->upgrades['grid_size'] ?? 0) + 1)) {
            $items[] = ['up', 'grid_size', null, true];
        }
        if ($rid !== null && !$bpT && $prev !== null && isset($s->discovered[$prev]) && !in_array($rid, $s->blueprints, true)) {
            $b = $cat['mutations'][$rid]['blueprint'];
            $items[] = ['bp', 'bp' . ($recipeRank[$rid] + 1), ['money' => $b['money'], 'plants' => $b['plants']], true];
        }
        foreach (array_reverse($shops, true) as $p => $uid) {
            if (in_array($p, $shopMust, true)) { array_unshift($items, ['up', $uid, null, true]); } elseif ($shopMust !== []) { $items[] = ['up', $uid, null, false]; }
        }
        // Jardinier (SIMGARDENER=1) : achete en priorite, automatisation coupee partout (mesure du cout seul)
        if (getenv('SIMGARDENER') && isset($cat['upgrades']['gardener'])) { array_unshift($items, ['up', 'gardener', null, false]); }
        $byPlant = [];
        foreach ($cat['upgrades'] as $uid => $u) {
            $e = $u['effect'];
            $pl = $e['plant'] ?? (isset($e['recipe']) && $PROFILE !== 'novice' ? $cat['mutations'][$e['recipe']]['result'] : null);
            if ($pl === null) { continue; }
            $rank = ['grow_time_pct' => 0, 'seed_chance_pct' => 1, 'mutation_chance_bp' => 2, 'sell_price_pct' => 3][$e['type']] ?? null;
            if ($rank === null) { continue; }
            $byPlant[$pl][$rank][] = $uid;
        }
        foreach (array_reverse($order) as $pid) {
            if (!isset($s->discovered[$pid]) || !isset($byPlant[$pid])) { continue; }
            ksort($byPlant[$pid]);
            foreach ($byPlant[$pid] as $ids) { foreach ($ids as $uid) { $items[] = ['up', $uid, null, false]; } }
        }
        if (isset($cat['upgrades']['grid_size'])) { $items[] = ['up', 'grid_size', null, false]; }
        if (isset($cat['upgrades']['wilt_time']) && $PROFILE !== 'novice') { $items[] = ['up', 'wilt_time', null, false]; }
        if (isset($cat['upgrades']['second_garden'])) { $items[] = ['up', 'second_garden', null, false]; }
        if (isset($cat['upgrades']['second_garden_size'])) { $items[] = ['up', 'second_garden_size', null, false]; }
        // Argent mis de cote pour les graines du motif vise encore manquantes (le joueur n'achete pas d'amelioration avec).
        $seedBudget = 0;
        if ($lay !== null) {
            $short = [];
            foreach ($lay[1] as $pl) { $short[$pl[0]] = ($short[$pl[0]] ?? 0) + 1; }
            foreach ($short as $p => $q) {
                if ($cat['plants'][$p]['seed_free'] || !isset($s->discovered[$p]) || !$open((string)$p)) { continue; }
                $seedBudget += max(0, $q - $stock((string)$p)) * (int)Rules::seedPrice($cat, $s, (string)$p);
            }
        }
        $bought = 0;
        foreach ($items as [$kind, $id, $cost, $must]) {
            if ($kind === 'up') {
                if (!isset($cat['upgrades'][$id])) { continue; }
                $lv = $s->upgrades[$id] ?? 0;
                if ($lv >= $cat['upgrades'][$id]['max_level'] || !Rules::isUnlocked($cat, $s, $id)) { continue; }
                $cost = Rules::upgradeCost($cat, $id, $lv + 1);
            }
            $need($cost['plants']);
            $ok = $s->money >= $cost['money'];
            foreach ($cost['plants'] as $p => $q) { if (($s->plants[$p] ?? 0) < $q) { $ok = false; } }
            if ($ok && !$must && $s->money - $cost['money'] < $seedBudget) { $ok = false; }
            if ($ok && $bought < 6) {
                $before = $s->money;
                $r = $kind === 'bp' ? Engine::buyBlueprint($s, $cat, $now, $id, $rng) : Engine::buyUpgrade($s, $cat, $now, $id, $rng);
                $s = $r->state;
                if ($r->ok) {
                    $bought++;
                    $events[$kind === 'bp' ? 'plan:' . $id : $id . ':' . ($s->upgrades[$id] ?? '')] ??= ($now - $t0) / 60;
                }
            } elseif ($must) { break; }
        }
        // -- marche (SIMLOTUS) : ouverture, livraisons, achats (frequence 2, deals 3, attraction 1), puis plan lotus des 500 jetons
        if ($SIMLOTUS_ON && isset($s->discovered['golden_orchid']) && isset($cat['market'])) {
            if (!$s->market['open']) {
                $need($cat['market']['open_cost']);
                if ($act(fn($x) => Engine::openMarket($x, $cat, $now, $rng))) { $events['market_open'] ??= ($now - $t0) / 60; }
            } else {
                $cu = $s->market['customer'];
                if ($cu !== null) {
                    $r = Engine::deliver($s, $cat, $now, $rng);
                    if ($r->ok) { $s = $r->state; $delivered++; $earned += $r->reward; $events['first_delivery'] ??= ($now - $t0) / 60; }
                    else { $need(array_column($cu['items'], 'qty', 'plant')); }
                }
                $lotusRid = (string)array_key_last($cat['mutations']);
                $steps = [['market_frequency', 2], ['market_deals', 3], ['market_attraction', 1]];
                $planStep = ['plan'];
                $seq = getenv('SIMPLANFIRST') ? array_merge([$planStep], $steps) : array_merge($steps, [$planStep]);
                foreach ($seq as $st) {
                    if ($st[0] === 'plan') {
                        if (in_array($lotusRid, $s->blueprints, true) || isset($s->discovered['celestial_lotus'])) { continue; }
                        $r = Engine::buyBlueprint($s, $cat, $now, Rules::opaqueRecipe($cat, $lotusRid), $rng);
                        if ($r->ok) { $s = $r->state; $events['plan:lotus'] ??= ($now - $t0) / 60; continue; }
                        break;
                    }
                    if (Game\Market::up($s, $st[0]) >= $st[1]) { continue; }
                    $r = Engine::buyMarketUpgrade($s, $cat, $now, $st[0], $rng);
                    if ($r->ok) { $s = $r->state; continue; }
                    if ($r->error === 'insufficient_tokens') { break; }
                }
            }
        }
        // -- vente du surplus
        foreach ($s->plants as $pid => $q) {
            $keep = $reserve[$pid] ?? 0;
            if ($q > $keep) { $act(fn($x) => Engine::sell($x, $cat, $now, (string)$pid, $q - $keep, $rng)); }
        }
        foreach ($order as $pid) {
            if (isset($s->discovered[$pid]) && !isset($found[$pid])) { $found[$pid] = ($now - $t0) / 60; }
        }
    }
    if (getenv("SIMDBG")) { fwrite(STDERR, "seed $seed money=" . $s->money . " up=" . json_encode($s->upgrades) . " plants=" . json_encode($s->plants) . " seeds=" . json_encode($s->seeds) . " bp=" . json_encode($s->blueprints) . " g=" . count($s->gardens) . " size=" . $s->gridSize . "\n"); }
    $events['delivered'] = $delivered; $events['earned_tokens'] = $earned;
    return ["found" => $found, "events" => $events];
}

$res = [];
if (getenv("ONLYSEED")) { $r = runSim($cat, (int)getenv("ONLYSEED"), $HORIZON); echo json_encode($r["found"]), "\n"; exit; }
for ($i = 0; $i < $N; $i++) { $res[] = runSim($cat, 1000 + 7919 * $i, $HORIZON); }
function med(array $v): ?float { if ($v === []) { return null; } sort($v); $n = count($v); return $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2; }
$fail = false;
printf("%-14s %8s %8s %8s %6s  %s\n", 'plante', 'min', 'mediane', 'max', 'ok', 'cible [+-20%]');
foreach (array_keys($cat['plants']) as $pid) {
    $v = [];
    foreach ($res as $r) { if (isset($r['found'][$pid])) { $v[] = $r['found'][$pid]; } }
    if ($v === []) { printf("%-14s %8s %8s %8s %6d/%d\n", $pid, '-', '-', '-', 0, $N); if (isset($TARGET_MIN[$pid])) { $fail = true; } continue; }
    $m = med($v);
    $tg = $TARGET_MIN[$pid] ?? null;
    $in = $tg === null || ($m >= $tg * 0.8 && $m <= $tg * 1.2 && count($v) === $N);
    if (!$in) { $fail = true; }
    printf("%-14s %8.1f %8.1f %8.1f %4d/%d  %s\n", $pid, min($v), $m, max($v), count($v), $N, $tg === null ? '(depart)' : ($tg . ' ' . ($in ? 'OK' : 'HORS TOLERANCE')));
}
$keys = [];
foreach ($res as $r) { foreach ($r['events'] as $k => $_) { $keys[$k] = true; } }
echo "\njalons secondaires (mediane, min) :\n";
foreach (array_keys($keys) as $k) {
    if (!preg_match('/^(plan:|seed_shop|[a-z_]+_shop|grid_size|second_garden|gardener|market_open|first_delivery|delivered|earned_tokens)/', $k)) { continue; }
    $v = [];
    foreach ($res as $r) { if (isset($r['events'][$k])) { $v[] = $r['events'][$k]; } }
    printf("  %-18s %7.1f  (%d/%d)\n", $k, med($v), count($v), $N);
}
exit($fail ? 1 : 0);
