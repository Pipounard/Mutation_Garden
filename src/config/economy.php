<?php
declare(strict_types=1);

// Économie des améliorations : seul endroit où régler la progression des prix (formule : Rules::upgradeCost).
//
//   argent du niveau n = base x growth^(n-1) x milestone.factor^(nombre de paliers atteints)
//   niveau bonus (Mastery), en plus : x bonus.factor x bonus.growth^(rang du niveau bonus - 1), jamais sous bonus.min_money
//   plantes du niveau n = base x plants_growth^(n-1), arrondi au-dessus
//
// Le prix de base (niveau 1) reste dans upgrades.php, clé 'cost'. Une amélioration qui a des 'level_costs' (jardin,
// jardinier, terreau) garde ses prix écrits à la main. Après un réglage : php tests/sim_costs.php puis sim_progression.php.
return [
    // Multiplicateur par niveau selon l'effet, utilisé quand l'amélioration n'a pas le sien plus bas.
    'families' => [
        'grow_time_pct' => 1.50,
        'sell_price_pct' => 1.60,
        'seed_chance_pct' => 1.65,
        'mutation_chance_bp' => 1.75,
    ],

    // Multiplicateur propre à chaque amélioration. Beaucoup de niveaux ou petit effet : plus doux. Gros effet : plus raide.
    'growth' => [
        'clover_speed' => 1.50,
        'clover_price' => 1.50,
        'lucky_speed' => 1.50,
        'lucky_price' => 1.50,
        'lucky_mutation' => 1.65,
        'lucky_seed' => 1.65,
        'sunflower_speed' => 1.60,
        'sunflower_price' => 1.55,
        'sunflower_mutation' => 1.75,
        'sunflower_seed' => 1.65,
        'moon_lily_speed' => 1.85,          // 15 % par niveau : le plus fort des engrais
        'moon_lily_price' => 1.50,          // 10 niveaux
        'moon_lily_mutation' => 1.70,
        'moon_lily_seed' => 1.85,
        'golden_orchid_speed' => 1.35,      // 10 niveaux de 5 % seulement
        'golden_orchid_price' => 1.75,      // 20 % par niveau
        'golden_orchid_mutation' => 1.60,   // 8 niveaux
        'golden_orchid_seed' => 1.75,
        'lotus_speed' => 1.70,
        'lotus_price' => 1.85,              // 20 % par niveau sur la plante la plus chère
        'lotus_mutation' => 1.80,
        'lotus_seed' => 1.85,
    ],

    'plants_growth' => 1.35,

    // Palier de prestige : à partir des niveaux 5, 10, 15…, les prix montent d'un cran de plus.
    'milestone' => ['every' => 5, 'factor' => 1.25],

    // Niveaux bonus débloqués avec les Golden Tokens.
    'bonus' => ['factor' => 2.0, 'growth' => 1.10, 'min_money' => 2500],
];
