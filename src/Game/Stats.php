<?php
declare(strict_types=1);

namespace Game;

/**
 * Compteurs de la partie en cours (onglet Statistiques). Purement informatifs : aucune règle du jeu ne les lit.
 * Forme : ['since' => float, 'complete' => bool, TOTALS => int, 'found' => [plante => instant], 'plants' => [plante => [PLANT => int]]]
 * 'complete' est faux pour une partie commencée avant les compteurs : ils partent alors de la mise à jour.
 */
final class Stats
{
    public const MAX = 1_000_000_000_000_000;
    /** Au-delà de ce nombre de cycles sans nouvelles du client, le joueur était absent : pas de temps de jeu. */
    private const ACTIVE_STEPS = 2;

    public const TOTALS = [
        'play_seconds', 'earned', 'sales', 'best_sale', 'max_money',
        'spent_upgrades', 'spent_blueprints', 'spent_seeds', 'upgrades_bought', 'tokens_spent',
    ];
    public const PLANT = [
        'planted', 'harvested', 'auto', 'mutated', 'lost', 'pulled',
        'sold', 'income', 'used', 'seeds_won', 'seeds_bought',
    ];

    public static function fresh(array $cat, array $discovered, float $now, bool $complete): array
    {
        $found = [];
        if ($complete) {
            foreach ($discovered as $id => $_) {
                $found[(string)$id] = $now;
            }
        }
        $plants = [];
        foreach ($cat['plants'] as $id => $_) {
            $plants[(string)$id] = array_fill_keys(self::PLANT, 0);
        }
        return ['since' => $now, 'complete' => $complete] + array_fill_keys(self::TOTALS, 0) + ['found' => $found, 'plants' => $plants];
    }

    /** Ajoute aux totaux. */
    public static function total(array $st, array $inc): array
    {
        foreach ($inc as $k => $n) {
            $st[$k] = min(self::MAX, $st[$k] + $n);
        }
        return $st;
    }

    /** Ajoute aux compteurs d'une plante. */
    public static function plant(array $st, string $plant, array $inc): array
    {
        $st['plants'][$plant] = self::total($st['plants'][$plant] ?? array_fill_keys(self::PLANT, 0), $inc);
        return $st;
    }

    /** Plantes dépensées (améliorations, plans, marché, livraisons). @param array<string,int> $plants */
    public static function used(array $st, array $plants): array
    {
        foreach ($plants as $pid => $q) {
            $st = self::plant($st, (string)$pid, ['used' => $q]);
        }
        return $st;
    }

    public static function sale(array $st, string $plant, int $qty, int $gain, int $money): array
    {
        $st = self::plant(self::total($st, ['earned' => $gain, 'sales' => 1]), $plant, ['sold' => $qty, 'income' => $gain]);
        $st['best_sale'] = max($st['best_sale'], $gain);
        $st['max_money'] = max($st['max_money'], $money);
        return $st;
    }

    /** Cycles de mutation écoulés : compte le temps de jeu, sauf après une absence. */
    public static function played(array $st, int $steps, int $interval): array
    {
        return $steps <= self::ACTIVE_STEPS ? self::total($st, ['play_seconds' => $steps * $interval]) : $st;
    }

    public static function found(array $st, string $plant, float $t): array
    {
        $st['found'][$plant] ??= $t;
        return $st;
    }

    /** Lecture d'une sauvegarde : jamais d'exception, valeurs bornées. Absent (ancienne partie) : compteurs neufs. */
    public static function parse(mixed $raw, array $cat, array $discovered, float $now): array
    {
        $st = self::fresh($cat, $discovered, $now, false);
        if (!is_array($raw)) {
            return $st;
        }
        $num = static fn(mixed $v): ?float => (is_int($v) || is_float($v)) && is_finite((float)$v) ? max(0.0, min((float)$v, $now)) : null;
        $int = static fn(mixed $v): int => is_int($v) ? max(0, min($v, self::MAX)) : 0;
        $st['since'] = $num($raw['since'] ?? null) ?? $now;
        $st['complete'] = ($raw['complete'] ?? null) === true;
        foreach (self::TOTALS as $k) {
            $st[$k] = $int($raw[$k] ?? null);
        }
        foreach ($cat['plants'] as $id => $_) {
            $id = (string)$id;
            $t = $num($raw['found'][$id] ?? null);
            if ($t !== null && isset($discovered[$id])) {
                $st['found'][$id] = $t;
            }
            foreach (self::PLANT as $k) {
                $st['plants'][$id][$k] = $int($raw['plants'][$id][$k] ?? null);
            }
        }
        return $st;
    }

    /** Vue publique : seules les plantes découvertes y figurent. */
    public static function view(GameState $s): array
    {
        $st = $s->stats;
        $st['max_money'] = max($st['max_money'], $s->money);
        $st['found'] = (object)array_intersect_key($st['found'], $s->discovered);
        $st['plants'] = (object)array_intersect_key($st['plants'], $s->discovered);
        return $st;
    }
}
