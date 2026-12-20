<?php
declare(strict_types=1);

namespace Game;

final class GameState
{
    public const VERSION = 10; // v10 : taille du second jardin indépendante
    public const EMPTY_MARKET = [
        'open' => false, 'next_at' => 0.0, 'serial' => 0, 'customer' => null, 'rep' => 0, 'streak' => 0, 'best_streak' => 0,
        'last_deliver_at' => 0.0, 'stats' => ['delivered' => 0, 'earned' => 0, 'vip_seen' => 0], 'ups' => [],
    ];

    /**
     * @param array<string,int> $seeds
     * @param array<string,int> $plants
     * @param array<string,true> $discovered
     * @param array<string,int> $upgrades
     * @param list<list<null|array{plant:string,planted_at:float,ready_at:float,wilt_at:float,origin:string}>> $gardens
     * @param list<string> $blueprints ids internes de recettes possédées
     */
    public function __construct(
        public readonly int $money,
        public readonly array $seeds,
        public readonly array $plants,
        public readonly array $discovered,
        public readonly array $upgrades,
        public readonly int $gridSize,
        public readonly array $gardens,
        public readonly float $mutLast,
        public readonly array $blueprints = [],
        public readonly ?array $gardener = null,
        public readonly array $cellCfg = [],
        public readonly int $tokens = 0,
        public readonly array $market = self::EMPTY_MARKET,
        public readonly array $stats = [],
    ) {
    }

    /** Côté du jardin $g (les jardins sont carrés, chacun avec sa taille). */
    public function sizeOf(int $g): int
    {
        return self::side($this->gardens[$g] ?? []);
    }

    private static function side(array $cells): int
    {
        return (int)round(sqrt(count($cells)));
    }

    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }

    public static function new(array $cat, float $now): self
    {
        $plants = [];
        $seeds = [];
        $disc = [];
        foreach ($cat['plants'] as $id => $p) {
            $id = (string)$id;
            $plants[$id] = 0;
            if (!$p['seed_free']) {
                $seeds[$id] = 0;
            }
            if ($p['start_discovered']) {
                $disc[$id] = true;
            }
        }
        $ups = [];
        foreach ($cat['upgrades'] as $id => $_) {
            $ups[(string)$id] = 0;
        }
        $size = Rules::DEFAULT_GRID_SIZE;
        return new self(0, $seeds, $plants, $disc, $ups, $size, [array_fill(0, $size * $size, null)], $now, [], null, [], 0, Market::fresh($cat), Stats::fresh($cat, $disc, $now, true));
    }

    public function toArray(): array
    {
        return [
            'v' => self::VERSION,
            'money' => $this->money,
            'seeds' => $this->seeds,
            'plants' => $this->plants,
            'discovered' => $this->discovered,
            'upgrades' => $this->upgrades,
            'grid_size' => $this->gridSize,
            'gardens' => $this->gardens,
            'blueprints' => $this->blueprints,
            'mut_last' => $this->mutLast,
            'gardener' => $this->gardener,
            'cell_cfg' => $this->cellCfg,
            'tokens' => $this->tokens,
            'market' => $this->market,
            'stats' => $this->stats,
        ];
    }

    private static function num(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) {
            $f = (float)$v;
            return is_finite($f) ? $f : null;
        }
        return null;
    }

    private static function count(mixed $v, int $max): int
    {
        if (!is_int($v) || $v < 0) {
            return 0;
        }
        return min($v, $max);
    }

    public static function fromArray(mixed $raw, array $cat, float $now): self
    {
        $v = is_array($raw) ? ($raw['v'] ?? null) : null;
        if (!is_array($raw) || !is_int($v) || ($v < 4 || $v > self::VERSION)) {
            return self::new($cat, $now);
        }
        $s = self::new($cat, $now);
        $money = self::count($raw['money'] ?? null, Rules::MAX_MONEY);

        $seeds = $s->seeds;
        $plants = $s->plants;
        $rs = is_array($raw['seeds'] ?? null) ? $raw['seeds'] : [];
        $rp = is_array($raw['plants'] ?? null) ? $raw['plants'] : [];
        foreach ($seeds as $id => $_) {
            $seeds[$id] = self::count($rs[$id] ?? null, Rules::MAX_COUNT);
        }
        foreach ($plants as $id => $_) {
            $plants[$id] = self::count($rp[$id] ?? null, Rules::MAX_COUNT);
        }

        $disc = $s->discovered;
        $rd = is_array($raw['discovered'] ?? null) ? $raw['discovered'] : [];
        foreach ($cat['plants'] as $id => $_) {
            if (($rd[$id] ?? null) === true) {
                $disc[(string)$id] = true;
            }
        }

        // marché AVANT les améliorations : les niveaux Mastery légitimes relèvent le max effectif (ni écrêtés ni remboursés)
        $market = $v >= 9 ? Market::parse($raw['market'] ?? null, $cat, $disc, $now) : Market::fresh($cat);
        $tokens = $market['open'] ? self::count($raw['tokens'] ?? null, Rules::MAX_TOKENS) : 0;

        $ups = $s->upgrades;
        $ru = is_array($raw['upgrades'] ?? null) ? $raw['upgrades'] : [];
        foreach ($cat['upgrades'] as $id => $u) {
            $max = Rules::effectiveMaxLevel($cat, $market['ups'], (string)$id);
            $raw_lvl = $ru[$id] ?? null;
            $ups[(string)$id] = self::count($raw_lvl, $max);
            if (is_int($raw_lvl) && $raw_lvl > $max) {
                // niveau au-dessus du nouveau max : borné et remboursé (idempotent, le niveau est ensuite <= max)
                for ($l = $max + 1; $l <= min($raw_lvl, $max + 100); $l++) {
                    $c = Rules::upgradeCost($u, $l);
                    $money = min(Rules::MAX_MONEY, $money + $c['money']);
                    foreach ($c['plants'] as $pid => $q) {
                        $plants[$pid] = min(Rules::MAX_COUNT, ($plants[$pid] ?? 0) + $q);
                    }
                }
            }
        }

        $size = Rules::gridSizeFor($cat, $ups);
        $nGardens = Rules::gardenCountFor($cat, $ups);
        if ($v < 10 && $nGardens > 1) {
            // avant v10 le second jardin avait la taille du premier : niveaux équivalents offerts, aucune case perdue
            foreach ($cat['upgrades'] as $id => $u) {
                if ($u['effect']['type'] === 'second_grid_size') {
                    $ups[(string)$id] = min($u['max_level'], max($ups[(string)$id], $size - Rules::DEFAULT_GRID_SIZE));
                }
            }
        }
        $size2 = Rules::secondGridSizeFor($cat, $ups);
        $rawSize = $raw['grid_size'] ?? null;
        $rawSize = is_int($rawSize) ? ($v >= 6 ? max(3, min(5, $rawSize)) : max(1, min(Rules::MAX_GRID_SIZE, $rawSize))) : Rules::DEFAULT_GRID_SIZE;
        $gardens = [];
        if ($v >= 6) {
            $rg = is_array($raw['gardens'] ?? null) && array_is_list($raw['gardens']) ? $raw['gardens'] : [];
            for ($g = 0; $g < $nGardens; $g++) {
                // v10 : la taille de chaque jardin suivant se lit dans son nombre de cases
                $from = $g === 0 || $v < 10 ? $rawSize : max(3, min(5, self::side(is_array($rg[$g] ?? null) ? $rg[$g] : [])));
                $gardens[] = Rules::remapCells(self::parseCells($rg[$g] ?? null, $from, $cat, $now, $v, $ups), $from, $g === 0 ? $size : $size2);
            }
        } else {
            $gardens[] = Rules::remapCells(self::parseCells($raw['cells'] ?? null, $rawSize, $cat, $now, $v, $ups), $rawSize, $size);
            for ($g = 1; $g < $nGardens; $g++) {
                $gardens[] = array_fill(0, $size2 * $size2, null);
            }
        }

        $blueprints = [];
        if ($v >= 6) {
            $rb = is_array($raw['blueprints'] ?? null) && array_is_list($raw['blueprints']) ? array_slice($raw['blueprints'], 0, 16) : [];
            foreach ($cat['mutations'] as $rid => $_) {
                if (in_array((string)$rid, $rb, true)) {
                    $blueprints[] = (string)$rid;
                }
            }
        } elseif (isset($cat['mutations']['clover_sandwich'])) {
            $blueprints = ['clover_sandwich'];
        }

        $ml = self::num($raw['mut_last'] ?? null);
        $floor = $now - Rules::maxMutationSteps($cat) * Rules::mutationInterval($cat);
        $ml = $ml === null ? $now : max($floor, min($ml, $now));

        [$gardener, $cellCfg] = $v >= 7 ? self::parseGardener($raw, $nGardens, $v, $size) : [null, []];

        return new self($money, $seeds, $plants, $disc, $ups, $size, $gardens, $ml, $blueprints, $gardener, $cellCfg, $tokens, $market, Stats::parse($raw['stats'] ?? null, $cat, $disc, $now));
    }

    /**
     * Position du Jardinier {g,r,c} et sa configuration.
     * v8 : la configuration appartient au jardinier, clés relatives "dr:dc" (-1..1) => 0..2 (3 = défaut, non stocké) ;
     *      elle le suit quand il se déplace.
     * v7 : clés absolues "g:r:c" ; migrées en relatif autour de la position du jardinier (le reste est abandonné).
     * Toute valeur hors bornes est ignorée.
     * @return array{0:?array,1:array<string,int>}
     */
    private static function parseGardener(array $raw, int $nGardens, int $v, int $size): array
    {
        $in = static fn(mixed $x, int $max): bool => is_int($x) && $x >= 0 && $x < $max;
        $okVal = static fn(mixed $val): bool => is_int($val) && $val >= 0 && $val < Rules::CFG_DEFAULT;
        $gp = $raw['gardener'] ?? null;
        $gardener = null;
        if (is_array($gp) && $in($gp['g'] ?? null, $nGardens) && $in($gp['r'] ?? null, 5) && $in($gp['c'] ?? null, 5)) {
            $gardener = ['g' => $gp['g'], 'r' => $gp['r'], 'c' => $gp['c']];
        }
        $cfg = [];
        $rc = $raw['cell_cfg'] ?? null;
        if (!is_array($rc)) {
            return [$gardener, $cfg];
        }
        if ($v >= 8) {
            foreach (array_slice($rc, 0, 9, true) as $k => $val) {
                if (is_string($k) && preg_match('/\A(-1|0|1):(-1|0|1)\z/', $k) === 1 && $okVal($val)) {
                    $cfg[$k] = $val;
                }
            }
            return [$gardener, $cfg];
        }
        // migration v7 : même position par défaut et même bornage que Rules::gardenerPos
        $p = $gardener ?? ['g' => 0, 'r' => 1, 'c' => 1];
        $pr = min($p['r'], $size - 1);
        $pc = min($p['c'], $size - 1);
        foreach (array_slice($rc, 0, 64, true) as $k => $val) {
            if (!is_string($k) || preg_match('/\A([01]):([0-4]):([0-4])\z/', $k, $m) !== 1 || !$okVal($val) || (int)$m[1] !== $p['g']) {
                continue;
            }
            $dr = (int)$m[2] - $pr;
            $dc = (int)$m[3] - $pc;
            if (abs($dr) <= 1 && abs($dc) <= 1) {
                $cfg[$dr . ':' . $dc] = $val;
            }
        }
        return [$gardener, $cfg];
    }

    /** @return list<?array> size*size cases ; vide si la forme est invalide */
    private static function parseCells(mixed $rc, int $size, array $cat, float $now, int $v, array $ups): array
    {
        $cells = array_fill(0, $size * $size, null);
        if (!is_array($rc) || !array_is_list($rc) || count($rc) !== $size * $size) {
            return $cells;
        }
        foreach ($rc as $i => $c) {
            if (!is_array($c) || !is_string($c['plant'] ?? null) || !isset($cat['plants'][$c['plant']])) {
                continue;
            }
            $pa = self::num($c['planted_at'] ?? null);
            $ra = self::num($c['ready_at'] ?? null);
            if ($pa === null || $ra === null) {
                continue;
            }
            $pa = max($now - 1e9, min($pa, $now));
            $ra = max($pa, min($ra, $now + (float)$cat['plants'][$c['plant']]['grow_seconds']));
            $wa = self::num($c['wilt_at'] ?? null);
            if ($wa === null) {
                continue;
            }
            $wa = max($ra + 1.0, min($wa, $ra + (float)Rules::wiltSeconds($cat, $ups, $c['plant'])));
            $origin = ($v >= 5 && ($c['origin'] ?? null) === Rules::ORIGIN_MUTATION) ? Rules::ORIGIN_MUTATION : Rules::ORIGIN_SEED;
            $cells[$i] = ['plant' => $c['plant'], 'planted_at' => $pa, 'ready_at' => $ra, 'wilt_at' => $wa, 'origin' => $origin];
        }
        return $cells;
    }

    /**
     * Import non fiable : rejet de la FORME, clamp des valeurs, réparation de cohérence.
     * @throws \InvalidArgumentException
     */
    public static function fromImport(array $raw, array $cat, float $now): self
    {
        $bad = static function (string $m): never {
            throw new \InvalidArgumentException($m);
        };
        if (!is_int($raw['money'] ?? null)) {
            $bad('money');
        }
        foreach (['plants', 'upgrades', 'discovered'] as $k) {
            if (!is_array($raw[$k] ?? null)) {
                $bad($k);
            }
        }
        if (array_key_exists('seeds', $raw) && !is_array($raw['seeds'])) {
            $bad('seeds');
        }
        $size = $raw['grid_size'] ?? null;
        if (!is_int($size) || $size < 1 || $size > Rules::MAX_GRID_SIZE) {
            $bad('grid_size');
        }
        if (!in_array($raw['v'] ?? null, [6, 7, 8, 9, 10], true)) {
            $rc = $raw['cells'] ?? null;
            if (!is_array($rc) || !array_is_list($rc) || count($rc) !== $size * $size) {
                $bad('cells');
            }
        }
        if (self::num($raw['mut_last'] ?? null) === null) {
            $bad('mut_last');
        }
        $s = self::fromArray($raw, $cat, $now);
        $disc = $s->discovered;
        foreach ($cat['plants'] as $id => $_) {
            $id = (string)$id;
            if (($s->plants[$id] ?? 0) > 0 || ($s->seeds[$id] ?? 0) > 0) {
                $disc[$id] = true;
            }
        }
        foreach ($s->gardens as $g) {
            foreach ($g as $c) {
                if ($c !== null) {
                    $disc[$c['plant']] = true;
                }
            }
        }
        return $s->with(['discovered' => $disc]);
    }
}
