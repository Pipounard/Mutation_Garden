<?php
declare(strict_types=1);

namespace Game;

use InvalidArgumentException;

final class Rules
{
    public const ID_REGEX = '/\A[a-z][a-z0-9_]{0,31}\z/';
    public const DEFAULT_GRID_SIZE = 3;
    public const MAX_GRID_SIZE = 8;
    public const MUTATION_INTERVAL = 60;
    public const MAX_MUTATION_STEPS = 360;
    public const MAX_QTY = 1_000_000; // tout le stock possible en une vente
    public const MAX_COUNT = 1000000000;
    public const MAX_MONEY = 1000000000000000; // < 2^53 : exact en JSON/JS
    /** Multiplicateur de prix par niveau pour un catalogue sans 'economy'. */
    public const DEFAULT_GROWTH = 1.5;
    public const MAX_TOKENS = 1000000000;
    /** Familles d'effets relevées par la Mastery (seed exclue : déjà à 100 % au niveau max). */
    public const MASTERY_FAMILIES = ['grow_time_pct', 'sell_price_pct', 'mutation_chance_bp'];
    public const SANDWICH_AXES = [[[-1, 0], [1, 0]], [[0, -1], [0, 1]]];
    public const ORIGIN_SEED = 'seed';
    public const ORIGIN_MUTATION = 'mutation';
    public const STRUCTURAL = ['grid_size', 'extra_garden', 'second_grid_size', 'gardener', 'gardener_clean', 'wilt_time_pct'];
    /** Configuration de parcelle : bit 1 = récolte auto, bit 2 = replantation auto. Défaut : les deux. */
    public const CFG_HARVEST = 1;
    public const CFG_REPLANT = 2;
    public const CFG_DEFAULT = 3;
    public const REQUIRE_TYPES = ['discovered', 'upgrade_level'];
    /** Couleurs d'identité des ressources : variables --tint-* de public/css/themes.css. */
    public const TINTS = ['leaf', 'mint', 'sun', 'gold', 'ember', 'rose', 'violet', 'moon', 'teal', 'sand'];
    public const MAX_REQUIRES = 8;
    private const PATTERN_KINDS = ['sandwich', 'offsets'];
    private const EFFECT_TARGET = [
        'grow_time_pct' => 'plant',
        'sell_price_pct' => 'plant',
        'mutation_chance_bp' => 'recipe',
        'seed_chance_pct' => 'plant',
        'grid_size' => null,
        'extra_garden' => null,
        'second_grid_size' => null,
        'gardener' => null,
        'gardener_clean' => null,
        'wilt_time_pct' => null,
        'seed_shop' => 'plant',
    ];
    private const EFFECT_LIMIT = [
        'grow_time_pct' => 'min_grow_seconds',
        'sell_price_pct' => null,
        'mutation_chance_bp' => 'max_bp',
        'seed_chance_pct' => 'max_pct',
        'grid_size' => null,
        'extra_garden' => null,
        'second_grid_size' => null,
        'gardener' => null,
        'gardener_clean' => null,
        'wilt_time_pct' => null,
        'seed_shop' => null,
    ];

    /** @return array{sum:int, limit:?int} somme per_level*niveau ; limite la plus stricte (plancher max, plafond min) */
    public static function effectSum(array $cat, GameState $s, string $type, string $targetKey, string $targetId): array
    {
        $sum = 0;
        $limit = null;
        $limitKey = self::EFFECT_LIMIT[$type] ?? null;
        foreach ($cat['upgrades'] as $id => $up) {
            $eff = $up['effect'];
            if ($eff['type'] !== $type || ($eff[$targetKey] ?? null) !== $targetId) {
                continue;
            }
            $level = $s->upgrades[$id] ?? 0;
            if ($level <= 0) {
                continue;
            }
            $sum += (int)$eff['per_level'] * $level;
            if ($limitKey !== null && isset($up[$limitKey])) {
                $v = (int)$up[$limitKey];
                $limit = $limit === null ? $v : ($type === 'grow_time_pct' ? max($limit, $v) : min($limit, $v));
            }
        }
        return ['sum' => $sum, 'limit' => $limit];
    }

    public static function growSeconds(array $cat, GameState $s, string $plantId): int
    {
        $base = (int)$cat['plants'][$plantId]['grow_seconds'];
        $sum = 0;
        $limit = 1;
        $factor = 1.0;
        foreach ($cat['upgrades'] as $id => $up) {
            $level = $s->upgrades[$id] ?? 0;
            if ($up['effect']['type'] !== 'grow_time_pct' || $up['effect']['plant'] !== $plantId || $level < 1) {
                continue;
            }
            $per = (int)$up['effect']['per_level'];
            $classic = min($level, (int)$up['max_level']);
            $sum += $per * $classic;
            $limit = max($limit, (int)($up['min_grow_seconds'] ?? 1));
            // niveaux de Mastery : chacun retire per_level % du temps restant, sous le plancher classique mais jamais à zéro
            $factor *= (1 - min(99, $per) / 100) ** ($level - $classic);
        }
        if ($sum === 0) {
            return $base;
        }
        $val = max($limit, (int)round($base * (1 - min(100, $sum) / 100)));
        return $factor === 1.0 ? $val : max(1, (int)round($val * $factor));
    }

    /** Durée de fanaison effective (s) : base x (100 + somme wilt_time_pct) / 100. $s = état ou niveaux d'amélioration. */
    public static function wiltSeconds(array $cat, GameState|array $s, string $plantId): int
    {
        $ups = $s instanceof GameState ? $s->upgrades : $s;
        $pct = self::structuralSum($cat, $ups, 'wilt_time_pct');
        $base = (int)$cat['plants'][$plantId]['wilt_seconds'];
        return max(1, (int)round($base * (100 + $pct) / 100));
    }

    public static function sellBonusPct(array $cat, GameState $s, string $plantId): int
    {
        return self::effectSum($cat, $s, 'sell_price_pct', 'plant', $plantId)['sum'];
    }

    public static function sellValue(array $cat, GameState $s, string $plantId, int $qty): int
    {
        $base = (int)$cat['plants'][$plantId]['sell_price'];
        $bonus = self::sellBonusPct($cat, $s, $plantId);
        return min(self::MAX_MONEY, intdiv($base * $qty * (100 + $bonus) + 50, 100));
    }

    /**
     * Prix d'une graine : fixe (seed_price) ou % du prix de vente une fois toutes les améliorations de prix classiques
     * achetées (seed_price_pct). Il ne dépend donc ni des niveaux du joueur, ni de la Mastery. Null si gratuite.
     */
    public static function seedPrice(array $cat, GameState $s, string $plantId): ?int
    {
        $p = $cat['plants'][$plantId];
        if (!isset($p['seed_price_pct'])) {
            return $p['seed_price'] ?? null;
        }
        $bonus = 0;
        foreach ($cat['upgrades'] as $up) {
            if ($up['effect']['type'] === 'sell_price_pct' && $up['effect']['plant'] === $plantId) {
                $bonus += (int)$up['effect']['per_level'] * (int)$up['max_level'];
            }
        }
        $full = (int)$p['sell_price'] * (100 + $bonus) * (int)$p['seed_price_pct'];
        return max(1, intdiv($full + 5000, 10000));
    }

    public static function mutationChanceBp(array $cat, GameState $s, string $recipeId): int
    {
        $base = (int)$cat['mutations'][$recipeId]['chance_bp'];
        $e = self::effectSum($cat, $s, 'mutation_chance_bp', 'recipe', $recipeId);
        $limit = $e['limit'];
        $bonus = self::masteryBonus($cat, $s, 'mutation_chance_bp');
        if ($limit !== null && $bonus > 0) {
            foreach ($cat['upgrades'] as $up) {
                if ($up['effect']['type'] === 'mutation_chance_bp' && $up['effect']['recipe'] === $recipeId) {
                    // max_bp relevé du bonus x per_level, plafond dur 30 %
                    $limit = max($limit, min(3000, $limit + $bonus * (int)$up['effect']['per_level']));
                }
            }
        }
        return max($base, min($limit ?? 10000, $base + $e['sum']));
    }

    public static function seedChancePct(array $cat, GameState $s, string $plantId): ?int
    {
        $p = $cat['plants'][$plantId];
        if ($p['seed_free']) {
            return null;
        }
        $base = (int)$p['seed_chance'];
        $e = self::effectSum($cat, $s, 'seed_chance_pct', 'plant', $plantId);
        return max($base, min($e['limit'] ?? 100, 100, $base + $e['sum']));
    }

    /** Valeur effective du type de l'amélioration (secondes, bonus %, bp ou %). */
    public static function effectValue(array $cat, GameState $s, string $upgradeId): int
    {
        $e = $cat['upgrades'][$upgradeId]['effect'];
        return match ($e['type']) {
            'grow_time_pct' => self::growSeconds($cat, $s, $e['plant']),
            'sell_price_pct' => self::sellBonusPct($cat, $s, $e['plant']),
            'mutation_chance_bp' => self::mutationChanceBp($cat, $s, $e['recipe']),
            'seed_chance_pct' => (int)self::seedChancePct($cat, $s, $e['plant']),
            'grid_size', 'second_grid_size' => self::DEFAULT_GRID_SIZE + (int)$e['per_level'] * ($s->upgrades[$upgradeId] ?? 0),
            'extra_garden' => 1 + (int)$e['per_level'] * ($s->upgrades[$upgradeId] ?? 0),
            'gardener' => min(3, (int)$e['per_level'] * ($s->upgrades[$upgradeId] ?? 0)),
            'wilt_time_pct' => (int)$e['per_level'] * ($s->upgrades[$upgradeId] ?? 0),
            'seed_shop', 'gardener_clean' => min(1, (int)($s->upgrades[$upgradeId] ?? 0)),
        };
    }

    /** L'achat des graines de cette plante est-il ouvert ? Oui si le catalogue n'a pas d'amélioration seed_shop pour elle. */
    public static function seedShopOpen(array $cat, GameState $s, string $plantId): bool
    {
        $exists = false;
        foreach ($cat['upgrades'] as $id => $u) {
            if (($u['effect']['type'] ?? null) === 'seed_shop' && $u['effect']['plant'] === $plantId) {
                if (($s->upgrades[(string)$id] ?? 0) > 0) {
                    return true;
                }
                $exists = true;
            }
        }
        return !$exists;
    }

    /** Somme per_level*niveau des améliorations structurelles du type donné. */
    public static function structuralSum(array $cat, array $upgrades, string $type): int
    {
        $sum = 0;
        foreach ($cat['upgrades'] as $id => $up) {
            if ($up['effect']['type'] === $type) {
                $sum += (int)$up['effect']['per_level'] * (int)($upgrades[$id] ?? 0);
            }
        }
        return $sum;
    }

    public static function gridSizeFor(array $cat, array $upgrades): int
    {
        return min(5, self::DEFAULT_GRID_SIZE + self::structuralSum($cat, $upgrades, 'grid_size'));
    }

    /** Taille du second jardin : indépendante de celle du premier. */
    public static function secondGridSizeFor(array $cat, array $upgrades): int
    {
        return min(5, self::DEFAULT_GRID_SIZE + self::structuralSum($cat, $upgrades, 'second_grid_size'));
    }

    public static function gardenCountFor(array $cat, array $upgrades): int
    {
        return min(2, 1 + self::structuralSum($cat, $upgrades, 'extra_garden'));
    }

    /** Re-mappe une grille (ancre en haut à gauche) vers une nouvelle taille. */
    public static function remapCells(array $cells, int $old, int $new): array
    {
        $out = array_fill(0, $new * $new, null);
        foreach ($cells as $i => $c) {
            $r = intdiv((int)$i, $old);
            $col = (int)$i % $old;
            if ($c !== null && $r < $new && $col < $new) {
                $out[$r * $new + $col] = $c;
            }
        }
        return $out;
    }

    /** @return list<list<array{0:int,1:int,2:list<string>}>> variantes (rotations) d'un motif offsets */
    public static function patternVariants(array $pattern): array
    {
        $rot = (int)($pattern['rotations'] ?? 1);
        $turns = $rot === 4 ? [0, 1, 2, 3] : ($rot === 2 ? [0, 2] : [0]);
        $out = [];
        foreach ($turns as $t) {
            $v = [];
            foreach ($pattern['cells'] as $c) {
                $dr = (int)$c['dr'];
                $dc = (int)$c['dc'];
                for ($i = 0; $i < $t; $i++) {
                    [$dr, $dc] = [$dc, -$dr];
                }
                $v[] = [$dr, $dc, is_array($c['plant']) ? array_values($c['plant']) : [$c['plant']]];
            }
            $out[] = $v;
        }
        return $out;
    }

    /** Taille de grille minimale d'un motif (dérivée). */
    public static function patternMinGrid(array $pattern): int
    {
        if (($pattern['kind'] ?? null) === 'sandwich') {
            return 3;
        }
        $best = 1;
        foreach (self::patternVariants($pattern) as $v) {
            $r0 = $r1 = $c0 = $c1 = 0;
            foreach ($v as [$dr, $dc]) {
                $r0 = min($r0, $dr);
                $r1 = max($r1, $dr);
                $c0 = min($c0, $dc);
                $c1 = max($c1, $dc);
            }
            $best = max($best, $r1 - $r0 + 1, $c1 - $c0 + 1);
        }
        return $best;
    }

    /** Plante précédant exactement $plantId dans le catalogue (null si première). */
    public static function prevPlant(array $cat, string $plantId): ?string
    {
        $prev = null;
        foreach ($cat['plants'] as $id => $_) {
            if ((string)$id === $plantId) {
                return $prev;
            }
            $prev = (string)$id;
        }
        return null;
    }

    /** Id opaque "bpN" (rang 1-based dans le catalogue) -> id interne de recette, ou null. */
    public static function recipeFromOpaque(array $cat, string $opaque): ?string
    {
        $n = 0;
        foreach ($cat['mutations'] as $rid => $_) {
            $n++;
            if ($opaque === 'bp' . $n) {
                return (string)$rid;
            }
        }
        return null;
    }

    public static function opaqueRecipe(array $cat, string $recipeId): string
    {
        $n = 0;
        foreach ($cat['mutations'] as $rid => $_) {
            $n++;
            if ((string)$rid === $recipeId) {
                return 'bp' . $n;
            }
        }
        return 'bp0';
    }


    /**
     * SEULE source du niveau maximum d'une amélioration classique : max_level + 2 par niveau de Mastery de sa famille.
     * @param GameState|array<string,int> $s état ou niveaux des améliorations du marché
     */
    public static function effectiveMaxLevel(array $cat, GameState|array $s, string $id): int
    {
        $up = $cat['upgrades'][$id];
        $max = (int)$up['max_level'];
        $type = $up['effect']['type'];
        $bonus = self::masteryBonus($cat, $s, $type);
        if ($bonus === 0) {
            return $max;
        }
        if ($type === 'sell_price_pct') {
            return max($max, min($max + $bonus, intdiv(1000, (int)$up['effect']['per_level'])));
        }
        return $max + $bonus;
    }

    /** Niveaux bonus de Mastery d'une famille d'effets (2 par niveau de Mastery). @param GameState|array<string,int> $s */
    public static function masteryBonus(array $cat, GameState|array $s, string $type): int
    {
        if (!in_array($type, self::MASTERY_FAMILIES, true)) {
            return 0;
        }
        $mups = $s instanceof GameState ? ($s->market['ups'] ?? []) : $s;
        $bonus = 0;
        foreach ($cat['market']['upgrades'] ?? [] as $mid => $mu) {
            if (($mu['family'] ?? null) === $type) {
                $bonus += 2 * (int)($mups[$mid] ?? 0);
            }
        }
        return $bonus;
    }

    private static function validateEconomy(array $cat, callable $bad): void
    {
        if (!array_key_exists('economy', $cat)) {
            return;
        }
        $e = $cat['economy'];
        $num = static fn(mixed $v, float $max = 10.0): bool => (is_int($v) || is_float($v)) && $v >= 1 && $v <= $max;
        $ok = is_array($e) && is_array($e['families'] ?? null) && is_array($e['growth'] ?? null) && $num($e['plants_growth'] ?? null)
            && is_int($e['milestone']['every'] ?? null) && $e['milestone']['every'] >= 1 && $num($e['milestone']['factor'] ?? null)
            && $num($e['bonus']['factor'] ?? null, 1000) && $num($e['bonus']['growth'] ?? null) && $num($e['bonus']['min_money'] ?? null, self::MAX_MONEY);
        if (!$ok) {
            $bad('economy');
        }
        foreach ($e['families'] as $type => $g) {
            if (!array_key_exists((string)$type, self::EFFECT_TARGET) || !$num($g)) {
                $bad("economy.families.$type");
            }
        }
        foreach ($e['growth'] as $id => $g) {
            if (!isset($cat['upgrades'][$id]) || !$num($g)) {
                $bad("economy.growth.$id");
            }
        }
    }

    /**
     * SEULE formule de prix des améliorations (réglages et explications : src/config/economy.php).
     * @return array{money:int, plants:array<string,int>}
     */
    public static function upgradeCost(array $cat, string $id, int $level): array
    {
        $up = $cat['upgrades'][$id];
        if (isset($up['level_costs'][$level])) {
            $lc = $up['level_costs'][$level];
            return ['money' => (int)$lc['money'], 'plants' => array_map('intval', $lc['plants'])];
        }
        $eco = $cat['economy'] ?? [];
        $growth = (float)($eco['growth'][$id] ?? $eco['families'][$up['effect']['type']] ?? self::DEFAULT_GROWTH);
        $factor = $growth ** ($level - 1);
        if (isset($eco['milestone'])) {
            $factor *= $eco['milestone']['factor'] ** intdiv($level, $eco['milestone']['every']);
        }
        $floor = 0.0;
        $bonusRank = $level - (int)$up['max_level'];
        if ($bonusRank > 0 && isset($eco['bonus'])) {
            $b = $eco['bonus'];
            $factor *= $b['factor'] * $b['growth'] ** ($bonusRank - 1);
            $floor = $b['min_money'] * ($growth * $b['growth']) ** ($bonusRank - 1);
        }
        $base = (int)$up['cost']['money'];
        $plantsFactor = (float)($eco['plants_growth'] ?? self::DEFAULT_GROWTH) ** ($level - 1);
        $plants = [];
        foreach ($up['cost']['plants'] as $pid => $q) {
            $plants[$pid] = (int)min(self::MAX_COUNT, ceil($q * $plantsFactor - 1e-9));
        }
        return ['money' => $level === 1 ? $base : self::roundPrice(max($floor, $base * $factor)), 'plants' => $plants];
    }

    /** Prix lisible : 3 chiffres significatifs, multiple de 5 sous 1 000 ; jamais au-dessus de MAX_MONEY. */
    private static function roundPrice(float $v): int
    {
        if ($v >= self::MAX_MONEY) {
            return self::MAX_MONEY;
        }
        $step = $v < 1000 ? 5 : 10 ** ((int)floor(log10($v)) - 2);
        return (int)(round($v / $step) * $step);
    }

    /**
     * Remboursement d'un niveau supprimé par une mise à jour : ces niveaux datent de l'ancien tarif (base x niveau),
     * les rendre au nouveau prix créerait de l'argent.
     * @return array{money:int, plants:array<string,int>}
     */
    public static function refundCost(array $upDef, int $level): array
    {
        return [
            'money' => (int)$upDef['cost']['money'] * $level,
            'plants' => array_map(static fn(int $q): int => $q * $level, $upDef['cost']['plants']),
        ];
    }

    /** Conditions propres à un niveau (level_requires) : le niveau 1 n'en a pas, il suit `requires`. */
    public static function levelUnlocked(array $cat, GameState $s, string $upgradeId, int $level): bool
    {
        foreach ($cat['upgrades'][$upgradeId]['level_requires'][$level] ?? [] as $cond) {
            if (!self::requirementMet($cond, $s, $cat)) {
                return false;
            }
        }
        return true;
    }

    /** Ce qui manque au niveau suivant, sans nommer ni plante ni plan : 'blueprint', 'discovery' ou null. */
    public static function levelLockKind(array $cat, GameState $s, string $upgradeId, int $level): ?string
    {
        foreach ($cat['upgrades'][$upgradeId]['level_requires'][$level] ?? [] as $cond) {
            if (!self::requirementMet($cond, $s, $cat)) {
                return $cond['type'] === 'blueprint' ? 'blueprint' : 'discovery';
            }
        }
        return null;
    }

    /** Niveau du Jardinier (0 = pas de Jardinier). */
    public static function gardenerLevel(array $cat, GameState $s): int
    {
        foreach ($cat['upgrades'] as $id => $u) {
            if (($u['effect']['type'] ?? null) === 'gardener') {
                return min(3, (int)$u['effect']['per_level'] * ($s->upgrades[(string)$id] ?? 0));
            }
        }
        return 0;
    }

    /** Le Jardinier retire-t-il les plantes fanées de sa zone ? */
    public static function gardenerCleans(array $cat, GameState $s): bool
    {
        return self::structuralSum($cat, $s->upgrades, 'gardener_clean') > 0;
    }

    /** Position du Jardinier {g, r, c} bornée à la grille ; par défaut jardin 1, case (1,1). Null sans Jardinier. */
    public static function gardenerPos(array $cat, GameState $s): ?array
    {
        if (self::gardenerLevel($cat, $s) < 1) {
            return null;
        }
        $p = $s->gardener ?? ['g' => 0, 'r' => 1, 'c' => 1];
        $g = min($p['g'], count($s->gardens) - 1);
        $max = $s->sizeOf($g) - 1;
        return ['g' => $g, 'r' => min($p['r'], $max), 'c' => min($p['c'], $max)];
    }

    /** Cases gérées : niveau 1 = sa case, 2 = croix (5), 3 = carré 3x3 (9) ; hors grille ignoré. @return list<int> */
    public static function gardenerZone(array $cat, GameState $s): array
    {
        $p = self::gardenerPos($cat, $s);
        if ($p === null) {
            return [];
        }
        $lv = self::gardenerLevel($cat, $s);
        $n = $s->sizeOf($p['g']);
        $out = [];
        for ($dr = -1; $dr <= 1; $dr++) {
            for ($dc = -1; $dc <= 1; $dc++) {
                $ring = abs($dr) + abs($dc);
                if (($lv === 1 && $ring > 0) || ($lv === 2 && $ring > 1)) {
                    continue;
                }
                $r = $p['r'] + $dr;
                $c = $p['c'] + $dc;
                if ($r >= 0 && $c >= 0 && $r < $n && $c < $n) {
                    $out[] = $r * $n + $c;
                }
            }
        }
        return $out;
    }

    /**
     * Configuration de la parcelle $idx du jardin $g. Elle appartient au Jardinier (clé relative "dr:dc")
     * et le suit quand il se déplace ; hors de son voisinage 3x3, c'est la valeur par défaut.
     */
    public static function cellCfg(GameState $s, int $g, int $idx): int
    {
        $key = self::cfgKey($s, $g, $idx);
        return $key === null ? self::CFG_DEFAULT : ($s->cellCfg[$key] ?? self::CFG_DEFAULT);
    }

    /** Clé relative "dr:dc" de la parcelle par rapport au Jardinier, ou null hors de son voisinage 3x3. */
    public static function cfgKey(GameState $s, int $g, int $idx): ?string
    {
        $p = $s->gardener ?? ['g' => 0, 'r' => 1, 'c' => 1];
        if ($g !== min($p['g'], count($s->gardens) - 1)) {
            return null;
        }
        $n = $s->sizeOf($g);
        $dr = intdiv($idx, $n) - min($p['r'], $n - 1);
        $dc = ($idx % $n) - min($p['c'], $n - 1);
        return (abs($dr) <= 1 && abs($dc) <= 1) ? $dr . ':' . $dc : null;
    }

    /** @return array{plant:string,planted_at:float,ready_at:float,wilt_at:float} */
    public static function newCell(array $cat, GameState $s, string $plantId, float $t, string $origin = self::ORIGIN_SEED): array
    {
        $ready = $t + self::growSeconds($cat, $s, $plantId);
        return [
            'plant' => $plantId,
            'planted_at' => $t,
            'ready_at' => $ready,
            'wilt_at' => $ready + self::wiltSeconds($cat, $s, $plantId),
            'origin' => $origin,
        ];
    }

    public static function mutationInterval(array $cat): int
    {
        return (int)($cat['settings']['mutation_interval'] ?? self::MUTATION_INTERVAL);
    }

    public static function maxMutationSteps(array $cat): int
    {
        return (int)($cat['settings']['max_mutation_steps'] ?? self::MAX_MUTATION_STEPS);
    }

    /** @return ?string growing|mature|wilted (null si case vide) */
    public static function status(?array $cell, float $now): ?string
    {
        if ($cell === null) {
            return null;
        }
        if ($now < $cell['ready_at']) {
            return 'growing';
        }
        return $now < $cell['wilt_at'] ? 'mature' : 'wilted';
    }

    public static function isMature(?array $cell, float $now): bool
    {
        return self::status($cell, $now) === 'mature';
    }

    public static function isWilted(?array $cell, float $now): bool
    {
        return self::status($cell, $now) === 'wilted';
    }

    public static function cellIndex(int $size, int $row, int $col): int
    {
        return $row * $size + $col;
    }

    public static function neighborAt(int $size, int $idx, int $dRow, int $dCol): ?int
    {
        if ($size < 1) {
            return null;
        }
        $r = intdiv($idx, $size) + $dRow;
        $col = $idx % $size + $dCol;
        if ($r < 0 || $r >= $size || $col < 0 || $col >= $size) {
            return null;
        }
        return $r * $size + $col;
    }

    public static function patternMatches(array $pattern, GameState|array $cells, int $size, int $idx, float $t): bool
    {
        if ($cells instanceof GameState) {
            $cells = $cells->gardens[0];
        }
        if (!array_key_exists($idx, $cells) || $cells[$idx] !== null) {
            return false;
        }
        if (($pattern['kind'] ?? null) === 'offsets') {
            foreach (self::patternVariants($pattern) as $v) {
                $all = true;
                foreach ($v as [$dr, $dc, $plants]) {
                    $i = self::neighborAt($size, $idx, $dr, $dc);
                    $c = $i === null ? null : ($cells[$i] ?? null);
                    if ($c === null || !in_array($c['plant'], $plants, true)
                        || ($pattern['mature'] && !($t >= $c['ready_at'] && $t < $c['wilt_at']))) {
                        $all = false;
                        break;
                    }
                }
                if ($all) {
                    return true;
                }
            }
            return false;
        }
        if (($pattern['kind'] ?? null) !== 'sandwich') {
            return false;
        }
        $ok = function (?int $i) use ($cells, $pattern, $t): bool {
            if ($i === null) {
                return false;
            }
            $c = $cells[$i] ?? null;
            if ($c === null || $c['plant'] !== $pattern['plant']) {
                return false;
            }
            return !$pattern['mature'] || ($t >= $c['ready_at'] && $t < $c['wilt_at']);
        };
        foreach (self::SANDWICH_AXES as [[$ar, $ac], [$br, $bc]]) {
            if ($ok(self::neighborAt($size, $idx, $ar, $ac)) && $ok(self::neighborAt($size, $idx, $br, $bc))) {
                return true;
            }
        }
        return false;
    }

    /** Priorité d'un motif : nombre de supports ; le sandwich (recette historique, 1re du catalogue) garde la priorité maximale. */
    public static function patternSupports(array $pattern): int
    {
        return ($pattern['kind'] ?? null) === 'sandwich' ? PHP_INT_MAX : count($pattern['cells'] ?? []);
    }

    /** @return list<array{cell:int,recipe:string}> */
    public static function mutationCandidates(array $cat, array $cells, int $size, float $t): array
    {
        $out = [];
        // par case, recettes évaluées par nombre de supports décroissant (tri stable : égalité = ordre du catalogue)
        $order = [];
        $n = 0;
        foreach ($cat['mutations'] as $rid => $r) {
            $order[] = [-self::patternSupports($r['pattern']), $n++, (string)$rid];
        }
        sort($order);
        foreach ($cells as $idx => $c) {
            if ($c !== null) {
                continue;
            }
            foreach ($order as [, , $rid]) {
                if (self::patternMatches($cat['mutations'][$rid]['pattern'], $cells, $size, $idx, $t)) {
                    $out[] = ['cell' => $idx, 'recipe' => $rid];
                }
            }
        }
        return $out;
    }

    /** 'blueprint' (level_requires seulement) : plan possédé, ou plante du plan déjà découverte. */
    public static function requirementMet(array $cond, GameState $s, array $cat = []): bool
    {
        switch ($cond['type'] ?? null) {
            case 'discovered':
                return isset($s->discovered[(string)($cond['plant'] ?? '')]);
            case 'upgrade_level':
                return ($s->upgrades[(string)($cond['upgrade'] ?? '')] ?? 0) >= (int)($cond['min'] ?? PHP_INT_MAX);
            case 'blueprint':
                $rid = (string)($cond['recipe'] ?? '');
                return in_array($rid, $s->blueprints, true) || isset($s->discovered[(string)($cat['mutations'][$rid]['result'] ?? '')]);
        }
        return false;
    }

    public static function isUnlocked(array $cat, GameState $s, string $upgradeId): bool
    {
        if (!isset($cat['upgrades'][$upgradeId])) {
            return false;
        }
        foreach ($cat['upgrades'][$upgradeId]['requires'] ?? [] as $cond) {
            if (!self::requirementMet($cond, $s, $cat)) {
                return false;
            }
        }
        return true;
    }

    public static function isUpgradeVisible(array $cat, GameState $s, string $upgradeId): bool
    {
        return ($s->upgrades[$upgradeId] ?? 0) > 0 || self::isUnlocked($cat, $s, $upgradeId);
    }

    /** Texte localisé : tableau dont les clés sont EXACTEMENT Locale::LANGS. */
    private static function validText(mixed $v, int $max): bool
    {
        if (!is_array($v)) {
            return false;
        }
        $keys = array_map('strval', array_keys($v));
        $exp = Locale::LANGS;
        sort($keys);
        sort($exp);
        if ($keys !== $exp) {
            return false;
        }
        foreach ($v as $s) {
            if (!is_string($s) || $s === '' || (preg_match_all('/./us', $s) ?: 0) > $max || preg_match('/[\x00-\x1F\x7F]/', $s) === 1) {
                return false;
            }
        }
        return true;
    }

    public static function validateCatalog(array $cat): void
    {
        $bad = static function (string $m): never {
            throw new InvalidArgumentException($m);
        };
        foreach (['plants', 'mutations', 'upgrades'] as $k) {
            if (!isset($cat[$k]) || !is_array($cat[$k])) {
                $bad("catalogue: $k manquant");
            }
        }
        if (array_key_exists('settings', $cat)) {
            $st = $cat['settings'];
            if (!is_array($st) || !is_int($st['mutation_interval'] ?? null) || $st['mutation_interval'] < 1
                || !is_int($st['max_mutation_steps'] ?? null) || $st['max_mutation_steps'] < 1) {
                $bad('catalogue: settings');
            }
        }
        $isId = static fn(mixed $v): bool => is_string($v) && preg_match(self::ID_REGEX, $v) === 1;
        $posInt = static fn(mixed $v, int $min = 1): bool => is_int($v) && $v >= $min;
        $discovered = 0;
        foreach ($cat['plants'] as $id => $p) {
            $id = (string)$id;
            if (!$isId($id) || !is_array($p)) {
                $bad("plante $id invalide");
            }
            if (!self::validText($p['name'] ?? null, 120)) {
                $bad("plante $id: name");
            }
            if (!$posInt($p['grow_seconds'] ?? null)) {
                $bad("plante $id: grow_seconds");
            }
            if (!$posInt($p['wilt_seconds'] ?? null)) {
                $bad("plante $id: wilt_seconds");
            }
            if (!$posInt($p['sell_price'] ?? null, 0) || $p['sell_price'] > 1000000000) {
                $bad("plante $id: sell_price");
            }
            if (!is_bool($p['seed_free'] ?? null) || !is_bool($p['start_discovered'] ?? null)) {
                $bad("plante $id: booléens");
            }
            $sp = $p['seed_price'] ?? null;
            if (array_key_exists('seed_price_pct', $p)) {
                if ($p['seed_free'] || array_key_exists('seed_price', $p) || !$posInt($p['seed_price_pct']) || $p['seed_price_pct'] > 1000) {
                    $bad("plante $id: seed_price_pct");
                }
            } elseif (!array_key_exists('seed_price', $p) || ($p['seed_free'] === true) !== ($sp === null)
                || ($sp !== null && !($posInt($sp) && $sp <= 1000000000 && $sp > $p['sell_price']))) {
                $bad("plante $id: seed_price");
            }
            $sc = $p['seed_chance'] ?? null;
            if (!array_key_exists('seed_chance', $p) || ($p['seed_free'] === true) !== ($sc === null)
                || ($sc !== null && !($posInt($sc) && $sc <= 100))) {
                $bad("plante $id: seed_chance");
            }
            if ($p['start_discovered']) {
                $discovered++;
            }
        }
        if ($discovered !== 1) {
            $bad('exactement une plante start_discovered');
        }
        $results = [];
        foreach ($cat['mutations'] as $id => $m) {
            $id = (string)$id;
            if (!$isId($id) || !is_array($m)) {
                $bad("mutation $id invalide");
            }
            if (!is_string($m['result'] ?? null) || !isset($cat['plants'][$m['result']])) {
                $bad("mutation $id: result");
            }
            if (!is_int($m['chance_bp'] ?? null) || $m['chance_bp'] < 1 || $m['chance_bp'] > 10000) {
                $bad("mutation $id: chance_bp");
            }
            $pt = $m['pattern'] ?? null;
            if (!is_array($pt) || !in_array($pt['kind'] ?? null, self::PATTERN_KINDS, true) || !is_bool($pt['mature'] ?? null)) {
                $bad("mutation $id: pattern.kind");
            }
            if ($pt['kind'] === 'sandwich') {
                if (!is_string($pt['plant'] ?? null) || !isset($cat['plants'][$pt['plant']])) {
                    $bad("mutation $id: pattern");
                }
            } else {
                if (!in_array($pt['rotations'] ?? null, [1, 2, 4], true) || !is_array($pt['cells'] ?? null)
                    || !array_is_list($pt['cells']) || count($pt['cells']) < 1 || count($pt['cells']) > 16) {
                    $bad("mutation $id: pattern.cells");
                }
                $order = array_flip(array_map('strval', array_keys($cat['plants'])));
                $seen = [];
                foreach ($pt['cells'] as $pc) {
                    $dr = is_array($pc) ? ($pc['dr'] ?? null) : null;
                    $dc = is_array($pc) ? ($pc['dc'] ?? null) : null;
                    if (!is_int($dr) || !is_int($dc) || abs($dr) > 4 || abs($dc) > 4 || ($dr === 0 && $dc === 0) || isset($seen["$dr,$dc"])) {
                        $bad("mutation $id: pattern offset");
                    }
                    $seen["$dr,$dc"] = true;
                    $pl = $pc['plant'] ?? null;
                    $pl = is_array($pl) ? $pl : [$pl];
                    if ($pl === [] || !array_is_list($pl)) {
                        $bad("mutation $id: pattern plant");
                    }
                    foreach ($pl as $pp) {
                        if (!is_string($pp) || !isset($order[$pp]) || $order[$pp] >= $order[$m['result']]) {
                            $bad("mutation $id: pattern plant");
                        }
                    }
                }
                if (self::patternMinGrid($pt) > 5) {
                    $bad("mutation $id: min_grid");
                }
            }
            if (isset($results[$m['result']])) {
                $bad("mutation $id: result dupliqué");
            }
            $results[$m['result']] = true;
            $prev = self::prevPlant($cat, $m['result']);
            $bp = $m['blueprint'] ?? null;
            $moneyForm = is_array($bp) && count($bp) === 2 && $posInt($bp['money'] ?? null) && is_array($bp['plants'] ?? null)
                && $prev !== null && array_keys($bp['plants']) === [$prev] && $posInt($bp['plants'][$prev]);
            $tokenForm = is_array($bp) && count($bp) === 2 && $posInt($bp['tokens'] ?? null) && $bp['tokens'] <= self::MAX_TOKENS
                && ($bp['requires_market'] ?? null) === true && $prev !== null && isset($cat['market']);
            if (!$moneyForm && !$tokenForm) {
                $bad("mutation $id: blueprint");
            }
        }
        $wiltUps = 0;
        foreach ($cat['upgrades'] as $id => $u) {
            $id = (string)$id;
            if (!$isId($id) || !is_array($u)) {
                $bad("amélioration $id invalide");
            }
            if (!self::validText($u['name'] ?? null, 120) || !self::validText($u['description'] ?? null, 200)) {
                $bad("amélioration $id: textes");
            }
            $e = $u['effect'] ?? null;
            $type = is_array($e) ? ($e['type'] ?? null) : null;
            if (!is_string($type) || !array_key_exists($type, self::EFFECT_TARGET)) {
                $bad("amélioration $id: effect.type");
            }
            $tk = self::EFFECT_TARGET[$type];
            $tv = $tk === null ? null : ($e[$tk] ?? null);
            if ($tk === null) {
                if (!$posInt($e['per_level'] ?? null) || count($e) !== 2) {
                    $bad("amélioration $id: effect");
                }
                if ((in_array($type, ['grid_size', 'second_grid_size'], true) && ($u['max_level'] ?? null) !== 2) || (in_array($type, ['extra_garden', 'gardener_clean'], true) && ($u['max_level'] ?? null) !== 1)) {
                    $bad("amélioration $id: max_level structurel");
                }
            } elseif (!is_string($tv) || !isset($cat[$tk === 'plant' ? 'plants' : 'mutations'][$tv]) || !$posInt($e['per_level'] ?? null)) {
                $bad("amélioration $id: effect");
            }
            if ($type === 'seed_shop' && ($cat['plants'][$tv]['seed_free'] || ($u['max_level'] ?? null) !== 1)) {
                $bad("amélioration $id: seed_shop");
            }
            if ($type === 'seed_chance_pct' && $cat['plants'][$tv]['seed_free']) {
                $bad("amélioration $id: seed_chance_pct sur seed_free");
            }
            if (!$posInt($u['max_level'] ?? null)) {
                $bad("amélioration $id: max_level");
            }
            if ($type === 'wilt_time_pct') {
                if ($e['per_level'] > 100 || $u['max_level'] * $e['per_level'] > 300) {
                    $bad("amélioration $id: wilt_time_pct");
                }
                if (++$wiltUps > 1) {
                    $bad('une seule amélioration wilt_time_pct');
                }
            }
            if ($type === 'sell_price_pct' && $u['max_level'] * $e['per_level'] > 1000) {
                $bad("amélioration $id: bonus trop grand");
            }
            $own = self::EFFECT_LIMIT[$type];
            foreach (['min_grow_seconds' => PHP_INT_MAX, 'max_bp' => 10000, 'max_pct' => 100] as $lk => $lmax) {
                $has = array_key_exists($lk, $u);
                if ($has && ($lk !== $own || !$posInt($u[$lk]) || $u[$lk] > $lmax)) {
                    $bad("amélioration $id: $lk");
                }
            }
            if ($type === 'grow_time_pct' && !array_key_exists('min_grow_seconds', $u)) {
                $bad("amélioration $id: min_grow_seconds");
            }
            $c = $u['cost'] ?? null;
            if (!is_array($c) || !$posInt($c['money'] ?? null, 0) || !is_array($c['plants'] ?? null)) {
                $bad("amélioration $id: cost");
            }
            foreach ($c['plants'] as $pid => $q) {
                if (!isset($cat['plants'][$pid]) || !$posInt($q)) {
                    $bad("amélioration $id: cost.plants");
                }
            }
        }
        self::validateEconomy($cat, $bad);
        // Coûts et conditions par niveau (Jardinier) : niveaux 1..max_level, conditions sur niveau >= 2
        $gardeners = 0;
        foreach ($cat['upgrades'] as $id => $u) {
            if ($u['effect']['type'] === 'gardener') {
                $gardeners++;
                if ($u['max_level'] !== 3 || count($u['effect']) !== 2) {
                    $bad("amélioration $id: jardinier");
                }
            }
            if (array_key_exists('level_costs', $u)) {
                $lc = $u['level_costs'];
                if (!is_array($lc) || array_keys($lc) !== range(1, $u['max_level'])) {
                    $bad("amélioration $id: level_costs");
                }
                foreach ($lc as $c) {
                    if (!is_array($c) || !$posInt($c['money'] ?? null, 0) || !is_array($c['plants'] ?? null)) {
                        $bad("amélioration $id: level_costs");
                    }
                    foreach ($c['plants'] as $pid => $q) {
                        if (!isset($cat['plants'][$pid]) || !$posInt($q)) {
                            $bad("amélioration $id: level_costs.plants");
                        }
                    }
                }
            }
            if (array_key_exists('level_requires', $u)) {
                $lr = $u['level_requires'];
                if (!is_array($lr)) {
                    $bad("amélioration $id: level_requires");
                }
                foreach ($lr as $lv => $conds) {
                    if (!is_int($lv) || $lv < 2 || $lv > $u['max_level'] || !is_array($conds) || !array_is_list($conds)) {
                        $bad("amélioration $id: level_requires");
                    }
                    foreach ($conds as $c) {
                        $okc = is_array($c) && (($c['type'] ?? null) === 'blueprint' ? is_string($c['recipe'] ?? null) && isset($cat['mutations'][$c['recipe']]['blueprint'])
                            : (($c['type'] ?? null) === 'discovered' ? isset($cat['plants'][$c['plant'] ?? ''])
                            : (($c['type'] ?? null) === 'upgrade_level' && isset($cat['upgrades'][$c['upgrade'] ?? '']) && is_int($c['min'] ?? null))));
                        if (!$okc) {
                            $bad("amélioration $id: level_requires");
                        }
                    }
                }
            }
        }
        if ($gardeners > 1) {
            $bad('un seul jardinier');
        }
        foreach ($cat['upgrades'] as $id => $u) {
            $e = $u['effect'];
            $tk = self::EFFECT_TARGET[$e['type']];
            self::validateRequires($cat, (string)$id, $u, $tk === null ? null : $e[$tk], $tk, $bad);
        }
        // cycles dans les upgrade_level (DFS : 0 = non vu, 1 = en cours, 2 = fini)
        $mark = [];
        $visit = static function (string $id) use (&$visit, &$mark, $cat, $bad): void {
            $mark[$id] = 1;
            foreach ($cat['upgrades'][$id]['requires'] ?? [] as $c) {
                if (($c['type'] ?? null) !== 'upgrade_level') {
                    continue;
                }
                $to = $c['upgrade'];
                if (($mark[$to] ?? 0) === 1) {
                    $bad("amélioration $id: cycle de prérequis");
                }
                if (($mark[$to] ?? 0) === 0) {
                    $visit($to);
                }
            }
            $mark[$id] = 2;
        };
        foreach (array_keys($cat['upgrades']) as $id) {
            if (($mark[(string)$id] ?? 0) === 0) {
                $visit((string)$id);
            }
        }
        self::validateMarket($cat, $bad);
        self::validateResources($cat, $bad);
    }

    /** Présentation des ressources : icône, couleur et catégorie des plantes (facultatives), registre des monnaies. */
    private static function validateResources(array $cat, callable $bad): void
    {
        $icon = static fn(mixed $v): bool => is_string($v) && preg_match('/\A\S{1,4}\z/u', $v) === 1;
        $categories = $cat['categories'] ?? [];
        foreach ($categories as $id => $name) {
            if (preg_match(self::ID_REGEX, (string)$id) !== 1 || !self::validText($name, 60)) {
                $bad("catégorie $id");
            }
        }
        foreach ($cat['plants'] as $id => $p) {
            if ((isset($p['icon']) && !$icon($p['icon'])) || (isset($p['tint']) && !in_array($p['tint'], self::TINTS, true))
                || (isset($p['category']) && !isset($categories[$p['category']]))) {
                $bad("plante $id: icon, tint ou category");
            }
        }
        if (!isset($cat['currencies'])) {
            return;
        }
        $main = 0;
        foreach ($cat['currencies'] as $id => $c) {
            if (preg_match(self::ID_REGEX, (string)$id) !== 1 || !self::validText($c['name'] ?? null, 60) || !self::validText($c['description'] ?? null, 200)
                || !$icon($c['icon'] ?? null) || !in_array($c['tint'] ?? null, self::TINTS, true) || !is_bool($c['main'] ?? null)
                || !is_string($c['field'] ?? null) || !property_exists(GameState::class, $c['field'])
                || !in_array($c['visible'] ?? null, ['always', 'market_open'], true)) {
                $bad("monnaie $id");
            }
            $main += $c['main'] ? 1 : 0;
        }
        if ($main !== 1) {
            $bad('monnaies: une seule monnaie principale');
        }
    }

    /** Catalogue du Golden Market (optionnel : absent => pas de marché). */
    private static function validateMarket(array $cat, callable $bad): void
    {
        if (!array_key_exists('market', $cat) && !array_key_exists('customers', $cat)) {
            return;
        }
        $m = $cat['market'] ?? null;
        $cu = $cat['customers'] ?? null;
        if (!is_array($m) || !is_array($cu)) {
            $bad('catalogue: market/customers');
        }
        $int = static fn(mixed $v, int $min, int $max = PHP_INT_MAX): bool => is_int($v) && $v >= $min && $v <= $max;
        $oc = $m['open_cost'] ?? null;
        if (!is_array($oc) || count($oc) !== 1 || !isset($cat['plants'][(string)array_key_first($oc)]) || !$int(reset($oc), 1, 1000)) {
            $bad('market: open_cost');
        }
        foreach (['first_delay' => 1, 'delay_base' => 1, 'delay_min' => 1, 'streak_window' => 1, 'perfect_bp' => 0] as $k => $min) {
            if (!$int($m[$k] ?? null, $min, 1000000)) {
                $bad("market: $k");
            }
        }
        if ($m['delay_min'] > $m['delay_base'] || $m['perfect_bp'] > 10000) {
            $bad('market: delais');
        }
        $rp = $m['rep_points'] ?? null;
        if (!is_array($rp) || !array_is_list($rp) || count($rp) < 2 || $rp[0] !== 0) {
            $bad('market: rep_points');
        }
        foreach ($rp as $i => $p) {
            if (!$int($p, 0, 1000000) || ($i > 0 && $p <= $rp[$i - 1])) {
                $bad('market: rep_points');
            }
        }
        $maxRep = count($rp) - 1;
        $mp = $m['plants'] ?? null;
        if (!is_array($mp) || $mp === []) {
            $bad('market: plants');
        }
        foreach ($mp as $pid => $p) {
            if (!isset($cat['plants'][$pid]) || !is_array($p) || !$int($p['unit'] ?? null, 1, 100000) || !$int($p['weight'] ?? null, 1, 10000)
                || !$int($p['rep_min'] ?? null, 0, $maxRep) || !$int($p['lo'] ?? null, 1, 200) || !$int($p['hi'] ?? null, $p['lo'] ?? 1, 200)
                || (array_key_exists('boost', $p) && !is_bool($p['boost']))) {
                $bad("market: plante $pid");
            }
        }
        $types = $m['types'] ?? null;
        if (!is_array($types) || array_key_last($types) !== 'normal' || array_diff(array_keys($types), ['golden', 'vip', 'rich', 'normal']) !== [] || count($types) !== 4) {
            $bad('market: types');
        }
        $sum = 0;
        foreach ($types as $tid => $t) {
            $mpl = is_array($t) ? ($t['min_plant'] ?? null) : null;
            if (!is_array($t) || !$int($t['base'] ?? null, 0, 10000) || !$int($t['per_attr'] ?? null, 0, 10000) || !$int($t['min_rep'] ?? null, 0, $maxRep)
                || !$int($t['min_contracts'] ?? null, 0, 10) || !$int($t['species'] ?? null, 1, 5) || !$int($t['extra_pct'] ?? null, 0, 100)
                || !$int($t['qty_pct'] ?? null, 1, 1000) || !$int($t['reward_bp'] ?? null, 1, 100000) || !$int($t['rep'] ?? null, 0, 1000)
                || ($mpl !== null && !isset($mp[$mpl]))) {
                $bad("market: type $tid");
            }
            $sum += $t['base'] + 5 * $t['per_attr'];
        }
        if ($sum >= 10000) {
            $bad('market: poids des types');
        }
        $mu = $m['upgrades'] ?? null;
        if (!is_array($mu)) {
            $bad('market: upgrades');
        }
        foreach ($mu as $uid => $u) {
            $uid = (string)$uid;
            if (preg_match(self::ID_REGEX, $uid) !== 1 || !is_array($u) || !self::validText($u['name'] ?? null, 120) || !self::validText($u['description'] ?? null, 300)
                || !$int($u['max_level'] ?? null, 1, 20) || !$int($u['min_rep'] ?? null, 0, $maxRep)
                || !is_array($u['costs'] ?? null) || !array_is_list($u['costs']) || count($u['costs']) !== $u['max_level']
                || (array_key_exists('family', $u) && !in_array($u['family'], self::MASTERY_FAMILIES, true))) {
                $bad("market: amélioration $uid");
            }
            foreach ($u['costs'] as $c) {
                if (!$int($c, 1, 1000000)) {
                    $bad("market: amélioration $uid: costs");
                }
            }
        }
        $fn = $cu['first_names'] ?? null;
        $ti = $cu['titles'] ?? null;
        $li = $cu['lines'] ?? null;
        foreach ([$fn, $ti] as $list) {
            if (!is_array($list) || !array_is_list($list) || $list === []) {
                $bad('customers: listes');
            }
            foreach ($list as $t) {
                if (!self::validText($t, 40)) {
                    $bad('customers: texte');
                }
            }
        }
        if (!is_array($li) || !array_is_list($li) || count($li) !== 4) {
            $bad('customers: lines');
        }
        foreach ($li as $persona) {
            if (!is_array($persona) || !array_is_list($persona) || count($persona) !== 3) {
                $bad('customers: lines');
            }
            foreach ($persona as $t) {
                if (!self::validText($t, 200)) {
                    $bad('customers: ligne');
                }
            }
        }
    }

    private static function validateRequires(array $cat, string $id, array $u, ?string $tv, ?string $tk, callable $bad): void
    {
        $plantId = $tk === null ? null : ($tk === 'plant' ? $tv : $cat['mutations'][$tv]['result']);
        $direct = false;
        $rq = array_key_exists('requires', $u) ? $u['requires'] : [];
        if (!is_array($rq) || !array_is_list($rq) || count($rq) > self::MAX_REQUIRES) {
            $bad("amélioration $id: requires");
        }
        $discoverable = [];
        foreach ($cat['plants'] as $pid => $p) {
            if ($p['start_discovered']) {
                $discoverable[(string)$pid] = true;
            }
        }
        foreach ($cat['mutations'] as $m) {
            $discoverable[(string)$m['result']] = true;
        }
        foreach ($rq as $c) {
            $type = is_array($c) ? ($c['type'] ?? null) : null;
            if (!is_string($type) || !in_array($type, self::REQUIRE_TYPES, true)) {
                $bad("amélioration $id: requires.type");
            }
            $keys = array_keys($c);
            sort($keys);
            if ($type === 'discovered') {
                if ($keys !== ['plant', 'type'] || !is_string($c['plant']) || !isset($cat['plants'][$c['plant']])
                    || !isset($discoverable[$c['plant']])) {
                    $bad("amélioration $id: requires.discovered");
                }
                if ($c['plant'] === $plantId) {
                    $direct = true;
                }
            } else {
                if ($keys !== ['min', 'type', 'upgrade'] || !is_string($c['upgrade']) || $c['upgrade'] === $id
                    || !isset($cat['upgrades'][$c['upgrade']]) || !is_int($c['min'])
                    || $c['min'] < 1 || $c['min'] > $cat['upgrades'][$c['upgrade']]['max_level']) {
                    $bad("amélioration $id: requires.upgrade_level");
                }
            }
        }
        if ($plantId !== null && !$cat['plants'][$plantId]['start_discovered'] && !$direct) {
            $bad("amélioration $id: requires doit contenir discovered sur la plante cible");
        }
    }
}
