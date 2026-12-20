<?php
declare(strict_types=1);

// Catalogue du Golden Market (v11). Valeurs de départ, à valider par la simulation.
return [
    'open_cost' => ['golden_orchid' => 5],
    'first_delay' => 60,
    'delay_base' => 600,
    'delay_min' => 300,
    'streak_window' => 1800,
    'perfect_bp' => 800,
    'rep_points' => [0, 5, 15, 35, 70, 120],
    // du plus rare au plus commun ; 'normal' est le reste
    'types' => [
        'golden' => ['base' => 40, 'per_attr' => 10, 'min_rep' => 4, 'min_contracts' => 3, 'species' => 3, 'extra_pct' => 0, 'qty_pct' => 200, 'reward_bp' => 20000, 'rep' => 8, 'min_plant' => 'moon_lily'],
        'vip' => ['base' => 300, 'per_attr' => 100, 'min_rep' => 3, 'min_contracts' => 2, 'species' => 2, 'extra_pct' => 0, 'qty_pct' => 150, 'reward_bp' => 15000, 'rep' => 4, 'min_plant' => 'sunflower'],
        'rich' => ['base' => 1500, 'per_attr' => 200, 'min_rep' => 1, 'min_contracts' => 0, 'species' => 1, 'extra_pct' => 30, 'qty_pct' => 200, 'reward_bp' => 12000, 'rep' => 2, 'min_plant' => null],
        'normal' => ['base' => 0, 'per_attr' => 0, 'min_rep' => 0, 'min_contracts' => 0, 'species' => 1, 'extra_pct' => 25, 'qty_pct' => 100, 'reward_bp' => 10000, 'rep' => 1, 'min_plant' => null],
    ],
    // unit : jetons par plante ; weight : tirage ; rep_min : niveau de réputation ; lo/hi : quantité normale ; boost : poids x2 si contracts >= 3
    'plants' => [
        'clover' => ['unit' => 2, 'weight' => 10, 'rep_min' => 0, 'lo' => 20, 'hi' => 40],
        'lucky_clover' => ['unit' => 4, 'weight' => 20, 'rep_min' => 0, 'lo' => 10, 'hi' => 20],
        'sunflower' => ['unit' => 10, 'weight' => 30, 'rep_min' => 0, 'lo' => 5, 'hi' => 10],
        'moon_lily' => ['unit' => 28, 'weight' => 25, 'rep_min' => 1, 'lo' => 3, 'hi' => 6],
        'golden_orchid' => ['unit' => 80, 'weight' => 15, 'rep_min' => 2, 'lo' => 1, 'hi' => 3, 'boost' => true],
        'celestial_lotus' => ['unit' => 320, 'weight' => 10, 'rep_min' => 3, 'lo' => 1, 'hi' => 2, 'boost' => true],
    ],
    'upgrades' => [
        'market_frequency' => [
            'name' => ['en' => 'Steady Footfall', 'fr' => 'Affluence régulière'],
            'description' => ['en' => 'Customers arrive 10% sooner per level (minimum 5 minutes).', 'fr' => 'Les clients arrivent 10 % plus vite par niveau (minimum 5 minutes).'],
            'max_level' => 5, 'costs' => [40, 90, 160, 260, 400], 'min_rep' => 0,
        ],
        'market_deals' => [
            'name' => ['en' => 'Good Deals', 'fr' => 'Bonnes affaires'],
            'description' => ['en' => '+10% Golden Tokens per level.', 'fr' => '+10 % de Golden Tokens par niveau.'],
            'max_level' => 5, 'costs' => [60, 120, 200, 320, 500], 'min_rep' => 0,
        ],
        'market_attraction' => [
            'name' => ['en' => 'VIP Attraction', 'fr' => 'Attraction VIP'],
            'description' => ['en' => 'Wealthy, VIP and golden customers show up more often.', 'fr' => 'Les clients riches, VIP et dorés viennent plus souvent.'],
            'max_level' => 5, 'costs' => [50, 100, 180, 300, 460], 'min_rep' => 1,
        ],
        'market_generous' => [
            'name' => ['en' => 'Generous Patrons', 'fr' => 'Clientèle généreuse'],
            'description' => ['en' => '+10% tokens per level from non-ordinary customers.', 'fr' => '+10 % de jetons par niveau avec les clients hors du commun.'],
            'max_level' => 3, 'costs' => [120, 250, 450], 'min_rep' => 2,
        ],
        'market_contracts' => [
            'name' => ['en' => 'Contracts', 'fr' => 'Contrats'],
            'description' => ['en' => 'Level 1: orders of two species. Level 2: bigger orders and VIPs. Level 3: rare plants twice as likely and golden customers.', 'fr' => 'Niv. 1 : commandes de deux espèces. Niv. 2 : grosses commandes et VIP. Niv. 3 : plantes rares deux fois plus demandées et clients dorés.'],
            'max_level' => 3, 'costs' => [80, 200, 400], 'min_rep' => 2,
        ],
        'mastery_speed' => [
            'name' => ['en' => 'Mastery: Fertilizer', 'fr' => 'Maîtrise : engrais'],
            'description' => ['en' => 'Each level adds 2 maximum levels to every fertilizer.', 'fr' => 'Chaque niveau ajoute 2 niveaux maximum à tous les engrais.'],
            'max_level' => 2, 'costs' => [250, 600], 'min_rep' => 2, 'family' => 'grow_time_pct',
        ],
        'mastery_price' => [
            'name' => ['en' => 'Mastery: Price', 'fr' => 'Maîtrise : prix'],
            'description' => ['en' => 'Each level adds 2 maximum levels to every price upgrade.', 'fr' => 'Chaque niveau ajoute 2 niveaux maximum à toutes les améliorations de prix.'],
            'max_level' => 2, 'costs' => [400, 900], 'min_rep' => 2, 'family' => 'sell_price_pct',
        ],
        'mastery_mutation' => [
            'name' => ['en' => 'Mastery: Mutation', 'fr' => 'Maîtrise : mutation'],
            'description' => ['en' => 'Each level adds 2 maximum levels to every mutation upgrade (chance capped at 30%).', 'fr' => 'Chaque niveau ajoute 2 niveaux maximum à toutes les améliorations de mutation (chance plafonnée à 30 %).'],
            'max_level' => 2, 'costs' => [500, 1100], 'min_rep' => 2, 'family' => 'mutation_chance_bp',
        ],
    ],
];
