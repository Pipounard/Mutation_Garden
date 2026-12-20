<?php
declare(strict_types=1);

// Ajouter une plante ici suffit : inventaire, jardin et boutique la reprennent automatiquement.
// icon, tint (Rules::TINTS) et category (categories.php) sont facultatifs : sans eux, l'interface en choisit.
return [
    'clover' => [
        'name' => ['en' => 'Clover', 'fr' => 'Trèfle'],
        'icon' => '♣', 'tint' => 'leaf', 'category' => 'clovers',
        'grow_seconds' => 60,
        'wilt_seconds' => 600,
        'sell_price' => 5,
        'seed_free' => true,
        'seed_chance' => null,
        'seed_price' => null,
        'start_discovered' => true,
    ],
    'lucky_clover' => [
        'name' => ['en' => 'Four-Leaf Clover', 'fr' => 'Trèfle à 4 feuilles'],
        'icon' => '🍀︎', 'tint' => 'mint', 'category' => 'clovers',
        'grow_seconds' => 180,
        'wilt_seconds' => 600,
        'sell_price' => 40,
        'seed_free' => false,
        'seed_chance' => 50,
        'seed_price_pct' => 50, // % du prix de vente toutes améliorations de prix achetées (hors Mastery)
        'start_discovered' => false,
    ],
    'sunflower' => [
        'name' => ['en' => 'Sunflower', 'fr' => 'Tournesol'],
        'icon' => '✺', 'tint' => 'sun', 'category' => 'flowers',
        'grow_seconds' => 200,
        'wilt_seconds' => 600,
        'sell_price' => 250,
        'seed_free' => false,
        'seed_chance' => 60,
        'seed_price_pct' => 50, // % du prix de vente toutes améliorations de prix achetées (hors Mastery)
        'start_discovered' => false,
    ],
    'moon_lily' => [
        'name' => ['en' => 'Moon Lily', 'fr' => 'Lys lunaire'],
        'icon' => '☾', 'tint' => 'moon', 'category' => 'flowers',
        'grow_seconds' => 300,
        'wilt_seconds' => 540,
        'sell_price' => 2500,
        'seed_free' => false,
        'seed_chance' => 40,
        'seed_price_pct' => 50, // % du prix de vente toutes améliorations de prix achetées (hors Mastery)
        'start_discovered' => false,
    ],
    'golden_orchid' => [
        'name' => ['en' => 'Golden Orchid', 'fr' => 'Orchidée dorée'],
        'icon' => '❀', 'tint' => 'gold', 'category' => 'rare',
        'grow_seconds' => 480,
        'wilt_seconds' => 480,
        'sell_price' => 9000,
        'seed_free' => false,
        'seed_chance' => 25,
        'seed_price_pct' => 50, // % du prix de vente toutes améliorations de prix achetées (hors Mastery)
        'start_discovered' => false,
    ],
    'celestial_lotus' => [
        'name' => ['en' => 'Celestial Lotus', 'fr' => 'Lotus céleste'],
        'icon' => '✿', 'tint' => 'violet', 'category' => 'rare',
        'grow_seconds' => 720,
        'wilt_seconds' => 420,
        'sell_price' => 35000,
        'seed_free' => false,
        'seed_chance' => 5,
        'seed_price_pct' => 50, // % du prix de vente toutes améliorations de prix achetées (hors Mastery)
        'start_discovered' => false,
    ],
];
