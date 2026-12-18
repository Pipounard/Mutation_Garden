<?php
declare(strict_types=1);

// 'blueprint' : prix du plan (argent + plante précédant exactement 'result' dans plants.php).
// kind 'offsets' : cases relatives à la case vide cible ; 'plant' = id ou liste d'ids (mélange).
return [
    'clover_sandwich' => [
        'result' => 'lucky_clover',
        'chance_bp' => 700,
        'pattern' => ['kind' => 'sandwich', 'plant' => 'clover', 'mature' => true],
        'blueprint' => ['money' => 25, 'plants' => ['clover' => 15]],
    ],
    // Couronne : les 8 voisines de la case vide sont des trèfles à 4 feuilles mûrs.
    'sunflower_cross' => [
        'result' => 'sunflower',
        'chance_bp' => 1200,
        'pattern' => [
            'kind' => 'offsets',
            'mature' => true,
            'rotations' => 1,
            'cells' => [
                ['dr' => -1, 'dc' => -1, 'plant' => 'lucky_clover'],
                ['dr' => -1, 'dc' => 0, 'plant' => 'lucky_clover'],
                ['dr' => -1, 'dc' => 1, 'plant' => 'lucky_clover'],
                ['dr' => 0, 'dc' => -1, 'plant' => 'lucky_clover'],
                ['dr' => 0, 'dc' => 1, 'plant' => 'lucky_clover'],
                ['dr' => 1, 'dc' => -1, 'plant' => 'lucky_clover'],
                ['dr' => 1, 'dc' => 0, 'plant' => 'lucky_clover'],
                ['dr' => 1, 'dc' => 1, 'plant' => 'lucky_clover'],
            ],
        ],
        'blueprint' => ['money' => 200, 'plants' => ['lucky_clover' => 8]],
    ],
    // Croix : tournesols à gauche et à droite, trèfles à 4 feuilles en haut et en bas (ou l'inverse).
    'moon_lily_line' => [
        'result' => 'moon_lily',
        'chance_bp' => 1500,
        'pattern' => [
            'kind' => 'offsets',
            'mature' => true,
            'rotations' => 4,
            'cells' => [
                ['dr' => 0, 'dc' => -1, 'plant' => 'sunflower'],
                ['dr' => 0, 'dc' => 1, 'plant' => 'sunflower'],
                ['dr' => -1, 'dc' => 0, 'plant' => 'lucky_clover'],
                ['dr' => 1, 'dc' => 0, 'plant' => 'lucky_clover'],
            ],
        ],
        'blueprint' => ['money' => 800, 'plants' => ['sunflower' => 5]],
    ],
    // X : lys de lune dans les 4 coins autour de la case vide.
    'golden_orchid_corners' => [
        'result' => 'golden_orchid',
        'chance_bp' => 1500,
        'pattern' => [
            'kind' => 'offsets',
            'mature' => true,
            'rotations' => 1,
            'cells' => [
                ['dr' => -1, 'dc' => -1, 'plant' => 'moon_lily'],
                ['dr' => -1, 'dc' => 1, 'plant' => 'moon_lily'],
                ['dr' => 1, 'dc' => -1, 'plant' => 'moon_lily'],
                ['dr' => 1, 'dc' => 1, 'plant' => 'moon_lily'],
            ],
        ],
        'blueprint' => ['money' => 2500, 'plants' => ['moon_lily' => 5]],
    ],
    // Alignement céleste (5x5) : 4 orchidées dorées aux sommets cardinaux à distance 2, 8 lys de lune sur l'anneau 3x3.
    'celestial_alignment' => [
        'result' => 'celestial_lotus',
        'chance_bp' => 500,
        'pattern' => [
            'kind' => 'offsets',
            'mature' => true,
            'rotations' => 1,
            'cells' => [
                ['dr' => 0, 'dc' => -2, 'plant' => 'golden_orchid'],
                ['dr' => 0, 'dc' => 2, 'plant' => 'golden_orchid'],
                ['dr' => -2, 'dc' => 0, 'plant' => 'golden_orchid'],
                ['dr' => 2, 'dc' => 0, 'plant' => 'golden_orchid'],
                ['dr' => -1, 'dc' => -1, 'plant' => 'moon_lily'],
                ['dr' => -1, 'dc' => 0, 'plant' => 'moon_lily'],
                ['dr' => -1, 'dc' => 1, 'plant' => 'moon_lily'],
                ['dr' => 0, 'dc' => -1, 'plant' => 'moon_lily'],
                ['dr' => 0, 'dc' => 1, 'plant' => 'moon_lily'],
                ['dr' => 1, 'dc' => -1, 'plant' => 'moon_lily'],
                ['dr' => 1, 'dc' => 0, 'plant' => 'moon_lily'],
                ['dr' => 1, 'dc' => 1, 'plant' => 'moon_lily'],
            ],
        ],
        'blueprint' => ['tokens' => 500, 'requires_market' => true],
    ],
];
