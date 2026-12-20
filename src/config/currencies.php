<?php
declare(strict_types=1);

// Monnaies du jeu, dans l'ordre d'affichage. La barre de ressources se construit à partir de cette liste.
// Ajouter une monnaie : une propriété entière dans GameState, puis une entrée ici. Aucune modification de l'interface.
//   field   : propriété de GameState qui contient la quantité (seule source de vérité)
//   main    : true pour LA monnaie principale (exactement une), mise en avant
//   tint    : couleur, parmi Rules::TINTS (valeurs dans public/css/themes.css)
//   visible : 'always', ou 'market_open' (cachée tant que le Golden Market n'est pas ouvert)
return [
    'money' => [
        'name' => ['en' => 'Dollars', 'fr' => 'Dollars'],
        'description' => ['en' => 'Main currency, earned by selling plants.', 'fr' => 'Monnaie principale, gagnée en vendant des plantes.'],
        'icon' => '$', 'tint' => 'gold', 'main' => true, 'field' => 'money', 'visible' => 'always',
    ],
    'tokens' => [
        'name' => ['en' => 'Golden Tokens', 'fr' => 'Golden Tokens'],
        'description' => ['en' => 'Golden Market currency, earned by delivering orders.', 'fr' => 'Monnaie du Marché doré, gagnée en livrant des commandes.'],
        'icon' => '◈', 'tint' => 'sun', 'main' => false, 'field' => 'tokens', 'visible' => 'market_open',
    ],
];
