<?php
declare(strict_types=1);
// Motifs v9 d origine (avant simplification) : fixture pour tester le moteur generique (melanges, rotations 4, 5x5).
return [
    'clover_sandwich' => [
        'result' => 'lucky_clover',
        'chance_bp' => 700,
        'pattern' => ['kind' => 'sandwich', 'plant' => 'clover', 'mature' => true],
        'blueprint' => ['money' => 25, 'plants' => ['clover' => 15]],
    ],
    'sunflower_cross' => [
        'result' => 'sunflower',
        'chance_bp' => 1200,
        'pattern' => [
            'kind' => 'offsets',
            'mature' => true,
            'rotations' => 2,
            'cells' => [
                ['dr' => -1, 'dc' => 0, 'plant' => 'lucky_clover'],
                ['dr' => 1, 'dc' => 0, 'plant' => 'lucky_clover'],
                ['dr' => 0, 'dc' => -1, 'plant' => 'clover'],
                ['dr' => 0, 'dc' => 1, 'plant' => 'clover'],
            ],
        ],
        'blueprint' => ['money' => 200, 'plants' => ['lucky_clover' => 8]],
    ],
    'moon_lily_line' => [
        'result' => 'moon_lily',
        'chance_bp' => 1500,
        'pattern' => [
            'kind' => 'offsets',
            'mature' => true,
            'rotations' => 4,
            'cells' => [
                ['dr' => 0, 'dc' => 1, 'plant' => 'sunflower'],
                ['dr' => 0, 'dc' => 2, 'plant' => ['clover', 'lucky_clover']],
                ['dr' => 0, 'dc' => 3, 'plant' => 'sunflower'],
            ],
        ],
        'blueprint' => ['money' => 800, 'plants' => ['sunflower' => 5]],
    ],
    'golden_orchid_corners' => [
        'result' => 'golden_orchid',
        'chance_bp' => 1500,
        'pattern' => [
            'kind' => 'offsets',
            'mature' => true,
            'rotations' => 4,
            'cells' => [
                ['dr' => 0, 'dc' => 4, 'plant' => 'moon_lily'],
                ['dr' => 4, 'dc' => 0, 'plant' => 'moon_lily'],
                ['dr' => 4, 'dc' => 4, 'plant' => 'moon_lily'],
                ['dr' => 2, 'dc' => 2, 'plant' => 'sunflower'],
                ['dr' => 0, 'dc' => 2, 'plant' => ['clover', 'lucky_clover']],
                ['dr' => 2, 'dc' => 0, 'plant' => ['clover', 'lucky_clover']],
            ],
        ],
        'blueprint' => ['money' => 2500, 'plants' => ['moon_lily' => 5]],
    ],
];
