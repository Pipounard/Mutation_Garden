<?php
declare(strict_types=1);

namespace Game;

final class Engine
{
    /**
     * Avance le temps par pas de mutation (60 s). À chaque pas t, dans cet ordre :
     *   1. mutations (règles inchangées, sur l'instantané du jardin) ;
     *   2. Jardinier : récolte les plantes mûres à t de sa zone puis replante avec une graine du stock.
     * Même fenêtre de rattrapage que les mutations (max_mutation_steps). Déterministe pour un RNG donné.
     *   3. marché : étape distincte, exécutée à chaque tick (hors des retours précoces des mutations).
     */
    public static function tick(GameState $s, array $cat, float $now, ?callable $rng = null): GameState
    {
        if (!is_finite($now)) {
            return $s;
        }
        return self::marketStep(self::mutationPhase($s, $cat, $now, $rng), $cat, $now, $rng);
    }

    /** Un seul client au plus, arrivé à $now (jamais de rattrapage ni de boucle) ; marché fermé : aucun tirage. */
    private static function marketStep(GameState $s, array $cat, float $now, ?callable $rng): GameState
    {
        if (!Market::isOpen($cat, $s) || $s->market['customer'] !== null || $now < $s->market['next_at']) {
            return $s;
        }
        $m = $s->market;
        $c = Market::generate($cat, $s, $now, $rng ?? 'random_int');
        if ($c === null) {
            $m['next_at'] = $now + Market::delay($cat, $s);
            return $s->with(['market' => $m]);
        }
        $m['customer'] = $c;
        $m['serial'] = $c['id'];
        if ($c['type'] === 'vip' || $c['type'] === 'golden') {
            $m['stats']['vip_seen'] = min(Market::MAX_STAT, $m['stats']['vip_seen'] + 1);
        }
        return $s->with(['market' => $m]);
    }

    private static function mutationPhase(GameState $s, array $cat, float $now, ?callable $rng): GameState
    {
        if ($now < $s->mutLast) {
            return $s->with(['mutLast' => $now]);
        }
        $interval = Rules::mutationInterval($cat);
        $steps = (int)floor(($now - $s->mutLast) / $interval);
        if ($steps < 1) {
            return $s;
        }
        $newLast = $s->mutLast + $steps * $interval;
        $stats = Stats::played($s->stats, $steps, $interval);
        $zone = Rules::gardenerZone($cat, $s);
        if ($cat['mutations'] === [] && $zone === []) {
            return $s->with(['mutLast' => $newLast, 'stats' => $stats]);
        }
        $rng ??= 'random_int';
        $gardens = $s->gardens;
        $disc = $s->discovered;
        $plants = $s->plants;
        $seeds = $s->seeds;
        $gpos = Rules::gardenerPos($cat, $s);
        $from = max(1, $steps - Rules::maxMutationSteps($cat) + 1);
        for ($k = $from; $k <= $steps; $k++) {
            $t = $s->mutLast + $k * $interval;
            foreach ($gardens as $g => $cells) {
                $size = $s->sizeOf($g);
                $snapshot = $cells;
                foreach (Rules::mutationCandidates($cat, $snapshot, $size, $t) as $cand) {
                    $idx = $cand['cell'];
                    if ($cells[$idx] !== null) {
                        continue;
                    }
                    $r = $cat['mutations'][$cand['recipe']];
                    if ($rng(1, 10000) <= Rules::mutationChanceBp($cat, $s, $cand['recipe'])) {
                        $res = $r['result'];
                        $cells[$idx] = Rules::newCell($cat, $s, $res, $t, Rules::ORIGIN_MUTATION);
                        $disc[$res] = true;
                        $stats = Stats::found(Stats::plant($stats, $res, ['mutated' => 1]), $res, $t);
                    }
                }
                $gardens[$g] = $cells;
            }
            if ($gpos !== null) {
                $gardens[$gpos['g']] = self::gardenerStep($s, $cat, $t, $gardens[$gpos['g']], $gpos['g'], $zone, $plants, $seeds, $rng, $stats);
            }
        }
        return $s->with(['gardens' => $gardens, 'discovered' => $disc, 'plants' => $plants, 'seeds' => $seeds, 'mutLast' => $newLast, 'stats' => $stats]);
    }

    /** Un passage du Jardinier à l'instant $t sur les cases de sa zone (stock modifié par référence). */
    private static function gardenerStep(GameState $s, array $cat, float $t, array $cells, int $g, array $zone, array &$plants, array &$seeds, callable $rng, array &$stats): array
    {
        $cleans = Rules::gardenerCleans($cat, $s);
        foreach ($zone as $idx) {
            $c = $cells[$idx] ?? null;
            $status = $c === null ? null : Rules::status($c, $t);
            $cfg = Rules::cellCfg($s, $g, $idx);
            if ($status === 'wilted' && $cleans) {
                // plante fanée : retirée sans rien rapporter, même là où la récolte auto est coupée
                $stats = Stats::plant($stats, $c['plant'], ['lost' => 1]);
            } elseif ($status === 'mature' && ($cfg & Rules::CFG_HARVEST) !== 0 && ($plants[$c['plant']] ?? 0) < Rules::MAX_COUNT) {
                $won = self::collect($cat, $s, $c, $plants, $seeds, $rng);
                $stats = Stats::plant($stats, $c['plant'], ['auto' => 1, 'seeds_won' => $won === true ? 1 : 0]);
            } else {
                continue;
            }
            $cells[$idx] = null;
            if (($cfg & Rules::CFG_REPLANT) === 0) {
                continue;
            }
            $pid = $c['plant'];
            if (!$cat['plants'][$pid]['seed_free']) {
                if (($seeds[$pid] ?? 0) < 1) {
                    continue;
                }
                $seeds[$pid]--;
            }
            $cells[$idx] = Rules::newCell($cat, $s, $pid, $t);
            $stats = Stats::plant($stats, $pid, ['planted' => 1]);
        }
        return $cells;
    }

    /**
     * Récolte d'une plante mûre (commune au joueur et au Jardinier) : +1 au stock, graine selon l'origine et la chance.
     * @return ?bool graine obtenue (null pour une plante à graines gratuites)
     */
    private static function collect(array $cat, GameState $s, array $c, array &$plants, array &$seeds, callable $rng): ?bool
    {
        $plants[$c['plant']] = ($plants[$c['plant']] ?? 0) + 1;
        if ($cat['plants'][$c['plant']]['seed_free']) {
            return null;
        }
        if (($c['origin'] ?? Rules::ORIGIN_SEED) === Rules::ORIGIN_MUTATION) {
            $won = true;
        } else {
            $p = (int)Rules::seedChancePct($cat, $s, $c['plant']);
            $won = $p >= 100 ? true : ($p <= 0 ? false : $rng(1, 100) <= $p);
        }
        $have = $seeds[$c['plant']] ?? 0;
        if ($won && $have < Rules::MAX_COUNT) {
            $seeds[$c['plant']] = $have + 1;
            return true;
        }
        return false;
    }

    private static function fail(GameState $s, string $err): ActionResult
    {
        return new ActionResult($s, false, $err);
    }

    private static function cellError(GameState $s, int $cell, int $garden = 0): ?string
    {
        if ($garden < 0 || $garden >= count($s->gardens)) {
            return 'garden_out_of_range';
        }
        return ($cell < 0 || $cell >= count($s->gardens[$garden])) ? 'cell_out_of_range' : null;
    }

    public static function plant(GameState $s, array $cat, float $now, string $plantId, int $cell, ?callable $rng = null, int $garden = 0): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if (!isset($cat['plants'][$plantId])) {
            return self::fail($s, 'unknown_plant');
        }
        if (!isset($s->discovered[$plantId])) {
            return self::fail($s, 'not_discovered');
        }
        if ($e = self::cellError($s, $cell, $garden)) {
            return self::fail($s, $e);
        }
        if ($s->gardens[$garden][$cell] !== null) {
            return self::fail($s, 'cell_occupied');
        }
        $free = $cat['plants'][$plantId]['seed_free'];
        $seeds = $s->seeds;
        if (!$free) {
            if (($seeds[$plantId] ?? 0) < 1) {
                return self::fail($s, 'no_seed');
            }
            $seeds[$plantId]--;
        }
        $gardens = $s->gardens;
        $gardens[$garden][$cell] = Rules::newCell($cat, $s, $plantId, $now);
        return new ActionResult($s->with(['seeds' => $seeds, 'gardens' => $gardens, 'stats' => Stats::plant($s->stats, $plantId, ['planted' => 1])]), true);
    }

    public static function harvest(GameState $s, array $cat, float $now, int $cell, ?callable $rng = null, int $garden = 0): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if ($e = self::cellError($s, $cell, $garden)) {
            return self::fail($s, $e);
        }
        $c = $s->gardens[$garden][$cell];
        if ($c === null) {
            return self::fail($s, 'cell_empty');
        }
        $st = Rules::status($c, $now);
        if ($st === 'growing') {
            return self::fail($s, 'not_mature');
        }
        if ($st === 'wilted') {
            return self::fail($s, 'wilted');
        }
        $plants = $s->plants;
        if (($plants[$c['plant']] ?? 0) >= Rules::MAX_COUNT) {
            return self::fail($s, 'inventory_full');
        }
        $seeds = $s->seeds;
        $seedGained = self::collect($cat, $s, $c, $plants, $seeds, $rng ?? 'random_int');
        $gardens = $s->gardens;
        $gardens[$garden][$cell] = null;
        $stats = Stats::plant($s->stats, $c['plant'], ['harvested' => 1, 'seeds_won' => $seedGained === true ? 1 : 0]);
        return new ActionResult($s->with(['plants' => $plants, 'gardens' => $gardens, 'seeds' => $seeds, 'stats' => $stats]), true, null, $seedGained);
    }

    public static function remove(GameState $s, array $cat, float $now, int $cell, ?callable $rng = null, int $garden = 0): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if ($e = self::cellError($s, $cell, $garden)) {
            return self::fail($s, $e);
        }
        $c = $s->gardens[$garden][$cell];
        if ($c === null) {
            return self::fail($s, 'cell_empty');
        }
        $gardens = $s->gardens;
        $gardens[$garden][$cell] = null;
        $stats = Stats::plant($s->stats, $c['plant'], [Rules::status($c, $now) === 'wilted' ? 'lost' : 'pulled' => 1]);
        return new ActionResult($s->with(['gardens' => $gardens, 'stats' => $stats]), true);
    }

    /** Hard reset : partie neuve, aucun RNG, l'ancien état n'est pas lu. */
    public static function reset(array $cat, float $now): ActionResult
    {
        return new ActionResult(GameState::new($cat, $now), true);
    }

    public static function sell(GameState $s, array $cat, float $now, string $plantId, int $qty, ?callable $rng = null): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if (!isset($cat['plants'][$plantId])) {
            return self::fail($s, 'unknown_plant');
        }
        if ($qty < 1 || $qty > Rules::MAX_QTY) {
            return self::fail($s, 'invalid_quantity');
        }
        if (($s->plants[$plantId] ?? 0) < $qty) {
            return self::fail($s, 'insufficient_plants');
        }
        $plants = $s->plants;
        $plants[$plantId] -= $qty;
        $gain = Rules::sellValue($cat, $s, $plantId, $qty);
        $money = min(Rules::MAX_MONEY, $s->money + $gain);
        return new ActionResult($s->with(['plants' => $plants, 'money' => $money, 'stats' => Stats::sale($s->stats, $plantId, $qty, $gain, $money)]), true);
    }

    /** Vend tout le stock d'une plante : la quantité est celle du serveur, récoltes du Jardinier comprises. */
    public static function sellAll(GameState $s, array $cat, float $now, string $plantId, ?callable $rng = null): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if (!isset($cat['plants'][$plantId])) {
            return self::fail($s, 'unknown_plant');
        }
        $qty = $s->plants[$plantId] ?? 0;
        if ($qty < 1) {
            return self::fail($s, 'insufficient_plants');
        }
        $plants = $s->plants;
        $plants[$plantId] = 0;
        $gain = Rules::sellValue($cat, $s, $plantId, $qty);
        $money = min(Rules::MAX_MONEY, $s->money + $gain);
        return new ActionResult($s->with(['plants' => $plants, 'money' => $money, 'stats' => Stats::sale($s->stats, $plantId, $qty, $gain, $money)]), true);
    }

    /** $qty : nombre exact de graines (tout ou rien), ou 'max' = autant que l'argent et le stock le permettent. */
    public static function buySeed(GameState $s, array $cat, float $now, string $plantId, ?callable $rng = null, int|string $qty = 1): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if (!isset($cat['plants'][$plantId])) {
            return self::fail($s, 'unknown_plant');
        }
        if (!isset($s->discovered[$plantId])) {
            return self::fail($s, 'not_discovered');
        }
        $price = $cat['plants'][$plantId]['seed_free'] ? null : Rules::seedPrice($cat, $s, $plantId);
        if ($price === null) {
            return self::fail($s, 'not_for_sale');
        }
        if (!Rules::seedShopOpen($cat, $s, $plantId)) {
            return self::fail($s, 'seed_shop_locked');
        }
        $room = Rules::MAX_COUNT - ($s->seeds[$plantId] ?? 0);
        if ($room <= 0) {
            return self::fail($s, 'inventory_full');
        }
        if ($qty === 'max') {
            $n = min($room, $price > 0 ? intdiv($s->money, $price) : $room);
        } elseif (is_int($qty) && $qty >= 1) {
            if ($qty > $room) {
                return self::fail($s, 'inventory_full');
            }
            $n = $qty;
        } else {
            return self::fail($s, 'insufficient_funds');
        }
        $total = $price * $n;
        if ($n < 1 || $s->money < $total) {
            return self::fail($s, 'insufficient_funds');
        }
        $seeds = $s->seeds;
        $seeds[$plantId] = ($seeds[$plantId] ?? 0) + $n;
        $stats = Stats::plant(Stats::total($s->stats, ['spent_seeds' => $total]), $plantId, ['seeds_bought' => $n]);
        return new ActionResult($s->with(['money' => $s->money - $total, 'seeds' => $seeds, 'stats' => $stats]), true);
    }

    public static function buyUpgrade(GameState $s, array $cat, float $now, string $upgradeId, ?callable $rng = null): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if (!isset($cat['upgrades'][$upgradeId])) {
            return self::fail($s, 'unknown_upgrade');
        }
        $up = $cat['upgrades'][$upgradeId];
        $level = $s->upgrades[$upgradeId] ?? 0;
        if ($level === 0 && !Rules::isUnlocked($cat, $s, $upgradeId)) {
            return self::fail($s, 'locked');
        }
        if ($level >= Rules::effectiveMaxLevel($cat, $s, $upgradeId)) {
            return self::fail($s, 'max_level');
        }
        if (!Rules::levelUnlocked($cat, $s, $upgradeId, $level + 1)) {
            return self::fail($s, 'locked');
        }
        $cost = Rules::upgradeCost($cat, $upgradeId, $level + 1);
        if ($s->money < $cost['money']) {
            return self::fail($s, 'insufficient_funds');
        }
        $plants = $s->plants;
        foreach ($cost['plants'] as $pid => $q) {
            if (($plants[$pid] ?? 0) < $q) {
                return self::fail($s, 'insufficient_plants');
            }
        }
        foreach ($cost['plants'] as $pid => $q) {
            $plants[$pid] -= $q;
        }
        $ups = $s->upgrades;
        $ups[$upgradeId] = $level + 1;
        $stats = Stats::used(Stats::total($s->stats, ['spent_upgrades' => $cost['money'], 'upgrades_bought' => 1]), $cost['plants']);
        $changes = ['money' => $s->money - $cost['money'], 'plants' => $plants, 'upgrades' => $ups, 'stats' => $stats];
        $type = $up['effect']['type'];
        if ($type === 'grid_size') {
            $new = Rules::gridSizeFor($cat, $ups);
            $changes['gridSize'] = $new;
            $changes['gardens'] = [Rules::remapCells($s->gardens[0], $s->gridSize, $new)] + $s->gardens;
        } elseif ($type === 'second_grid_size') {
            if (isset($s->gardens[1])) {
                $changes['gardens'] = [1 => Rules::remapCells($s->gardens[1], $s->sizeOf(1), Rules::secondGridSizeFor($cat, $ups))] + $s->gardens;
                ksort($changes['gardens']);
            }
        } elseif ($type === 'extra_garden') {
            $g = $s->gardens;
            while (count($g) < Rules::gardenCountFor($cat, $ups)) {
                $g[] = array_fill(0, Rules::secondGridSizeFor($cat, $ups) ** 2, null);
            }
            $changes['gardens'] = $g;
        }
        if ($type === 'wilt_time_pct') {
            $ns = $s->with($changes);
            $changes['gardens'] = array_map(static fn(array $g): array => array_map(static function (?array $c) use ($cat, $ns, $now): ?array {
                if ($c !== null && $now < $c['wilt_at']) {
                    $c['wilt_at'] = $c['ready_at'] + Rules::wiltSeconds($cat, $ns, $c['plant']);
                }
                return $c;
            }, $g), $s->gardens);
        }
        return new ActionResult($s->with($changes), true);
    }

    /** Déplace le Jardinier (gratuit, ne touche ni aux plantes ni aux configurations). */
    public static function moveGardener(GameState $s, array $cat, float $now, int $cell, ?callable $rng = null, int $garden = 0): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if (Rules::gardenerLevel($cat, $s) < 1) {
            return self::fail($s, 'gardener_locked');
        }
        if ($e = self::cellError($s, $cell, $garden)) {
            return self::fail($s, $e);
        }
        $n = $s->sizeOf($garden);
        return new ActionResult($s->with(['gardener' => ['g' => $garden, 'r' => intdiv($cell, $n), 'c' => $cell % $n]]), true);
    }

    /** Règle la récolte / replantation automatiques d'une case de sa zone (la config appartient au Jardinier et le suit). */
    public static function configureCell(GameState $s, array $cat, float $now, int $cell, bool $harvest, bool $replant, ?callable $rng = null, int $garden = 0): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if (Rules::gardenerLevel($cat, $s) < 1) {
            return self::fail($s, 'gardener_locked');
        }
        if ($e = self::cellError($s, $cell, $garden)) {
            return self::fail($s, $e);
        }
        // seules les cases de sa zone se règlent ; la clé est relative au Jardinier
        $key = Rules::cfgKey($s, $garden, $cell);
        if ($key === null || !in_array($cell, Rules::gardenerZone($cat, $s), true)) {
            return self::fail($s, 'cell_out_of_range');
        }
        $val = ($harvest ? Rules::CFG_HARVEST : 0) | ($replant ? Rules::CFG_REPLANT : 0);
        $cfg = $s->cellCfg;
        if ($val === Rules::CFG_DEFAULT) {
            unset($cfg[$key]);
        } else {
            $cfg[$key] = $val;
        }
        return new ActionResult($s->with(['cellCfg' => $cfg]), true);
    }

    public static function openMarket(GameState $s, array $cat, float $now, ?callable $rng = null): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if (Market::isOpen($cat, $s)) {
            return self::fail($s, 'market_open');
        }
        if (!Market::unlocked($cat, $s)) {
            return self::fail($s, 'market_locked');
        }
        $plants = $s->plants;
        foreach ($cat['market']['open_cost'] as $pid => $q) {
            if (($plants[$pid] ?? 0) < $q) {
                return self::fail($s, 'insufficient_plants');
            }
        }
        foreach ($cat['market']['open_cost'] as $pid => $q) {
            $plants[$pid] -= $q;
        }
        $m = Market::fresh($cat);
        $m['open'] = true;
        $m['next_at'] = $now + (float)$cat['market']['first_delay'];
        return new ActionResult($s->with(['plants' => $plants, 'tokens' => 0, 'market' => $m, 'stats' => Stats::used($s->stats, $cat['market']['open_cost'])]), true);
    }

    /** Livre la commande en cours (tout ou rien) ; idempotent : le 2e appel trouve customer === null. */
    public static function deliver(GameState $s, array $cat, float $now, ?callable $rng = null): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if (!Market::isOpen($cat, $s)) {
            return self::fail($s, 'market_locked');
        }
        $c = $s->market['customer'];
        if ($c === null) {
            return self::fail($s, 'no_customer');
        }
        if (!Market::canDeliver($s, $c)) {
            return self::fail($s, 'insufficient_plants');
        }
        $rng ??= 'random_int';
        $perfect = $rng(1, 10000) <= (int)$cat['market']['perfect_bp'];
        $streak = Market::nextStreak($cat, $s, $c, $now);
        $reward = Market::reward($cat, $s, $c, $perfect, Market::streakBp($streak));
        $plants = $s->plants;
        foreach ($c['items'] as $it) {
            $plants[$it['plant']] -= $it['qty'];
        }
        $m = $s->market;
        $m['customer'] = null;
        $m['next_at'] = $now + Market::delay($cat, $s);
        $m['last_deliver_at'] = $now;
        $m['streak'] = $streak;
        $m['best_streak'] = max($m['best_streak'], $streak);
        $m['rep'] = min(Market::MAX_REP, $m['rep'] + (int)$cat['market']['types'][$c['type']]['rep'] + ($perfect ? 1 : 0));
        $m['stats']['delivered'] = min(Market::MAX_STAT, $m['stats']['delivered'] + 1);
        $m['stats']['earned'] = min(Rules::MAX_MONEY, $m['stats']['earned'] + $reward);
        $r = new ActionResult($s->with(['plants' => $plants, 'tokens' => min(Rules::MAX_TOKENS, $s->tokens + $reward), 'market' => $m, 'stats' => Stats::used($s->stats, array_column($c['items'], 'qty', 'plant'))]), true);
        $r->reward = $reward;
        $r->perfect = $perfect;
        return $r;
    }

    /** Achat d'amélioration du marché ($mastery = false) ou de Mastery ($mastery = true, ids à clé family). */
    public static function buyMarketUpgrade(GameState $s, array $cat, float $now, string $id, ?callable $rng = null, bool $mastery = false): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        if (!Market::isOpen($cat, $s)) {
            return self::fail($s, 'market_locked');
        }
        $u = $cat['market']['upgrades'][$id] ?? null;
        if ($u === null || isset($u['family']) !== $mastery) {
            return self::fail($s, 'unknown_upgrade');
        }
        if (Market::level($cat, $s) < $u['min_rep']) {
            return self::fail($s, 'locked');
        }
        if ($mastery && !Market::masteryUnlocked($cat, $s, $u['family'])) {
            return self::fail($s, 'locked');
        }
        $lvl = Market::up($s, $id);
        if ($lvl >= $u['max_level']) {
            return self::fail($s, 'max_level');
        }
        $cost = (int)$u['costs'][$lvl];
        if ($s->tokens < $cost) {
            return self::fail($s, 'insufficient_tokens');
        }
        $m = $s->market;
        $m['ups'][$id] = $lvl + 1;
        return new ActionResult($s->with(['tokens' => $s->tokens - $cost, 'market' => $m, 'stats' => Stats::total($s->stats, ['tokens_spent' => $cost, 'upgrades_bought' => 1])]), true);
    }

    /** Plan payé en jetons : plante précédente découverte ET marché ouvert. */
    private static function buyTokenBlueprint(GameState $s, array $cat, string $rid, array $m): ActionResult
    {
        $prev = Rules::prevPlant($cat, $m['result']);
        if ($prev === null || !isset($s->discovered[$prev]) || !Market::isOpen($cat, $s)) {
            return self::fail($s, 'blueprint_locked');
        }
        if (in_array($rid, $s->blueprints, true)) {
            return self::fail($s, 'blueprint_owned');
        }
        $cost = (int)$m['blueprint']['tokens'];
        if ($s->tokens < $cost) {
            return self::fail($s, 'insufficient_tokens');
        }
        $owned = [];
        foreach ($cat['mutations'] as $id => $_) {
            if ((string)$id === $rid || in_array((string)$id, $s->blueprints, true)) {
                $owned[] = (string)$id;
            }
        }
        return new ActionResult($s->with(['tokens' => $s->tokens - $cost, 'blueprints' => $owned, 'stats' => Stats::total($s->stats, ['tokens_spent' => $cost])]), true);
    }

    /** $opaque = id opaque "bpN" ; tout autre id => unknown_recipe. */
    public static function buyBlueprint(GameState $s, array $cat, float $now, string $opaque, ?callable $rng = null): ActionResult
    {
        $s = self::tick($s, $cat, $now, $rng);
        $rid = Rules::recipeFromOpaque($cat, $opaque);
        if ($rid === null) {
            return self::fail($s, 'unknown_recipe');
        }
        $m = $cat['mutations'][$rid];
        if (isset($m['blueprint']['tokens'])) {
            return self::buyTokenBlueprint($s, $cat, $rid, $m);
        }
        $prev = (string)array_key_first($m['blueprint']['plants']);
        if (!isset($s->discovered[$prev])) {
            return self::fail($s, 'blueprint_locked');
        }
        if (in_array($rid, $s->blueprints, true)) {
            return self::fail($s, 'blueprint_owned');
        }
        if ($s->money < $m['blueprint']['money']) {
            return self::fail($s, 'insufficient_funds');
        }
        $q = (int)$m['blueprint']['plants'][$prev];
        if (($s->plants[$prev] ?? 0) < $q) {
            return self::fail($s, 'insufficient_plants');
        }
        $plants = $s->plants;
        $plants[$prev] -= $q;
        $owned = [];
        foreach ($cat['mutations'] as $id => $_) {
            if ((string)$id === $rid || in_array((string)$id, $s->blueprints, true)) {
                $owned[] = (string)$id;
            }
        }
        $stats = Stats::used(Stats::total($s->stats, ['spent_blueprints' => (int)$m['blueprint']['money']]), [$prev => $q]);
        return new ActionResult($s->with(['money' => $s->money - (int)$m['blueprint']['money'], 'plants' => $plants, 'blueprints' => $owned, 'stats' => $stats]), true);
    }
}
