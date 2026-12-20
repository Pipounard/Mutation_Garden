<?php
declare(strict_types=1);

namespace Game;

/** Golden Market : clients, récompenses, réputation, série. Logique pure (RNG et temps injectés). */
final class Market
{
    public const MAX_REP = 1000000;
    public const MAX_SERIAL = 2147483647;
    public const MAX_STAT = 2147483647;
    public const MAX_QTY = 200;

    public static function enabled(array $cat): bool
    {
        return isset($cat['market']['plants'], $cat['market']['types'], $cat['market']['upgrades'], $cat['market']['open_cost'], $cat['customers']['first_names']);
    }

    public static function gatePlant(array $cat): string
    {
        return (string)array_key_first($cat['market']['open_cost']);
    }

    /** L'orchid (plante-clé) est découverte : le marché existe pour le joueur. */
    public static function unlocked(array $cat, GameState $s): bool
    {
        return self::enabled($cat) && isset($s->discovered[self::gatePlant($cat)]);
    }

    public static function isOpen(array $cat, GameState $s): bool
    {
        return self::enabled($cat) && ($s->market['open'] ?? false) === true;
    }

    public static function up(GameState $s, string $id): int
    {
        return (int)($s->market['ups'][$id] ?? 0);
    }

    public static function repLevel(array $cat, int $rep): int
    {
        $lv = 0;
        foreach ($cat['market']['rep_points'] as $i => $p) {
            if ($rep >= $p) {
                $lv = (int)$i;
            }
        }
        return $lv;
    }

    /** Mastery d'une famille : au moins une amélioration classique de la famille est au max classique. */
    public static function masteryUnlocked(array $cat, GameState $s, string $family): bool
    {
        foreach ($cat['upgrades'] as $id => $u) {
            if ($u['effect']['type'] === $family && ($s->upgrades[$id] ?? 0) >= (int)$u['max_level']) {
                return true;
            }
        }
        return false;
    }

    public static function level(array $cat, GameState $s): int
    {
        return self::repLevel($cat, (int)($s->market['rep'] ?? 0));
    }

    /** Délai entre deux clients (s). */
    public static function delay(array $cat, GameState $s): int
    {
        $m = $cat['market'];
        return max((int)$m['delay_min'], intdiv((int)$m['delay_base'] * (100 - 10 * self::up($s, 'market_frequency')), 100));
    }

    /** Effet d'une amélioration du marché à un niveau donné, pour l'affichage. @return array{0:string,1:int} unité, valeur */
    public static function effectAt(array $cat, GameState $s, string $id, int $level): array
    {
        $m = $s->market;
        $m['ups'][$id] = $level;
        $hyp = $s->with(['market' => $m]);
        if (isset($cat['market']['upgrades'][$id]['family'])) {
            return ['levels', 2 * $level];
        }
        return match ($id) {
            'market_frequency' => ['seconds', self::delay($cat, $hyp)],
            'market_attraction' => ['bp', self::specialBp($cat, $hyp)],
            'market_contracts' => ['contracts', $level],
            default => ['bonus_pct', 10 * $level],
        };
    }

    /** Chance (bp) qu'un client ne soit pas ordinaire, selon la réputation et les contrats actuels (même règle que le tirage). */
    private static function specialBp(array $cat, GameState $s): int
    {
        $bp = 0;
        foreach ($cat['market']['types'] as $tid => $t) {
            if ($tid !== 'normal' && self::typeAllowed($t, self::level($cat, $s), self::up($s, 'market_contracts'))) {
                $bp += $t['base'] + $t['per_attr'] * self::up($s, 'market_attraction');
            }
        }
        return min(10000, $bp);
    }

    private static function typeAllowed(array $t, int $replvl, int $contracts): bool
    {
        return $replvl >= $t['min_rep'] && $contracts >= $t['min_contracts'];
    }

    /** Nombre maximal d'espèces d'un type. */
    public static function maxSpecies(array $t, int $contracts): int
    {
        return $t['species'] + (($t['extra_pct'] > 0 && $contracts >= 1) ? 1 : 0);
    }

    /** Quantité maximale par espèce (même formule que le tirage). */
    public static function qtyMax(array $cat, string $plant, string $type, int $contracts): int
    {
        $p = $cat['market']['plants'][$plant];
        $hi = $contracts >= 2 ? intdiv($p['hi'] * 3 + 1, 2) : $p['hi'];
        return max(1, min(self::MAX_QTY, intdiv($hi * $cat['market']['types'][$type]['qty_pct'] + 50, 100)));
    }

    /** Plantes demandables (découvertes, réputation suffisante, plancher du type), dans l'ordre du catalogue. @return list<string> */
    private static function candidates(array $cat, GameState $s, ?string $minPlant, int $replvl): array
    {
        $out = [];
        $on = $minPlant === null;
        foreach ($cat['plants'] as $id => $_) {
            $id = (string)$id;
            if ($id === $minPlant) {
                $on = true;
            }
            $p = $cat['market']['plants'][$id] ?? null;
            if ($on && $p !== null && isset($s->discovered[$id]) && $p['rep_min'] <= $replvl) {
                $out[] = $id;
            }
        }
        return $out;
    }

    /**
     * Génère un client (ou null s'il n'existe aucune plante demandable). Ordre des tirages :
     * type, nombre d'espèces, espèces, quantités, persona, prénom, titre, ligne.
     * @return ?array le client (id = serial + 1)
     */
    public static function generate(array $cat, GameState $s, float $now, callable $rng): ?array
    {
        $m = $cat['market'];
        $replvl = self::level($cat, $s);
        $contracts = self::up($s, 'market_contracts');
        $attr = self::up($s, 'market_attraction');
        $r = $rng(1, 10000);
        $type = 'normal';
        $acc = 0;
        foreach ($m['types'] as $tid => $t) {
            if ($tid === 'normal') {
                break;
            }
            $acc += $t['base'] + $t['per_attr'] * $attr;
            if ($r <= $acc) {
                $type = (string)$tid;
                break;
            }
        }
        if (!self::typeAllowed($m['types'][$type], $replvl, $contracts)) {
            $type = 'normal';
        }
        $t = $m['types'][$type];
        $cands = self::candidates($cat, $s, $t['min_plant'], $replvl);
        if ($cands === [] && $t['min_plant'] !== null) {
            $cands = self::candidates($cat, $s, null, $replvl);
        }
        if ($cands === []) {
            return null;
        }
        $want = $t['species'];
        if ($t['extra_pct'] > 0 && $contracts >= 1 && $rng(1, 100) <= $t['extra_pct']) {
            $want++;
        }
        $want = max(1, min($want, count($cands)));
        $boost = $contracts >= 3;
        $items = [];
        for ($i = 0; $i < $want; $i++) {
            $w = [];
            $total = 0;
            foreach ($cands as $id) {
                $w[$id] = $m['plants'][$id]['weight'] * (($boost && !empty($m['plants'][$id]['boost'])) ? 2 : 1);
                $total += $w[$id];
            }
            $pick = $rng(1, $total);
            $chosen = (string)array_key_last($w);
            foreach ($w as $id => $wt) {
                $pick -= $wt;
                if ($pick <= 0) {
                    $chosen = (string)$id;
                    break;
                }
            }
            $cands = array_values(array_diff($cands, [$chosen]));
            $items[] = ['plant' => $chosen, 'qty' => 0];
        }
        foreach ($items as $k => $it) {
            $p = $m['plants'][$it['plant']];
            $hi = $contracts >= 2 ? intdiv($p['hi'] * 3 + 1, 2) : $p['hi'];
            $q = $rng($p['lo'], $hi);
            $items[$k]['qty'] = max(1, min(self::MAX_QTY, intdiv($q * $t['qty_pct'] + 50, 100)));
        }
        $persona = $rng(0, 3);
        $first = $rng(0, count($cat['customers']['first_names']) - 1);
        $title = $rng(0, count($cat['customers']['titles']) - 1);
        $line = $rng(0, 2);
        return [
            'id' => min(self::MAX_SERIAL, (int)($s->market['serial'] ?? 0) + 1),
            'type' => $type,
            'persona' => $persona,
            'name' => [$first, $title],
            'line' => $line,
            'items' => $items,
            'arrived_at' => $now,
        ];
    }

    public static function streakBp(int $streak): int
    {
        return $streak >= 10 ? 2000 : ($streak >= 5 ? 1000 : ($streak >= 3 ? 500 : 0));
    }

    /** Série après une livraison à $now (la série repart à 1 si la fenêtre est dépassée). */
    public static function nextStreak(array $cat, GameState $s, array $customer, float $now): int
    {
        $win = (float)$cat['market']['streak_window'];
        $last = (float)($s->market['last_deliver_at'] ?? 0.0);
        $recent = $last > 0.0 && ($now - $last) <= $win + self::delay($cat, $s);
        return ($now - $customer['arrived_at'] <= $win && $recent) ? (int)$s->market['streak'] + 1 : 1;
    }

    /** Récompense en jetons (entier, recalculée, jamais lue d'une sauvegarde). */
    public static function reward(array $cat, GameState $s, array $customer, bool $perfect, int $streakBp): int
    {
        $m = $cat['market'];
        $t = $m['types'][$customer['type']];
        $base = 0;
        foreach ($customer['items'] as $it) {
            $base += $it['qty'] * $m['plants'][$it['plant']]['unit'];
        }
        $bp = self::up($s, 'market_deals') * 1000 + self::level($cat, $s) * 200
            + ($customer['type'] !== 'normal' ? self::up($s, 'market_generous') * 1000 : 0)
            + ($perfect ? 1000 : 0) + $streakBp;
        return max(1, min(Rules::MAX_TOKENS, intdiv($base * $t['reward_bp'] * (10000 + $bp) + 50000000, 100000000)));
    }

    /** Aperçu (sans perfect, avec la série qu'aurait la livraison maintenant). */
    public static function previewReward(array $cat, GameState $s, array $customer, float $now): int
    {
        return self::reward($cat, $s, $customer, false, self::streakBp(self::nextStreak($cat, $s, $customer, $now)));
    }

    public static function canDeliver(GameState $s, array $customer): bool
    {
        foreach ($customer['items'] as $it) {
            if (($s->plants[$it['plant']] ?? 0) < $it['qty']) {
                return false;
            }
        }
        return true;
    }

    /** Valide un client importé ; null si invalide. */
    public static function parseCustomer(mixed $c, array $cat, array $discovered, int $contracts, float $now): ?array
    {
        if (!is_array($c) || !is_int($c['id'] ?? null) || $c['id'] < 1 || $c['id'] > self::MAX_SERIAL) {
            return null;
        }
        $type = $c['type'] ?? null;
        if (!is_string($type) || !isset($cat['market']['types'][$type])) {
            return null;
        }
        $t = $cat['market']['types'][$type];
        $name = $c['name'] ?? null;
        if (!is_array($name) || !array_is_list($name) || count($name) !== 2
            || !is_int($name[0]) || $name[0] < 0 || $name[0] >= count($cat['customers']['first_names'])
            || !is_int($name[1]) || $name[1] < 0 || $name[1] >= count($cat['customers']['titles'])) {
            return null;
        }
        if (!is_int($c['persona'] ?? null) || $c['persona'] < 0 || $c['persona'] > 3 || !is_int($c['line'] ?? null) || $c['line'] < 0 || $c['line'] > 2) {
            return null;
        }
        $arr = $c['arrived_at'] ?? null;
        if ((!is_int($arr) && !is_float($arr)) || !is_finite((float)$arr)) {
            return null;
        }
        $items = $c['items'] ?? null;
        if (!is_array($items) || !array_is_list($items) || $items === [] || count($items) > self::maxSpecies($t, $contracts)) {
            return null;
        }
        $out = [];
        $seen = [];
        foreach ($items as $it) {
            $p = is_array($it) ? ($it['plant'] ?? null) : null;
            $q = is_array($it) ? ($it['qty'] ?? null) : null;
            if (!is_string($p) || !isset($cat['market']['plants'][$p]) || !isset($discovered[$p]) || isset($seen[$p])
                || !is_int($q) || $q < 1 || $q > self::qtyMax($cat, $p, $type, $contracts)) {
                return null;
            }
            $seen[$p] = true;
            $out[] = ['plant' => $p, 'qty' => $q];
        }
        return ['id' => $c['id'], 'type' => $type, 'persona' => $c['persona'], 'name' => [$name[0], $name[1]], 'line' => $c['line'],
            'items' => $out, 'arrived_at' => max($now - 1e9, min((float)$arr, $now))];
    }

    /** @return array un marché neuf (fermé), ups à 0 selon le catalogue */
    public static function fresh(array $cat): array
    {
        $m = GameState::EMPTY_MARKET;
        if (self::enabled($cat)) {
            foreach ($cat['market']['upgrades'] as $id => $_) {
                $m['ups'][(string)$id] = 0;
            }
        }
        return $m;
    }

    private static function bounded(mixed $v, int $max): int
    {
        return is_int($v) ? max(0, min($v, $max)) : 0;
    }

    /** Parse (et répare) le marché d'une sauvegarde. Jamais d'exception ; aucune récompense n'est lue. */
    public static function parse(mixed $raw, array $cat, array $discovered, float $now): array
    {
        $m = self::fresh($cat);
        if (!self::enabled($cat) || !is_array($raw) || ($raw['open'] ?? false) !== true || !isset($discovered[self::gatePlant($cat)])) {
            return $m;
        }
        $delayAt = static fn(array $ups): float => $now + max((float)$cat['market']['delay_min'], (float)intdiv((int)$cat['market']['delay_base'] * (100 - 10 * (int)($ups['market_frequency'] ?? 0)), 100));
        $ups = $m['ups'];
        $ru = is_array($raw['ups'] ?? null) ? $raw['ups'] : [];
        foreach ($cat['market']['upgrades'] as $id => $u) {
            $ups[(string)$id] = self::bounded($ru[$id] ?? null, (int)$u['max_level']);
        }
        $rs = is_array($raw['stats'] ?? null) ? $raw['stats'] : [];
        $streak = self::bounded($raw['streak'] ?? null, self::MAX_REP);
        $best = self::bounded($raw['best_streak'] ?? null, self::MAX_REP);
        $nextAt = $raw['next_at'] ?? null;
        $nextAt = ((is_int($nextAt) || is_float($nextAt)) && is_finite((float)$nextAt) && $nextAt <= $now + 600) ? (float)$nextAt : $delayAt($ups);
        $last = $raw['last_deliver_at'] ?? null;
        $last = ((is_int($last) || is_float($last)) && is_finite((float)$last)) ? max(0.0, min((float)$last, $now)) : 0.0;
        $customer = self::parseCustomer($raw['customer'] ?? null, $cat, $discovered, $ups['market_contracts'] ?? 0, $now);
        if ($customer === null && ($raw['customer'] ?? null) !== null) {
            $nextAt = $delayAt($ups);
        }
        $serial = self::bounded($raw['serial'] ?? null, self::MAX_SERIAL);
        if ($customer !== null) {
            $serial = max($serial, $customer['id']);
        }
        return [
            'open' => true,
            'next_at' => $nextAt,
            'serial' => $serial,
            'customer' => $customer,
            'rep' => self::bounded($raw['rep'] ?? null, self::MAX_REP),
            'streak' => min($streak, $best),
            'best_streak' => $best,
            'last_deliver_at' => $last,
            'stats' => [
                'delivered' => self::bounded($rs['delivered'] ?? null, self::MAX_STAT),
                'earned' => self::bounded($rs['earned'] ?? null, Rules::MAX_MONEY),
                'vip_seen' => self::bounded($rs['vip_seen'] ?? null, self::MAX_STAT),
            ],
            'ups' => $ups,
        ];
    }

}
