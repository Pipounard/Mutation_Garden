<?php
declare(strict_types=1);
// Tests v7 (inclus par run.php) : Locale, SaveCodec (export/import non fiable), reset, i18n serveur, themes (source).
// Helpers de run.php : test, ok, eq, near, mk, mkc, catalog, boom, seqRng.

use Game\{Rules, GameState, Engine, SaveCodec, SaveException, Locale};

$real7 = \Http\Boot::catalog();
$T7 = 1000000.0;

function st7(array $over = []): GameState {
    global $real7, $T7;
    return mk($real7, $T7, $over);
}
function sv(...$a): array { return json_decode((string)json_encode(\View\StateView::build(...$a), JSON_UNESCAPED_UNICODE), true); }
function b64u(string $raw): string { return rtrim(strtr(base64_encode($raw), '+/', '-_'), '='); }
/** Code JDM7 valide (checksum correct) pour un JSON brut. */
function code7(string $json): string { $p = b64u($json); return 'JDM7.' . $p . '.' . hash('crc32b', $p); }
function codeArr(array $a): string { return code7(json_encode($a, JSON_PRESERVE_ZERO_FRACTION)); }
/** @return string|GameState code d'erreur ou etat */
function dec7(string $code, ?array $cat = null, ?float $now = null): string|GameState {
    global $real7, $T7;
    try { return SaveCodec::decode($code, $cat ?? $real7, $now ?? $T7); } catch (SaveException $e) { return $e->errorCode; }
}
function base7(array $over = []): array { global $real7, $T7; return array_replace(legacy5(GameState::new($real7, $T7)->toArray()), $over); }

// ---------- Locale ----------
test('v7 Locale::pick : liste blanche stricte, repli en', function () {
    eq('en', Locale::pick('en')); eq('fr', Locale::pick('fr'));
    foreach ([null, '', 'FR', 'Fr', 'fr ', ' fr', 'fr,en', 'fr-FR', 'en,fr', '../', '../fr', "fr\n", "fr\0", 'de', str_repeat('a', 10240), str_repeat('fr', 5000), '<script>', '0', 'null'] as $h) {
        eq('en', Locale::pick($h), 'hostile : ' . var_export(substr((string)$h, 0, 20), true));
    }
    eq(['en', 'fr'], Locale::LANGS); eq('en', Locale::DEFAULT);
    eq('Bonjour', Locale::text(['en' => 'Hello', 'fr' => 'Bonjour'], 'fr'));
    eq('Hello', Locale::text(['en' => 'Hello'], 'fr'), 'repli en si cle manquante');
    eq('Hello', Locale::text(['en' => 'Hello', 'fr' => 'Bonjour'], 'zz'), 'langue inconnue => en');
});

// ---------- Catalogue i18n ----------
test('v7 catalogue reel : champs texte en {en,fr} exacts, valeurs de VIII.6', function () use ($real7) {
    Rules::validateCatalog($real7);
    $plants = ['clover' => ['Clover', 'Trèfle'], 'lucky_clover' => ['Four-Leaf Clover', 'Trèfle à 4 feuilles']];
    foreach ($plants as $id => [$en, $fr]) { eq(['en' => $en, 'fr' => $fr], $real7['plants'][$id]['name'], "plante $id"); }
    $ups = [
        'clover_speed' => ['Clover Fertilizer', 'Engrais à trèfle', 'Reduces Clover growth time', 'Réduit le temps de pousse du trèfle'],
        'clover_price' => ['Clover Price', 'Prix du trèfle', 'Increases the sell price of Clover', 'Augmente le prix de vente du trèfle'],
        'lucky_price' => ['Four-Leaf Clover Price', 'Prix du trèfle à 4 feuilles', 'Increases the sell price of Four-Leaf Clover', 'Augmente le prix de vente du trèfle à 4 feuilles'],
        'lucky_speed' => ['Four-Leaf Clover Fertilizer', 'Engrais du trèfle à 4 feuilles', 'Reduces Four-Leaf Clover growth time', 'Réduit le temps de pousse du trèfle à 4 feuilles'],
        'lucky_mutation' => ['Mutation Chance', 'Chance de mutation', 'Increases the chance of Clover mutating into Four-Leaf Clover', 'Augmente la chance que le trèfle mute en trèfle à 4 feuilles'],
        'lucky_seed' => ['Seed Chance', 'Chance de graine', 'Increases the chance of getting a Four-Leaf Clover seed', "Augmente la chance d'obtenir une graine de trèfle à 4 feuilles"],
    ];
    foreach ($ups as $id => [$ne, $nf, $de, $df]) {
        eq(['en' => $ne, 'fr' => $nf], $real7['upgrades'][$id]['name'], "nom $id");
        eq(['en' => $de, 'fr' => $df], $real7['upgrades'][$id]['description'], "description $id");
    }
});
test('v7 validateCatalog : texte joueur mal forme => rejet', function () use ($real7) {
    $bad = function (callable $mut) use ($real7): bool { $c = $real7; $mut($c); return tryCat($c); };
    ok($bad(function (&$c) { $c['plants']['clover']['name'] = 'Clover'; }), 'nom plante chaine simple');
    ok($bad(function (&$c) { $c['plants']['clover']['name'] = ['en' => 'Clover']; }), 'fr manquant');
    ok($bad(function (&$c) { $c['plants']['clover']['name'] = ['fr' => 'Trefle']; }), 'en manquant');
    ok($bad(function (&$c) { $c['plants']['clover']['name'] = ['en' => 'C', 'fr' => 'T', 'de' => 'K']; }), 'langue en trop');
    ok($bad(function (&$c) { $c['plants']['clover']['name'] = ['en' => '', 'fr' => 'T']; }), 'vide');
    ok($bad(function (&$c) { $c['plants']['clover']['name'] = ['en' => 'C', 'fr' => 5]; }), 'non chaine');
    ok($bad(function (&$c) { $c['plants']['clover']['name'] = ['en' => str_repeat('a', 121), 'fr' => 'T']; }), 'nom > 120');
    ok(!$bad(function (&$c) { $c['plants']['clover']['name'] = ['en' => str_repeat('a', 120), 'fr' => 'T']; }), 'nom = 120 ok');
    ok($bad(function (&$c) { $c['plants']['clover']['name'] = ['en' => "a\x01b", 'fr' => 'T']; }), 'caractere de controle');
    ok($bad(function (&$c) { $c['upgrades']['clover_speed']['description'] = str_repeat('x', 10); }), 'description chaine simple');
    ok($bad(function (&$c) { $c['upgrades']['clover_speed']['description'] = ['en' => str_repeat('a', 201), 'fr' => 'd']; }), 'description > 200');
    ok(!$bad(function (&$c) { $c['upgrades']['clover_speed']['description'] = ['en' => str_repeat('a', 200), 'fr' => 'd']; }), 'description = 200 ok');
    ok($bad(function (&$c) { $c['upgrades']['clover_speed']['name'] = ['en' => 'A', 'fr' => 'A', 'x' => 'A']; }), 'upgrade langue en trop');
});

// ---------- StateView EN / FR ----------
$MSG7 = [
    'unknown_plant' => ['Unknown plant.', 'Plante inconnue.'], 'not_discovered' => ['Plant not discovered yet.', 'Plante pas encore découverte.'],
    'cell_out_of_range' => ['Invalid cell.', 'Case invalide.'], 'cell_occupied' => ['This cell is already occupied.', 'Cette case est déjà occupée.'],
    'cell_empty' => ['This cell is empty.', 'Cette case est vide.'], 'wilted' => ['The plant has withered.', 'La plante est fanée.'],
    'not_mature' => ['The plant is not ripe yet.', "La plante n'est pas encore mûre."], 'no_seed' => ["You don't have this seed.", "Vous n'avez pas cette graine."],
    'invalid_quantity' => ['Invalid quantity.', 'Quantité invalide.'], 'insufficient_funds' => ['Not enough money.', "Pas assez d'argent."],
    'insufficient_plants' => ['Not enough plants.', 'Pas assez de plantes.'], 'inventory_full' => ['Inventory full.', 'Inventaire plein.'],
    'unknown_upgrade' => ['Unknown upgrade.', 'Amélioration inconnue.'], 'locked' => ['This upgrade is locked.', 'Cette amélioration est verrouillée.'],
    'max_level' => ['Maximum level reached.', 'Niveau maximum atteint.'], 'bad_request' => ['Invalid request.', 'Requête invalide.'],
    'csrf' => ['Invalid security token. Reload the page.', 'Jeton de sécurité invalide. Rechargez la page.'],
    'method_not_allowed' => ['Method not allowed.', 'Méthode non autorisée.'], 'payload_too_large' => ['Request too large.', 'Requête trop volumineuse.'],
    'unsupported_media_type' => ['Unsupported content type.', 'Type de contenu non pris en charge.'], 'server_error' => ['Internal server error.', 'Erreur interne du serveur.'],
    'import_too_large' => ['Save code too large.', 'Code de sauvegarde trop volumineux.'], 'import_bad_format' => ['Invalid save code format.', 'Format du code de sauvegarde invalide.'],
    'import_bad_checksum' => ['The save code is corrupted or was copied incorrectly.', 'Le code de sauvegarde est corrompu ou mal copié.'],
    'import_bad_json' => ['The save code content is unreadable.', 'Le contenu du code de sauvegarde est illisible.'],
    'import_unsupported_version' => ['This save version is not supported.', "Cette version de sauvegarde n'est pas prise en charge."],
    'import_invalid_state' => ['The save data is invalid.', 'Les données de sauvegarde sont invalides.'],
    'seed_shop_locked' => ["Unlock this plant's seed sale first.", "Débloquez d'abord la vente de graines de cette plante."],
    'not_for_sale' => ['This seed is not for sale.', "Cette graine n'est pas en vente."],
    'garden_out_of_range' => ['This garden does not exist.', "Ce jardin n'existe pas."],
    'unknown_recipe' => ['Unknown plan.', 'Plan inconnu.'],
    'blueprint_locked' => ['This plan is not available yet.', "Ce plan n'est pas encore disponible."],
    'blueprint_owned' => ['You already own this plan.', 'Vous possédez déjà ce plan.'],
    'gardener_locked' => ['You don\'t have a gardener yet.', "Vous n'avez pas encore de jardinier."],
    'market_locked' => ['The market is not open yet.', "Le marché n'est pas encore ouvert."],
    'market_open' => ['The market is already open.', 'Le marché est déjà ouvert.'],
    'no_customer' => ['There is no customer at the stand.', 'Aucun client au stand.'],
    'outdated' => ['The game has been updated. Reload the page to continue.', 'Le jeu a été mis à jour. Rechargez la page pour continuer.'],
    'insufficient_tokens' => ['Not enough Golden Tokens.', 'Pas assez de Golden Tokens.'],
];
test('v9 StateView::message : codes exacts EN et FR, repli', function () use ($MSG7) {
    eq(count(\View\StateView::messages()), count($MSG7));
    $k1 = array_keys($MSG7); $k2 = array_keys(\View\StateView::messages()); sort($k1); sort($k2); eq($k1, $k2, 'memes codes que messages()');
    foreach ($MSG7 as $code => [$en, $fr]) {
        eq($en, \View\StateView::message($code), "EN $code"); eq($en, \View\StateView::message($code, 'en'), "EN explicite $code");
        eq($fr, \View\StateView::message($code, 'fr'), "FR $code");
        ok(!preg_match('/[àâäçéèêëîïôöùûüÿœ]/ui', $en), "pas d accent en EN $code");
        ok($en !== $fr, "FR different de EN $code");
    }
    eq('Internal server error.', \View\StateView::message('zzz'), 'code inconnu => server_error EN');
    eq('Erreur interne du serveur.', \View\StateView::message('zzz', 'fr'), 'code inconnu FR');
    eq('Invalid request.', \View\StateView::message('bad_request', 'de'), 'langue hors liste => en');
});
test('v7 StateView::build : EN/FR, pas de spoiler en FR, repli', function () use ($real7, $T7) {
    $s = st7();
    $en = sv($s, $real7, $T7); $fr = sv($s, $real7, $T7, 'fr');
    eq('Clover', $en['plants_catalog']['clover']['name']); eq('Trèfle', $fr['plants_catalog']['clover']['name']);
    eq('???', $en['plants_catalog']['lucky_clover']['name']); eq('???', $fr['plants_catalog']['lucky_clover']['name']);
    eq('Clover Fertilizer', $en['upgrades']['clover_speed']['name']); eq('Engrais à trèfle', $fr['upgrades']['clover_speed']['name']);
    eq('Réduit le temps de pousse du trèfle', $fr['upgrades']['clover_speed']['description']);
    $j = json_encode($fr, JSON_UNESCAPED_UNICODE);
    ok(!str_contains($j, '4 feuilles') && !str_contains($j, 'Four-Leaf'), 'aucun spoiler lucky en FR avant decouverte');
    eq(['clover_speed'], array_keys($fr['upgrades']));
    eq(json_encode(sv($s, $real7, $T7, 'zz')), json_encode($en), 'langue inconnue => meme sortie que en');
    $d = st7(['discovered' => ['clover' => true, 'lucky_clover' => true]]);
    $f2 = sv($d, $real7, $T7, 'fr');
    eq('Trèfle à 4 feuilles', $f2['plants_catalog']['lucky_clover']['name']);
    eq('Chance de graine', $f2['upgrades']['lucky_seed']['name']);
    eq('Trèfle à 4 feuilles', $f2['upgrades']['lucky_seed']['target']['plant_name']);
    // FR et EN : memes cles et memes valeurs numeriques
    $strip = function ($v) use (&$strip) { if (is_array($v)) { $o = []; foreach ($v as $k => $x) { if ($k === 'name' || $k === 'description' || $k === 'plant_name' || $k === 'result_name' || $k === 'text') { continue; } $o[$k] = $strip($x); } return $o; } return $v; };
    $e2 = sv($d, $real7, $T7, 'en');
    eq($strip($e2), $strip($f2), 'FR et EN ne different que par les textes');
});
test('v7 completude EN/FR : EN sans francais, FR different, mots listes', function () use ($real7) {
    $walk = function ($v, string $lang, callable $f) use (&$walk) { if (is_array($v)) { foreach ($v as $k => $x) { if ($k === 'name' || $k === 'description') { if (is_array($x)) { $f($x[$lang] ?? '', $x); } } else { $walk($x, $lang, $f); } } } };
    $texts = [];
    foreach (['plants', 'upgrades'] as $sec) { foreach ($real7[$sec] as $id => $d) { foreach (['name', 'description'] as $k) { if (isset($d[$k])) { $texts["$sec.$id.$k"] = $d[$k]; } } } }
    ok(count($texts) >= 49);
    foreach ($texts as $k => $t) {
        eq(['en', 'fr'], array_keys($t), "$k cles"); eq([], fr_hits($t['en']), "$k EN sans francais : " . $t['en']);
        ok(trim($t['fr']) !== '', "$k FR non vide");
        if ($t['en'] !== 'Clover' || true) { ok($t['fr'] !== $t['en'], "$k FR different de EN"); }
    }
});

// ---------- SaveCodec ----------
test('v7 SaveCodec : vecteur CRC, format, aller-retour identique', function () use ($real7, $T7) {
    eq('cbf43926', hash('crc32b', '123456789'));
    $s = st7(['money' => 12345, 'plants' => ['clover' => 7, 'lucky_clover' => 2], 'seeds' => ['lucky_clover' => 5], 'discovered' => ['clover' => true, 'lucky_clover' => true],
        'upgrades' => ['clover_speed' => 3, 'lucky_speed' => 1], 'cells' => [mkc('clover', $T7 - 100, $T7 - 40, 600, 'mutation'), null, null, null, mkc('lucky_clover', $T7 - 100, $T7 - 40, 600), null, null, null, null], 'mut_last' => $T7 - 30.5]);
    $c = SaveCodec::encode($s);
    ok(preg_match('/\AJDM7\.[A-Za-z0-9_-]+\.[0-9a-f]{8}\z/', $c) === 1, 'forme du code');
    ok(!str_contains($c, '=') && !preg_match('/\s/', $c), 'pas de padding ni blanc');
    $parts = explode('.', $c); eq(hash('crc32b', $parts[1]), $parts[2], 'checksum = crc32b(payload)');
    $json = base64_decode(strtr($parts[1], '-_', '+/') . str_repeat('=', (4 - strlen($parts[1]) % 4) % 4), true);
    eq(array_keys($s->toArray()), array_keys(json_decode($json, true)), 'JSON == toArray');
    foreach (['csrf', 'PHPSESSID', 'lang', 'theme', 'csrf_token', 'session'] as $secret) { ok(stripos($json, $secret) === false, "pas de $secret dans l export"); }
    $back = dec7($c);
    ok($back instanceof GameState, 'decode ok : ' . (is_string($back) ? $back : ''));
    eq($s->toArray(), $back->toArray(), 'aller-retour identique');
    eq(\Game\GameState::VERSION, $back->toArray()['v']);
    eq($c, SaveCodec::encode($back), 'encode stable');
    // etat neuf
    $n = GameState::new($real7, $T7);
    eq($n->toArray(), dec7(SaveCodec::encode($n))->toArray(), 'etat neuf');
    // blancs et retours a la ligne tolerees
    $wrapped = chunk_split($c, 20, "\r\n") . "  \t";
    eq($s->toArray(), dec7($wrapped)->toArray(), 'blancs tolérés');
    eq($s->toArray(), dec7(" \n$c\n")->toArray(), 'blancs autour');
    // taille maximale : grille 8x8 pleine reste importable
    $cells = []; for ($i = 0; $i < 64; $i++) { $cells[] = mkc('clover', $T7 - 123456.789, $T7 - 60.123456, 600, 'seed'); }
    $big = GameState::fromArray(array_replace($n->toArray(), ['grid_size' => 8, 'cells' => $cells, 'discovered' => ['clover' => true, 'lucky_clover' => true], 'money' => 999999999999, 'plants' => ['clover' => 999999, 'lucky_clover' => 999999], 'seeds' => ['lucky_clover' => 999999]]), $real7, $T7);
    $bc = SaveCodec::encode($big);
    ok(strlen($bc) < SaveCodec::MAX_LEN / 2, 'export du pire cas (8x8) bien sous MAX_LEN : ' . strlen($bc));
    eq($big->toArray(), dec7($bc)->toArray(), 'grille 8x8 aller-retour');
});
test('v7 SaveCodec : chaque rejet a son code precis, et l ordre des controles', function () use ($real7, $T7) {
    $good = SaveCodec::encode(st7());
    [, $pl, $sum] = explode('.', $good);
    $exp = [
        'vide' => ['', 'import_bad_format'], 'espaces' => ["  \n ", 'import_bad_format'], 'sans prefixe' => [$pl . '.' . $sum, 'import_bad_format'],
        'JDM8' => ['JDM8.' . $pl . '.' . $sum, 'import_bad_format'], 'jdm7 minuscule' => ['jdm7.' . $pl . '.' . $sum, 'import_bad_format'],
        'guillemets' => ['"' . $good . '"', 'import_bad_format'], 'sans checksum' => ['JDM7.' . $pl, 'import_bad_format'], 'payload vide' => ['JDM7..' . $sum, 'import_bad_format'],
        'padding =' => ['JDM7.' . $pl . '=.' . $sum, 'import_bad_format'], 'hors alphabet +' => ['JDM7.' . $pl . '+.' . $sum, 'import_bad_format'],
        'hors alphabet /' => ['JDM7.' . $pl . '/.' . $sum, 'import_bad_format'], 'checksum majuscule' => ['JDM7.' . $pl . '.' . strtoupper($sum), strtoupper($sum) === $sum ? 'import_bad_checksum' : 'import_bad_format'],
        'checksum courte' => ['JDM7.' . $pl . '.' . substr($sum, 1), 'import_bad_format'], 'checksum longue' => ['JDM7.' . $pl . '.' . $sum . '0', 'import_bad_format'],
        'checksum non hex' => ['JDM7.' . $pl . '.zzzzzzzz', 'import_bad_format'], 'deux points en trop' => [$good . '.' . $sum, 'import_bad_format'],
        'checksum faux' => ['JDM7.' . $pl . '.' . ($sum === '00000000' ? '00000001' : '00000000'), 'import_bad_checksum'],
        'tronque' => [substr($good, 0, -30), 'import_bad_format'],
        'payload modifie' => ['JDM7.' . $pl . 'A.' . $sum, 'import_bad_checksum'],
        'octet NUL' => ["JDM7.$pl\0.$sum", 'import_bad_format'], 'UTF-8 invalide' => ["JDM7.$pl\xff.$sum", 'import_bad_format'],
        'XSS' => ['<script>alert(1)</script>', 'import_bad_format'],
    ];
    foreach ($exp as $label => [$code, $err]) { eq($err, dec7($code), $label); }
    // trop grand : testé avant tout (meme avec un format invalide)
    eq('import_too_large', dec7(str_repeat('a', SaveCodec::MAX_LEN + 1)), 'trop grand, format invalide');
    eq('import_too_large', dec7('JDM7.' . str_repeat('A', SaveCodec::MAX_LEN) . '.00000000'), 'trop grand, checksum faux');
    eq('import_bad_format', dec7(str_repeat('a', SaveCodec::MAX_LEN)), 'a la limite : plus trop grand');
    eq('import_too_large', dec7(str_repeat(' ', 100) . str_repeat('a', SaveCodec::MAX_LEN + 1)), 'blancs retires AVANT la mesure, reste trop grand');
    eq('import_bad_format', dec7(str_repeat("\n", 40000) . 'x'), 'blancs seuls ne comptent pas');
    // checksum correct sur payload non base64 : bad_format ; non canonique : bad_format
    $p = 'AAAAA'; eq('import_bad_format', dec7('JDM7.' . $p . '.' . hash('crc32b', $p)), 'base64 de longueur impossible (5)');
    $json = json_encode(base7(), JSON_PRESERVE_ZERO_FRACTION);
    for ($pad = 0; $pad < 4; $pad++) {
        $pl2 = b64u($json . str_repeat(' ', $pad));
        if (strlen($pl2) % 4 === 2 || strlen($pl2) % 4 === 3) { break; }
    }
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
    $last = strpos($alpha, substr($pl2, -1)); $alt = $alpha[$last ^ 1];
    $nc = substr($pl2, 0, -1) . $alt;
    eq('import_bad_format', dec7('JDM7.' . $nc . '.' . hash('crc32b', $nc)), 'base64 non canonique');
    ok(dec7('JDM7.' . $pl2 . '.' . hash('crc32b', $pl2)) instanceof GameState, 'canonique avec espaces JSON ok');
    // JSON
    $bj = ['not json' => 'not json', 'liste' => '[1,2,3]', 'scalaire' => '5', 'chaine' => '"x"', 'null' => 'null', 'vide objet' => '{}', 'tronque' => '{"v":5,', 'true' => 'true', 'utf8 invalide' => "{\"v\":5,\"x\":\"\xff\"}"];
    foreach ($bj as $label => $j) { eq('import_bad_json', dec7(code7($j)), "json $label"); }
    $deep = str_repeat('[', 50) . str_repeat(']', 50);
    eq('import_bad_json', dec7(code7('{"v":5,"x":' . $deep . '}')), 'JSON trop profond');
    eq('import_bad_json', dec7(code7('{"v":5,"a":{"b":{"c":{"d":{"e":{"f":1}}}}}}')), 'profondeur 7 refusee');
    // version
    foreach ([3, 0, -1, 4000000000, PHP_INT_MAX, GameState::VERSION + 1, 99] as $v) { eq('import_unsupported_version', dec7(codeArr(base7(['v' => $v]))), "v=$v"); }
    foreach (['5', 5.0, 4.0, null, true, [5], 'x'] as $v) { eq('import_invalid_state', dec7(codeArr(base7(['v' => $v]))), 'v=' . json_encode($v)); }
    $nov = base7(); unset($nov['v']); eq('import_invalid_state', dec7(codeArr($nov)), 'v absent');
    // ordre : version avant structure ; checksum avant json
    eq('import_unsupported_version', dec7(codeArr(base7(['v' => GameState::VERSION + 1, 'money' => 'x']))), 'version avant structure');
    eq('import_bad_checksum', dec7('JDM7.' . b64u('not json') . '.00000000'), 'checksum avant json');
    // structure
    $struct = [
        'grid_size 0' => ['grid_size' => 0], 'grid_size 9' => ['grid_size' => 9], 'grid_size -3' => ['grid_size' => -3], 'grid_size chaine' => ['grid_size' => '3'], 'grid_size float' => ['grid_size' => 3.0],
        'grid_size null' => ['grid_size' => null], 'grid_size bool' => ['grid_size' => true], 'grid_size enorme' => ['grid_size' => 100000],
        'cells trop court' => ['cells' => [null, null]], 'cells vide' => ['cells' => []], 'cells trop long' => ['cells' => array_fill(0, 10, null)],
        'cells objet' => ['cells' => array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'], null)], 'cells chaine' => ['cells' => 'x'], 'cells null' => ['cells' => null],
        'cells non liste' => ['cells' => [1 => null, 0 => null, 2 => null, 3 => null, 4 => null, 5 => null, 6 => null, 7 => null, 8 => null]],
        'money float' => ['money' => 1.5], 'money 1e30' => ['money' => 1e30], 'money chaine' => ['money' => '5'], 'money null' => ['money' => null], 'money tableau' => ['money' => [1]], 'money bool' => ['money' => true],
        'plants chaine' => ['plants' => 'x'], 'plants null' => ['plants' => null], 'upgrades chaine' => ['upgrades' => 5], 'discovered null' => ['discovered' => null],
        'mut_last chaine' => ['mut_last' => 'x'], 'mut_last null' => ['mut_last' => null], 'mut_last tableau' => ['mut_last' => []],
    ];
    foreach ($struct as $label => $over) { eq('import_invalid_state', dec7(codeArr(base7($over))), $label); }
    foreach (['money', 'grid_size', 'cells', 'mut_last', 'plants', 'upgrades', 'discovered'] as $k) { $m = base7(); unset($m[$k]); eq('import_invalid_state', dec7(codeArr($m)), "cle $k absente"); }
    // grid_size 8 avec 64 cellules : accepte
    ok(dec7(codeArr(base7(['grid_size' => 8, 'cells' => array_fill(0, 64, null)]))) instanceof GameState, 'grille 8 acceptee');
    ok(dec7(codeArr(base7(['grid_size' => 1, 'cells' => [null]]))) instanceof GameState, 'grille 1 acceptee');
    // NaN/INF ne peuvent pas etre produits en JSON : 1e999 est decode en INF
    eq('import_bad_json', dec7(code7(str_replace('"mut_last":' . json_encode(base7()['mut_last']), '"mut_last":1e999', json_encode(base7(), JSON_PRESERVE_ZERO_FRACTION)))), 'mut_last INF (1e999)');
});
test('v7 SaveCodec : clamps et reparations (valeurs hostiles dans une forme valide)', function () use ($real7, $T7) {
    $d = fn(array $over) => dec7(codeArr(base7($over)));
    $s = $d(['money' => 5 * Rules::MAX_MONEY]); ok($s instanceof GameState); eq(Rules::MAX_MONEY, $s->money, 'money > max clampe');
    $s = $d(['money' => PHP_INT_MAX]); eq(Rules::MAX_MONEY, $s->money, 'PHP_INT_MAX clampe');
    $s = $d(['money' => -5]); ok($s instanceof GameState); eq(0, $s->money, 'money negatif => 0');
    $s = $d(['upgrades' => ['clover_speed' => 99, 'lucky_price' => -4, 'inconnu' => 5, 'lucky_seed' => '3']]);
    eq(3, $s->upgrades['clover_speed'], 'niveau > max clampe'); eq(0, $s->upgrades['lucky_price'], 'niveau negatif'); eq(0, $s->upgrades['lucky_seed'], 'niveau chaine'); ok(!isset($s->upgrades['inconnu']), 'amelioration inconnue ignoree');
    $s = $d(['plants' => ['clover' => 10 ** 12, 'lucky_clover' => -1, 'zzz' => 5], 'seeds' => ['lucky_clover' => 10 ** 12, 'clover' => 50, 'zzz' => 1]]);
    eq(Rules::MAX_COUNT, $s->plants['clover']); eq(0, $s->plants['lucky_clover']); ok(!isset($s->plants['zzz']));
    eq(Rules::MAX_COUNT, $s->seeds['lucky_clover']); ok(!isset($s->seeds['clover']), 'graine de plante seed_free ignoree'); ok(!isset($s->seeds['zzz']));
    // niveaux achetes sans prerequis : conserves (maintien VII.3)
    $s = $d(['upgrades' => ['lucky_price' => 3, 'clover_price' => 2]]); eq(3, $s->upgrades['lucky_price']); eq(2, $s->upgrades['clover_price']);
    // reparation : plante non decouverte
    $s = $d(['cells' => [mkc('lucky_clover', $T7 - 100, $T7 - 40, 600), null, null, null, null, null, null, null, null]]);
    ok(isset($s->discovered['lucky_clover']), 'plante en grille => decouverte reparee'); ok(isset($s->discovered['clover']), 'depart conserve');
    $s = $d(['plants' => ['lucky_clover' => 1]]); ok(isset($s->discovered['lucky_clover']), 'plants>0 => decouverte');
    $s = $d(['seeds' => ['lucky_clover' => 1]]); ok(isset($s->discovered['lucky_clover']), 'seeds>0 => decouverte');
    $s = $d(['discovered' => ['lucky_clover' => 'yes', 'zzz' => true]]); ok(!isset($s->discovered['lucky_clover']), 'discovered non booleen ignore'); ok(!isset($s->discovered['zzz']));
    $s = $d(['discovered' => []]); ok(isset($s->discovered['clover']), 'plantes de depart toujours decouvertes');
    // etat repare coherent : StateView sans plante inconnue exposee
    $v = sv($d(['cells' => [mkc('lucky_clover', $T7 - 100, $T7 - 40, 600), null, null, null, null, null, null, null, null]]), $real7, $T7);
    eq('Four-Leaf Clover', $v['plants_catalog']['lucky_clover']['name'], 'nom visible une fois decouverte');
    // cellules hostiles : vidées, jamais d'exception
    $hostile = [['plant' => 'zzz', 'planted_at' => 1, 'ready_at' => 2, 'wilt_at' => 3], 'x', 5, ['plant' => 'clover'], ['plant' => 'clover', 'planted_at' => 'a', 'ready_at' => 1, 'wilt_at' => 2], ['plant' => ['clover'], 'planted_at' => 1, 'ready_at' => 2, 'wilt_at' => 3], ['plant' => 'clover', 'planted_at' => 1, 'ready_at' => 2, 'wilt_at' => 3, 'origin' => ['x']], null, ['plant' => 'clover', 'planted_at' => 'inf', 'ready_at' => 2, 'wilt_at' => 3]];
    $s = $d(['cells' => $hostile]); ok($s instanceof GameState, 'cellules hostiles : pas de rejet'); $n = 0; foreach ($s->gardens[0] as $c) { if ($c !== null) { $n++; } } eq(1, $n, 'seule la cellule exploitable subsiste');
    // timestamps
    $s = $d(['cells' => [['plant' => 'clover', 'planted_at' => $T7 + 1e6, 'ready_at' => $T7 + 1e9, 'wilt_at' => $T7 + 1e10, 'origin' => 'seed'], null, null, null, null, null, null, null, null]]);
    $c = $s->gardens[0][0]; ok($c['planted_at'] <= $T7, 'planted_at futur => <= now'); ok($c['ready_at'] <= $T7 + 60.0, 'ready_at plafonne a now+grow'); ok($c['wilt_at'] <= $c['ready_at'] + 600 && $c['wilt_at'] > $c['ready_at'], 'wilt_at dans sa fenetre');
    $s = $d(['cells' => [['plant' => 'clover', 'planted_at' => -1e300, 'ready_at' => -1e300, 'wilt_at' => -1e300, 'origin' => 'seed'], null, null, null, null, null, null, null, null]]);
    $c = $s->gardens[0][0]; ok($c === null || $c['planted_at'] >= $T7 - 1e9 - 1, 'planted_at tres ancien borne');
    $s = $d(['mut_last' => $T7 + 1e12]); eq($T7, $s->mutLast, 'mut_last futur => now');
    foreach ([-1e300, -PHP_FLOAT_MAX, -1e19, -1e12, -86400.0 * 365] as $ml) {
        $s = $d(['mut_last' => $ml]); ok($s instanceof GameState, 'mut_last ancien accepte');
        $min = $T7 - Rules::maxMutationSteps($real7) * Rules::mutationInterval($real7);
        ok($s->mutLast >= $min - 1e-6 && $s->mutLast <= $T7, "mut_last $ml borne a [now-6h, now] : " . $s->mutLast);
        $t = Engine::tick($s, $real7, $T7, fn($a, $b) => 10000);
        ok($t->mutLast > $T7 - 60 - 1e-6 && $t->mutLast <= $T7, "le tick rattrape et avance mut_last ($ml)");
    }
    // rattrapage plafonne : sauvegarde ancienne avec trefles H/V => au plus 360 pas, nombre d'appels RNG borne
    $cells = array_fill(0, 9, null); $cells[0] = mkc('clover', $T7 - 1e8, $T7 - 1e8 + 60, 10 ** 9); $cells[2] = $cells[0];
    $s = $d(['cells' => $cells, 'mut_last' => $T7 - 1e8]);
    $log = null; $t = Engine::tick($s, $real7, $T7, seqRng([10000], $log));
    ok($log['n'] <= 360 * 9, 'rng borne par le plafond de rattrapage : ' . $log['n']);
});
test('v7 SaveCodec : decode ne modifie rien (tout ou rien) et ne lit aucune globale', function () use ($real7, $T7) {
    $store = new \Http\ArrayStateStore();
    $before = st7(['money' => 777, 'plants' => ['clover' => 3]]);
    $store->save($before);
    $snap = $before->toArray();
    $bad = [codeArr(base7(['v' => GameState::VERSION + 1])), codeArr(base7(['money' => 'x'])), 'garbage', 'JDM7.AAAA.00000000', code7('[]'), str_repeat('z', 40000)];
    foreach ($bad as $i => $code) {
        $r = dec7($code); ok(is_string($r), "rejet #$i");
        eq($snap, $store->load($real7, $T7)->toArray(), "etat inchange apres rejet #$i");
    }
    $c = SaveCodec::encode($before);
    $a = dec7($c, null, $T7); $b = dec7($c, null, $T7);
    eq($a->toArray(), $b->toArray(), 'decode deterministe');
});
test('v7 import v4 / v5 : migration', function () use ($real7, $T7) {
    $v4 = base7(['v' => 4, 'money' => 50, 'cells' => [['plant' => 'clover', 'planted_at' => $T7 - 100, 'ready_at' => $T7 - 40, 'wilt_at' => $T7 + 500], null, null, null, null, null, null, null, null]]);
    $s = dec7(codeArr($v4)); ok($s instanceof GameState, 'v4 accepte'); eq(\Game\GameState::VERSION, $s->toArray()['v'], 'migre en v6'); eq('seed', $s->gardens[0][0]['origin'], 'origine seed'); eq(50, $s->money);
    $v4['cells'][0]['origin'] = 'mutation'; $s = dec7(codeArr($v4)); eq('seed', $s->gardens[0][0]['origin'], 'v4 : origin ignoree');
    $v5 = $v4; $v5['v'] = 5; $s = dec7(codeArr($v5)); eq('mutation', $s->gardens[0][0]['origin'], 'v5 : origin conservee');
    $v5['cells'][0]['origin'] = 'zzz'; eq('seed', dec7(codeArr($v5))->gardens[0][0]['origin'], 'origin hostile => seed');
    unset($v4['seeds']); ok(dec7(codeArr($v4)) instanceof GameState, 'seeds absent tolere');
    foreach (['money' => 5, 'clover_speed' => 1] as $_) { }
    $old = base7(['v' => 5, 'upgrades' => ['clover_speed' => 1]]); unset($old['upgrades']['lucky_seed']);
    $s = dec7(codeArr($old)); eq(0, $s->upgrades['lucky_seed'], 'ameliorations manquantes => 0');
});

// ---------- Engine::reset ----------
test('v7 Engine::reset : etat neuf, sans lire l ancien etat, sans RNG', function () use ($real7, $T7) {
    $r = Engine::reset($real7, $T7 + 5);
    ok($r instanceof \Game\ActionResult && $r->ok && $r->error === null && $r->seedGained === null);
    eq(GameState::new($real7, $T7 + 5)->toArray(), $r->state->toArray(), 'reset == new');
    eq(0, $r->state->money); eq(3, $r->state->gridSize); eq($T7 + 5, $r->state->mutLast);
    foreach ($r->state->upgrades as $l) { eq(0, $l); }
    foreach ($r->state->plants as $q) { eq(0, $q); }
    foreach ($r->state->gardens[0] as $c) { eq(null, $c); }
    eq(['clover' => true], $r->state->discovered, 'seule la plante de depart');
    $v = sv($r->state, $real7, $T7 + 5);
    eq(['clover_speed'], array_keys($v['upgrades']), 'etat public neuf');
    // un gros etat puis reset puis import de l'ancien code : recupere la partie
    $big = st7(['money' => 999, 'upgrades' => ['clover_speed' => 4], 'plants' => ['clover' => 9]]);
    $code = SaveCodec::encode($big);
    $store = new \Http\ArrayStateStore(); $store->save($big);
    $store->save(Engine::reset($real7, $T7)->state); eq(0, $store->load($real7, $T7)->money, 'apres reset');
    $store->save(dec7($code)); eq($big->toArray(), $store->load($real7, $T7)->toArray(), 'import apres reset recupere la partie');
});

// ---------- Source : shell, themes, secu ----------
test('v7 source : shell sans script/style inline, defauts, ressources', function () use ($root) {
    $sh = (string)file_get_contents($root . '/src/View/shell.php');
    ok(str_contains($sh, 'data-theme="meadow"') && str_contains($sh, 'lang="en"'), 'defauts data-theme=meadow, lang=en');
    ok(!preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $sh), 'aucun script inline');
    ok(!preg_match('/\sstyle\s*=|\son[a-z]+\s*=/i', $sh), 'aucun style/handler inline');
    foreach (['boot-prefs.js', 'themes.css', 'options.css', 'tab-options', 'panel-options', 'confirm-dialog'] as $k) { ok(str_contains($sh, $k), "shell contient $k"); }
    $o = (int)strpos($sh, 'function shell'); $bp = strpos($sh, 'boot-prefs.js', $o); $css = strpos($sh, '<link', $o);
    ok($bp !== false && $css !== false && $bp < $css, 'boot-prefs.js avant la premiere feuille de style');
    ok(!preg_match('~<(script|link)[^>]+(src|href)="(https?:)?//~i', $sh), 'aucune ressource externe');
});
test('v7 source : api.php / ApiRequest (actions, CSRF, limites)', function () use ($root) {
    $api = (string)file_get_contents($root . '/public/api.php') . (string)file_get_contents($root . '/src/Http/ApiHandler.php'); $ar = (string)file_get_contents($root . '/src/Http/ApiRequest.php');
    foreach (["'reset'", "'export'", "'import'"] as $a) { ok(str_contains($ar, $a), "ApiRequest $a"); }
    ok(str_contains($api, '40960') && str_contains($api, '2048'), 'limites 40960 / 2048');
    ok(!str_contains($api, '$_GET') && !str_contains($api, '$_REQUEST') && !str_contains($api, '$_POST'), 'api.php : pas de superglobale GET/POST');
    $p = ApiRequestProbe::parse('{"action":"reset","confirm":true}'); eq('reset', $p['action'] ?? null);
    foreach (['{"action":"reset"}', '{"action":"reset","confirm":false}', '{"action":"reset","confirm":1}', '{"action":"reset","confirm":"true"}', '{"action":"reset","confirm":null}', '{"action":"reset","confirm":[true]}',
        '{"action":"reset","confirm":true,"x":1}', '{"action":"export","x":1}', '{"action":"import"}', '{"action":"import","data":5}', '{"action":"import","data":null}', '{"action":"import","data":["a"]}', '{"action":"import","data":"a","x":1}'] as $b) {
        ok(isset(ApiRequestProbe::parse($b)['error']), "rejet : $b");
    }
    eq('export', ApiRequestProbe::parse('{"action":"export"}')['action'] ?? null);
    $i = ApiRequestProbe::parse('{"action":"import","data":"abc"}'); eq('abc', $i['data'] ?? null);
    $big = ApiRequestProbe::parse(json_encode(['action' => 'import', 'data' => str_repeat('a', 40000)]));
    ok(is_array($big) && (isset($big['error']) ? $big['error'] === 'import_too_large' : strlen($big['data']) === 40000), 'import long : ni crash ni confusion');
    $big2 = ApiRequestProbe::parse(json_encode(['action' => 'import', 'data' => str_repeat(' ', 20000) . 'x']));
    ok(is_array($big2) && !isset($big2['error']) || ($big2['error'] ?? '') === 'import_too_large', 'blancs : pas de crash');
});
final class ApiRequestProbe { public static function parse(string $raw): array { return \Http\ApiRequest::parse($raw); } }
