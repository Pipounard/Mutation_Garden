<?php
declare(strict_types=1);

// Noms, titres et répliques des clients (EN/FR). Indices stockés dans l'état, textes traduits par la vue.
$n = static fn(string $s): array => ['en' => $s, 'fr' => $s];
return [
    'first_names' => [$n('Mabel'), $n('Orson'), $n('Ines'), $n('Tobias'), $n('Lila'), $n('Gus'), $n('Nora'), $n('Felix'), $n('Ada'), $n('Hugo'), $n('Maya'), $n('Otis')],
    'titles' => [
        ['en' => 'Florist', 'fr' => 'Fleuriste'],
        ['en' => 'Botanist', 'fr' => 'Botaniste'],
        ['en' => 'Herbalist', 'fr' => 'Herboriste'],
        ['en' => 'Apothecary', 'fr' => 'Apothicaire'],
        ['en' => 'Innkeeper', 'fr' => 'Aubergiste'],
        ['en' => 'Artist', 'fr' => 'Artiste'],
        ['en' => 'Naturalist', 'fr' => 'Naturaliste'],
        ['en' => 'Journalist', 'fr' => 'Journaliste'],
    ],
    // 4 personas x 3 répliques
    'lines' => [
        [
            ['en' => 'Good day! I would like these, please.', 'fr' => 'Bonjour ! Je voudrais ceci, s\'il vous plaît.'],
            ['en' => 'Your garden is lovely. I need a few things.', 'fr' => 'Votre jardin est charmant. Il me faut quelques plantes.'],
            ['en' => 'Just the usual, if you have it.', 'fr' => 'Comme d\'habitude, si vous en avez.'],
        ],
        [
            ['en' => 'Only the finest will do. Name your price.', 'fr' => 'Seul le meilleur fera l\'affaire. Annoncez votre prix.'],
            ['en' => 'Money is no object, but quality is.', 'fr' => 'L\'argent n\'est pas un problème, la qualité si.'],
            ['en' => 'I am told you grow the best. Prove it.', 'fr' => 'On dit que vous cultivez les meilleures. Prouvez-le.'],
        ],
        [
            ['en' => 'I have a big event coming up. Hurry, please.', 'fr' => 'J\'ai un grand événement bientôt. Faites vite, je vous prie.'],
            ['en' => 'This order is for someone very important.', 'fr' => 'Cette commande est pour quelqu\'un de très important.'],
            ['en' => 'I will pay well for a prompt delivery.', 'fr' => 'Je paierai bien une livraison rapide.'],
        ],
        [
            ['en' => 'Legends spoke of this market. Here is my order.', 'fr' => 'Les légendes parlaient de ce marché. Voici ma commande.'],
            ['en' => 'A golden day! I will take everything on this list.', 'fr' => 'Un jour doré ! Je prends tout ce qui est sur cette liste.'],
            ['en' => 'Rare plants for a rare occasion.', 'fr' => 'Des plantes rares pour une occasion rare.'],
        ],
    ],
];
