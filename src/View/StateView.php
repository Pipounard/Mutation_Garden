<?php
declare(strict_types=1);

namespace View;

use Game\GameState;
use Game\Locale;
use Game\Market;
use Game\Rules;
use Game\Stats;

final class StateView
{
    private const MESSAGES_EN = [
        'unknown_plant' => 'Unknown plant.',
        'not_discovered' => 'Plant not discovered yet.',
        'cell_out_of_range' => 'Invalid cell.',
        'cell_occupied' => 'This cell is already occupied.',
        'cell_empty' => 'This cell is empty.',
        'wilted' => 'The plant has withered.',
        'not_mature' => 'The plant is not ripe yet.',
        'no_seed' => 'You don\'t have this seed.',
        'invalid_quantity' => 'Invalid quantity.',
        'insufficient_funds' => 'Not enough money.',
        'insufficient_plants' => 'Not enough plants.',
        'inventory_full' => 'Inventory full.',
        'unknown_upgrade' => 'Unknown upgrade.',
        'locked' => 'This upgrade is locked.',
        'max_level' => 'Maximum level reached.',
        'bad_request' => 'Invalid request.',
        'csrf' => 'Invalid security token. Reload the page.',
        'method_not_allowed' => 'Method not allowed.',
        'payload_too_large' => 'Request too large.',
        'unsupported_media_type' => 'Unsupported content type.',
        'server_error' => 'Internal server error.',
        'outdated' => 'The game has been updated. Reload the page to continue.',
        'not_for_sale' => 'This seed is not for sale.',
        'seed_shop_locked' => 'Unlock this plant\'s seed sale first.',
        'import_too_large' => 'Save code too large.',
        'import_bad_format' => 'Invalid save code format.',
        'import_bad_checksum' => 'The save code is corrupted or was copied incorrectly.',
        'import_bad_json' => 'The save code content is unreadable.',
        'import_unsupported_version' => 'This save version is not supported.',
        'import_invalid_state' => 'The save data is invalid.',
        'garden_out_of_range' => 'This garden does not exist.',
        'unknown_recipe' => 'Unknown plan.',
        'blueprint_locked' => 'This plan is not available yet.',
        'blueprint_owned' => 'You already own this plan.',
        'gardener_locked' => 'You don\'t have a gardener yet.',
        'market_locked' => 'The market is not open yet.',
        'market_open' => 'The market is already open.',
        'no_customer' => 'There is no customer at the stand.',
        'insufficient_tokens' => 'Not enough Golden Tokens.',
    ];

    /** Messages FR (mêmes codes que MESSAGES_EN). */
    private const MESSAGES_FR = [
        'unknown_plant' => 'Plante inconnue.',
        'not_discovered' => 'Plante pas encore découverte.',
        'cell_out_of_range' => 'Case invalide.',
        'cell_occupied' => 'Cette case est déjà occupée.',
        'cell_empty' => 'Cette case est vide.',
        'wilted' => 'La plante est fanée.',
        'not_mature' => "La plante n'est pas encore mûre.",
        'no_seed' => "Vous n'avez pas cette graine.",
        'invalid_quantity' => 'Quantité invalide.',
        'insufficient_funds' => "Pas assez d'argent.",
        'insufficient_plants' => 'Pas assez de plantes.',
        'inventory_full' => 'Inventaire plein.',
        'unknown_upgrade' => 'Amélioration inconnue.',
        'locked' => 'Cette amélioration est verrouillée.',
        'max_level' => 'Niveau maximum atteint.',
        'bad_request' => 'Requête invalide.',
        'csrf' => 'Jeton de sécurité invalide. Rechargez la page.',
        'method_not_allowed' => 'Méthode non autorisée.',
        'payload_too_large' => 'Requête trop volumineuse.',
        'unsupported_media_type' => 'Type de contenu non pris en charge.',
        'server_error' => 'Erreur interne du serveur.',
        'outdated' => 'Le jeu a été mis à jour. Rechargez la page pour continuer.',
        'not_for_sale' => "Cette graine n'est pas en vente.",
        'seed_shop_locked' => "Débloquez d'abord la vente de graines de cette plante.",
        'import_too_large' => 'Code de sauvegarde trop volumineux.',
        'import_bad_format' => 'Format du code de sauvegarde invalide.',
        'import_bad_checksum' => 'Le code de sauvegarde est corrompu ou mal copié.',
        'import_bad_json' => 'Le contenu du code de sauvegarde est illisible.',
        'import_unsupported_version' => "Cette version de sauvegarde n'est pas prise en charge.",
        'import_invalid_state' => 'Les données de sauvegarde sont invalides.',
        'garden_out_of_range' => "Ce jardin n'existe pas.",
        'unknown_recipe' => 'Plan inconnu.',
        'blueprint_locked' => "Ce plan n'est pas encore disponible.",
        'blueprint_owned' => 'Vous possédez déjà ce plan.',
        'gardener_locked' => "Vous n'avez pas encore de jardinier.",
        'market_locked' => "Le marché n'est pas encore ouvert.",
        'market_open' => 'Le marché est déjà ouvert.',
        'no_customer' => 'Aucun client au stand.',
        'insufficient_tokens' => "Pas assez de Golden Tokens.",
    ];

    public static function message(string $code, string $lang = 'en'): string
    {
        $tbl = $lang === 'fr' ? self::MESSAGES_FR : self::MESSAGES_EN;
        return $tbl[$code] ?? $tbl['server_error'];
    }

    /** Tous les messages sous la forme [code => ['en'=>..., 'fr'=>...]]. */
    public static function messages(): array
    {
        $o = [];
        foreach (self::MESSAGES_EN as $k => $v) {
            $o[$k] = ['en' => $v, 'fr' => self::MESSAGES_FR[$k]];
        }
        return $o;
    }

    /** Plans visibles : plante précédente découverte ou plan déjà acquis. Ids opaques "bpN". */
    private static function blueprints(GameState $s, array $cat, string $lang): array
    {
        $out = [];
        $n = 0;
        foreach ($cat['mutations'] as $rid => $m) {
            $n++;
            $rid = (string)$rid;
            $byTokens = isset($m['blueprint']['tokens']);
            $prev = $byTokens ? (string)Rules::prevPlant($cat, $m['result']) : (string)array_key_first($m['blueprint']['plants']);
            $owned = in_array($rid, $s->blueprints, true);
            if (!$owned && (!isset($s->discovered[$prev]) || ($byTokens && !Market::isOpen($cat, $s)))) {
                continue;
            }
            $e = ['recipe' => 'bp' . $n, 'owned' => $owned];
            if ($owned || isset($s->discovered[$m['result']])) {
                $e['result'] = $m['result'];
                $e['result_name'] = Locale::text($cat['plants'][$m['result']]['name'], $lang);
            }
            if (!$owned) {
                $e['cost'] = $byTokens ? ['tokens' => $m['blueprint']['tokens']] : ['money' => $m['blueprint']['money'], 'plants' => (object)$m['blueprint']['plants']];
            } else {
                $p = $m['pattern'];
                if ($p['kind'] === 'sandwich') {
                    $pat = ['kind' => 'sandwich', 'rotations' => 2, 'mature' => $p['mature'], 'plant' => $p['plant']];
                } else {
                    $cells = [];
                    foreach ($p['cells'] as $c) {
                        $cells[] = ['dr' => $c['dr'], 'dc' => $c['dc'], 'plants' => is_array($c['plant']) ? array_values($c['plant']) : [$c['plant']]];
                    }
                    $pat = ['kind' => 'offsets', 'rotations' => $p['rotations'], 'mature' => $p['mature'], 'cells' => $cells];
                }
                $e['pattern'] = $pat;
                $e['min_grid'] = Rules::patternMinGrid($p);
                $e['chance_bp'] = Rules::mutationChanceBp($cat, $s, $rid);
            }
            $out[] = $e;
        }
        return $out;
    }

    /**
     * Tous les niveaux d'une amélioration visible (indice 0 = sans amélioration) : effet et coût.
     * Dès le premier palier verrouillé, plus rien n'est révélé (ni effet, ni coût, ni plante).
     * @return list<array<string,mixed>>
     */
    private static function levels(array $cat, GameState $s, string $id, int $level, int $max): array
    {
        $out = [];
        $locked = false;
        for ($n = 0; $n <= $max; $n++) {
            $locked = $locked || ($n > $level && !Rules::levelUnlocked($cat, $s, $id, $n));
            if ($locked) {
                $out[] = ['locked' => true];
                continue;
            }
            $hyp = $s->with(['upgrades' => array_merge($s->upgrades, [$id => $n])]);
            $cost = $n === 0 ? null : Rules::upgradeCost($cat['upgrades'][$id], $n);
            $out[] = [
                'value' => Rules::effectValue($cat, $hyp, $id),
                'cost' => $cost === null ? null : ['money' => $cost['money'], 'plants' => (object)$cost['plants']],
            ];
        }
        return $out;
    }

    /** Monnaies déjà accessibles, lues dans l'état ; une monnaie pas encore débloquée n'est pas annoncée. @return list<array<string,mixed>> */
    private static function currencies(GameState $s, array $cat, string $lang): array
    {
        $out = [];
        foreach ($cat['currencies'] ?? [] as $id => $c) {
            if ($c['visible'] === 'market_open' && !Market::isOpen($cat, $s)) {
                continue;
            }
            $out[] = [
                'id' => (string)$id,
                'name' => Locale::text($c['name'], $lang),
                'description' => Locale::text($c['description'], $lang),
                'icon' => $c['icon'],
                'tint' => $c['tint'],
                'main' => $c['main'],
                'amount' => $s->{$c['field']},
            ];
        }
        return $out;
    }

    /** Jardinier : null sans amélioration ; sinon niveau, jardin, case et zone calculée par le serveur. */
    private static function gardener(GameState $s, array $cat): ?array
    {
        $p = Rules::gardenerPos($cat, $s);
        if ($p === null) {
            return null;
        }
        return [
            'level' => Rules::gardenerLevel($cat, $s),
            'garden' => $p['g'],
            'cell' => $p['r'] * $s->sizeOf($p['g']) + $p['c'],
            'zone' => Rules::gardenerZone($cat, $s),
        ];
    }

    /** Plantes non découvertes issues d'un plan payé en jetons (lotus) : absentes de la vue (aucune fuite). @return array<string,true> */
    private static function hiddenPlants(GameState $s, array $cat): array
    {
        $h = [];
        foreach ($cat['mutations'] as $m) {
            if (isset($m['blueprint']['tokens']) && !isset($s->discovered[$m['result']])) {
                $h[(string)$m['result']] = true;
            }
        }
        return $h;
    }

    /** Golden Market : rien n'est exposé tant que l'orchid n'est pas découverte ; fermé : coût d'ouverture seulement. */
    private static function market(GameState $s, array $cat, float $now, string $lang): array
    {
        if (!Market::unlocked($cat, $s)) {
            return ['status' => 'locked'];
        }
        $oc = $cat['market']['open_cost'];
        if (!Market::isOpen($cat, $s)) {
            $can = true;
            foreach ($oc as $pid => $q) {
                $can = $can && ($s->plants[$pid] ?? 0) >= $q;
            }
            return ['status' => 'closed', 'open_cost' => (object)$oc, 'can_open' => $can];
        }
        $m = $s->market;
        $lvl = Market::level($cat, $s);
        $pts = $cat['market']['rep_points'];
        $customer = null;
        if ($m['customer'] !== null) {
            $c = $m['customer'];
            $cu = $cat['customers'];
            $items = [];
            foreach ($c['items'] as $it) {
                $items[] = [
                    'plant' => $it['plant'],
                    'name' => Locale::text($cat['plants'][$it['plant']]['name'], $lang),
                    'qty' => $it['qty'],
                    'owned' => (int)($s->plants[$it['plant']] ?? 0),
                ];
            }
            $customer = [
                'type' => $c['type'],
                'name' => Locale::text($cu['first_names'][$c['name'][0]], $lang) . ', ' . Locale::text($cu['titles'][$c['name'][1]], $lang),
                'persona' => $c['persona'],
                'line' => Locale::text($cu['lines'][$c['persona']][$c['line']], $lang),
                'items' => $items,
                'reward' => Market::previewReward($cat, $s, $c, $now),
                'can_deliver' => Market::canDeliver($s, $c),
            ];
        }
        $ups = [];
        $mastery = [];
        foreach ($cat['market']['upgrades'] as $id => $u) {
            $id = (string)$id;
            $isM = isset($u['family']);
            $level = Market::up($s, $id);
            if ($level === 0 && ($lvl < $u['min_rep'] || ($isM && !Market::masteryUnlocked($cat, $s, $u['family'])))) {
                $isM ? $mastery[] = ['id' => $id, 'locked' => true] : $ups[] = ['id' => $id, 'locked' => true];
                continue;
            }
            $cost = $level < $u['max_level'] ? (int)$u['costs'][$level] : null;
            $levels = [];
            foreach (range(0, (int)$u['max_level']) as $n) {
                [$unit, $value] = Market::effectAt($cat, $s, $id, $n);
                $levels[] = ['value' => $value, 'cost' => $n === 0 ? null : (int)$u['costs'][$n - 1]];
            }
            $entry = [
                'id' => $id,
                'locked' => false,
                'name' => Locale::text($u['name'], $lang),
                'description' => Locale::text($u['description'], $lang),
                'level' => $level,
                'max_level' => $u['max_level'],
                'unit' => $unit,
                'current' => $levels[$level]['value'],
                'next' => $levels[$level + 1]['value'] ?? null,
                'levels' => $levels,
                'next_cost' => $cost,
                'can_buy' => $cost !== null && $s->tokens >= $cost,
            ];
            $isM ? $mastery[] = $entry : $ups[] = $entry;
        }
        return [
            'status' => 'open',
            'tokens' => $s->tokens,
            'next_in' => $m['customer'] !== null ? 0 : max(0, (int)ceil($m['next_at'] - $now)),
            'customer' => $customer,
            'stats' => ['delivered' => $m['stats']['delivered'], 'earned' => $m['stats']['earned'], 'vip_seen' => $m['stats']['vip_seen'],
                'streak' => $m['streak'], 'best_streak' => $m['best_streak']],
            'rep' => ['level' => $lvl, 'points' => $m['rep'], 'next_at_points' => $pts[$lvl + 1] ?? null],
            'upgrades' => $ups,
            'mastery' => $mastery,
        ];
    }

    public static function build(GameState $s, array $cat, float $now, string $lang = 'en'): array
    {
        $gardens = [];
        $glevel = Rules::gardenerLevel($cat, $s);
        foreach ($s->gardens as $gi => $garden) {
            $cells = [];
            foreach ($garden as $c) {
                if ($c === null) {
                    $cells[] = null;
                    continue;
                }
                $status = Rules::status($c, $now);
                $span = $c['ready_at'] - $c['planted_at'];
                $progress = $span > 0 ? ($now - $c['planted_at']) / $span : 1.0;
                $cells[] = [
                    'plant' => $c['plant'],
                    'planted_at' => $c['planted_at'],
                    'ready_at' => $c['ready_at'],
                    'wilt_at' => $c['wilt_at'],
                    'progress' => max(0.0, min(1.0, $progress)),
                    'status' => $status,
                    'mature' => $status === 'mature',
                    'origin' => $c['origin'],
                ];
            }
            $entry = ['size' => $s->sizeOf($gi), 'cells' => $cells];
            if ($glevel > 0) {
                // configuration de chaque parcelle : 0..3 (bit 1 récolte auto, bit 2 replantation auto)
                $entry['auto'] = array_map(static fn(int $i): int => Rules::cellCfg($s, $gi, $i), array_keys($garden));
            }
            $gardens[] = $entry;
        }
        $pc = [];
        $hidden = self::hiddenPlants($s, $cat);
        foreach ($cat['plants'] as $id => $p) {
            $id = (string)$id;
            if (isset($hidden[$id])) {
                continue;
            }
            if (isset($s->discovered[$id])) {
                $pc[$id] = [
                    'name' => Locale::text($p['name'], $lang),
                    'icon' => $p['icon'] ?? null,
                    'tint' => $p['tint'] ?? null,
                    'category' => isset($p['category']) ? ['id' => $p['category'], 'name' => Locale::text($cat['categories'][$p['category']], $lang)] : null,
                    'grow_seconds' => Rules::growSeconds($cat, $s, $id),
                    'base_grow_seconds' => $p['grow_seconds'],
                    'wilt_seconds' => Rules::wiltSeconds($cat, $s, $id),
                    'sell_price' => $p['sell_price'],
                    'seed_free' => $p['seed_free'],
                    'seed_price' => Rules::seedShopOpen($cat, $s, (string)$id) ? Rules::seedPrice($cat, $s, (string)$id) : null,
                    'seed_chance' => $p['seed_chance'],
                    'seed_chance_effective' => Rules::seedChancePct($cat, $s, $id),
                    'sell_bonus_pct' => Rules::sellBonusPct($cat, $s, $id),
                    'sell_price_effective' => (float)($p['sell_price'] * (100 + Rules::sellBonusPct($cat, $s, $id)) / 100),
                    'discovered' => true,
                ];
            } else {
                $pc[$id] = [
                    'name' => '???',
                    'grow_seconds' => null,
                    'base_grow_seconds' => null,
                    'wilt_seconds' => null,
                    'sell_price' => null,
                    'seed_free' => $p['seed_free'],
                    'seed_chance' => null,
                    'seed_chance_effective' => null,
                    'sell_bonus_pct' => 0,
                    'sell_price_effective' => null,
                    'discovered' => false,
                ];
            }
        }
        $ups = [];
        foreach ($cat['upgrades'] as $id => $u) {
            $id = (string)$id;
            if (!Rules::isUpgradeVisible($cat, $s, $id)) {
                continue;
            }
            $level = $s->upgrades[$id] ?? 0;
            $max = Rules::effectiveMaxLevel($cat, $s, $id);
            $next = null;
            $nextVal = null;
            $nextLocked = $level < $max && !Rules::levelUnlocked($cat, $s, $id, $level + 1);
            if ($level < $max && !$nextLocked) {
                $c = Rules::upgradeCost($u, $level + 1);
                $next = ['money' => $c['money'], 'plants' => (object)$c['plants']];
                $hyp = $s->with(['upgrades' => array_merge($s->upgrades, [$id => $level + 1])]);
                $nextVal = Rules::effectValue($cat, $hyp, $id);
            }
            $e = $u['effect'];
            $structural = in_array($e['type'], Rules::STRUCTURAL, true);
            $isRecipe = $e['type'] === 'mutation_chance_bp';
            $tid = $structural ? null : ($isRecipe ? $e['recipe'] : $e['plant']);
            $plantId = $structural ? null : ($isRecipe ? $cat['mutations'][$tid]['result'] : $tid);
            $ups[$id] = [
                'name' => Locale::text($u['name'], $lang),
                'description' => Locale::text($u['description'], $lang),
                'level' => $level,
                'max_level' => $max,
                'bonus_levels' => $max - (int)$u['max_level'],
                'effect_type' => $e['type'],
                'target' => $structural
                    ? ['kind' => in_array($e['type'], ['gardener', 'gardener_clean'], true) ? 'gardener' : 'garden', 'id' => null, 'plant_id' => null, 'plant_name' => null]
                    : [
                        'kind' => $isRecipe ? 'recipe' : 'plant',
                        'id' => $isRecipe ? Rules::opaqueRecipe($cat, $tid) : $tid,
                        'plant_id' => $plantId,
                        'plant_name' => isset($s->discovered[$plantId]) ? Locale::text($cat['plants'][$plantId]['name'], $lang) : '???',
                    ],
                'unit' => ['grow_time_pct' => 'seconds', 'sell_price_pct' => 'bonus_pct', 'mutation_chance_bp' => 'bp', 'seed_chance_pct' => 'pct', 'grid_size' => 'size', 'second_grid_size' => 'size', 'extra_garden' => 'count', 'gardener' => 'gardener', 'gardener_clean' => 'auto', 'wilt_time_pct' => 'bonus_pct', 'seed_shop' => 'lock'][$e['type']],
                'current' => Rules::effectValue($cat, $s, $id),
                'next' => $nextVal,
                'next_cost' => $next,
                'next_locked' => $nextLocked,
                'next_lock_kind' => $nextLocked ? Rules::levelLockKind($cat, $s, $id, $level + 1) : null,
                'levels' => self::levels($cat, $s, $id, $level, $max),
            ];
        }
        return [
            'server_time' => $now,
            'money' => $s->money,
            'currencies' => self::currencies($s, $cat, $lang),
            'grid' => ['size' => $s->gridSize, 'cells' => $gardens[0]['cells']],
            'grid_size' => $s->gridSize,
            'gardens' => $gardens,
            'blueprints' => self::blueprints($s, $cat, $lang),
            'gardener' => self::gardener($s, $cat),
            'max_count' => Rules::MAX_COUNT,
            'seeds' => (object)array_diff_key($s->seeds, $hidden),
            'plants' => (object)array_diff_key($s->plants, $hidden),
            'plants_catalog' => (object)$pc,
            'upgrades' => (object)$ups,
            'market' => self::market($s, $cat, $now, $lang),
            'stats' => Stats::view($s),
            'locked_upgrades' => count($cat['upgrades']) - count($ups),
        ];
    }
}
