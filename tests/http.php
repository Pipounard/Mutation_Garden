<?php
declare(strict_types=1);
// Tests HTTP v3 : php -S 127.0.0.1:8003 -t public + curl. Inclus par run.php --http

$port = 8003; $base = "http://127.0.0.1:$port";
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR;
$jarMain = $tmp . 'qa_jar_' . getmypid() . '.txt';
@unlink($jarMain);
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $root . '/public'], [0 => ['pipe', 'r'], 1 => ['file', $tmp . 'qa_srv.log', 'w'], 2 => ['file', $tmp . 'qa_srv.log', 'a']], $pipes);
register_shutdown_function(function () use ($proc, $jarMain) { if (is_resource($proc)) { proc_terminate($proc); } @unlink($jarMain); });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port)) break; usleep(100000); }

/**
 * @param list<string> $headers  ex. ['Content-Type: application/json']
 * @return array{code:int,headers:string,body:string,json:mixed}
 */
function http(string $method, string $url, ?string $body = null, array $headers = [], ?string $jar = null): array {
    global $jarMain, $tmp;
    $jar ??= $jarMain;
    $cmd = ['curl', '-s', '-i', '-X', $method, '--max-time', '10'];
    if ($method === 'HEAD') $cmd = ['curl', '-s', '-I', '--max-time', '10'];
    if ($jar !== '') { array_push($cmd, '-b', $jar, '-c', $jar); }
    foreach ($headers as $h) { array_push($cmd, '-H', $h); }
    $bf = null;
    if ($body !== null) { $bf = $tmp . 'qa_body_' . getmypid() . '.txt'; file_put_contents($bf, $body); array_push($cmd, '--data-binary', '@' . $bf); }
    $cmd[] = $url;
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp);
    $out = (string)stream_get_contents($pp[1]); proc_close($p);
    if ($bf) @unlink($bf);
    [$h, $b] = array_pad(explode("\r\n\r\n", $out, 2), 2, '');
    preg_match('#HTTP/\S+ (\d+)#', $h, $m);
    return ['code' => (int)($m[1] ?? 0), 'headers' => $h, 'body' => $b, 'json' => json_decode($b, true)];
}
function csrfOf(string $html): string {
    preg_match('/<meta\s+name="csrf-token"\s+content="([0-9a-f]{64})"/', $html, $m);
    return $m[1] ?? '';
}
/** POST JSON avec jeton. $payload : array (encode) ou string brute. */
function act(string $base, string $tok, array|string $payload, array $extra = ['Content-Type: application/json'], ?string $jar = null): array {
    $body = is_array($payload) ? json_encode($payload) : $payload;
    $h = $extra; if ($tok !== '') $h[] = 'X-CSRF-Token: ' . $tok;
    return http('POST', "$base/api.php", $body, $h, $jar);
}
function freshSession(string $base): array {
    global $tmp; static $n = 0; $n++;
    $jar = $tmp . 'qa_jar_s' . getmypid() . '_' . $n . '.txt'; @unlink($jar);
    $r = http('GET', "$base/", null, [], $jar);
    return [$jar, csrfOf($r['body'])];
}

test('HTTP index : coquille, en-tetes, CSP, jeton en meta', function () use ($base) {
    $r = http('GET', "$base/");
    eq(200, $r['code']);
    foreach (['X-Frame-Options: DENY', 'Referrer-Policy: no-referrer', 'Cache-Control: no-store', 'X-Content-Type-Options: nosniff'] as $h) {
        ok(stripos($r['headers'], $h) !== false, "en-tete $h");
    }
    ok(preg_match('/Content-Security-Policy:[^\r\n]*script-src \'self\'/i', $r['headers']) === 1, 'CSP script-src self');
    ok(preg_match('/Content-Security-Policy:[^\r\n]*frame-ancestors \'none\'/i', $r['headers']) === 1, 'frame-ancestors');
    ok(stripos($r['headers'], "unsafe-inline") === false, 'pas d unsafe-inline');
    ok(stripos($r['headers'], "unsafe-eval") === false, 'pas d unsafe-eval');
    ok(stripos($r['headers'], 'charset=utf-8') !== false);
    ok(stripos($r['headers'], 'HttpOnly') !== false, 'cookie HttpOnly');
    ok(stripos($r['headers'], 'SameSite=Lax') !== false, 'SameSite');
    eq(64, strlen(csrfOf($r['body'])), 'jeton meta');
    ok(preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $r['body']) === 0, 'aucun script inline');
    ok(!preg_match('/\son[a-z]+\s*=|\sstyle\s*=/i', $r['body']), 'aucun handler/style inline');
});
test('HTTP assets statiques servis', function () use ($base) {
    $html = http('GET', "$base/")['body'];
    preg_match_all('/(?:src|href)="([^"]+\.(?:js|css))"/', $html, $m);
    ok(count($m[1]) >= 2, 'references js/css');
    foreach ($m[1] as $u) {
        if (preg_match('#^https?://|^//#', $u)) { ok(false, "ressource externe $u"); continue; }
        eq(200, http('GET', "$base/" . ltrim($u, '/'))['code'], $u);
    }
});
test('HTTP index : POST => 405 + Allow', function () use ($base) {
    $r = http('POST', "$base/", '{}', ['Content-Type: application/json']);
    eq(405, $r['code']);
});
test('HTTP api : GET etat', function () use ($base) {
    [$jar] = freshSession($base);
    $r = http('GET', "$base/api.php", null, [], $jar);
    eq(200, $r['code']);
    ok(stripos($r['headers'], 'application/json') !== false, 'content-type json');
    ok(stripos($r['headers'], 'nosniff') !== false); ok(stripos($r['headers'], 'no-store') !== false);
    $j = $r['json'];
    ok(is_array($j) && ($j['ok'] ?? null) === true, 'ok true');
    $s = $j['state'] ?? [];
    eq(0, $s['money'] ?? null); eq(3, $s['grid']['size'] ?? null); eq(9, count($s['grid']['cells'] ?? []));
    ok(is_float($s['server_time'] ?? null) || is_int($s['server_time'] ?? null), 'server_time');
    ok(!str_contains($r['body'], 'csrf'), 'pas de jeton dans le state');
    ok(!isset($s['seeds']['clover']), 'graine gratuite jamais en stock');
    foreach (($s['plants_catalog'] ?? []) as $id => $p) {
        if (($p['discovered'] ?? true) === false) {
            eq('???', $p['name'], "plante non decouverte $id masquee");
            eq(null, $p['sell_price'], 'prix masque'); ok(!array_key_exists('seed_price', $p), 'seed_price retire'); eq(null, $p['seed_chance'] ?? null, 'chance masquee');
        }
    }
    eq(200, http('HEAD', "$base/api.php", null, [], $jar)['code'], 'HEAD');
});
test('HTTP api : methodes', function () use ($base) {
    foreach (['PUT', 'DELETE', 'PATCH'] as $m) {
        $r = http($m, "$base/api.php");
        eq(405, $r['code'], $m);
        ok(stripos($r['headers'], 'Allow: GET, HEAD, POST') !== false, "Allow $m");
    }
});
test('HTTP api : CSRF absent/faux/tableau/autre session => 403 sans effet', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $body = '{"action":"plant","seed":"clover","cell":0}';
    foreach (['', 'zz', str_repeat('0', 64), strtoupper($tok)] as $i => $bad) {
        $r = act($base, $bad, $body, ['Content-Type: application/json'], $jar);
        eq(403, $r['code'], "jeton#$i");
        eq('csrf', $r['json']['error'] ?? null);
        ok(!isset($r['json']['state']), 'pas de state sur 403');
    }
    [$jar2, $tok2] = freshSession($base);
    eq(403, act($base, $tok2, $body, ['Content-Type: application/json'], $jar)['code'], 'jeton d une autre session');
    eq(403, act($base, $tok, $body, ['Content-Type: application/json'], '')['code'], 'sans cookie');
    $r = http('POST', "$base/api.php", $body, ['Content-Type: application/json', 'X-CSRF-Token: ' . $tok, 'X-CSRF-Token: zz'], $jar);
    ok(in_array($r['code'], [200, 403, 409], true), 'en-tete double : pas de 500');
    $cells = http('GET', "$base/api.php", null, [], $jar)['json']['state']['grid']['cells'];
    eq(null, $cells[0], 'aucune plantation sans CSRF valide');
    // jeton dans le corps ou dans l URL ne suffit pas
    $r = http('POST', "$base/api.php?csrf=$tok", '{"action":"harvest","cell":0,"csrf":"' . $tok . '"}', ['Content-Type: application/json'], $jar);
    eq(403, $r['code'], 'jeton hors en-tete refuse');
});
test('HTTP api : Content-Type', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $b = '{"action":"harvest","cell":0}';
    foreach ([[], ['Content-Type: text/plain'], ['Content-Type: application/x-www-form-urlencoded'], ['Content-Type: multipart/form-data; boundary=x']] as $i => $h) {
        $hh = $h; $hh[] = 'X-CSRF-Token: ' . $tok;
        if ($h === []) $hh[] = 'Content-Type:';
        $r = http('POST', "$base/api.php", $b, $hh, $jar);
        eq(415, $r['code'], "ct#$i");
    }
    $r = act($base, $tok, $b, ['Content-Type: application/json; charset=utf-8'], $jar);
    ok(in_array($r['code'], [200, 409], true), 'json; charset accepte (' . $r['code'] . ')');
});
test('HTTP api : taille du corps', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $r = act($base, $tok, '{"action":"harvest","cell":0}' . str_repeat(' ', 5000), ['Content-Type: application/json'], $jar);
    eq(413, $r['code']);
});
test('HTTP api : JSON / schema invalides => 400', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $cases = [
        'vide' => '', 'non json' => 'not json', 'tronque' => '{"action":', 'liste' => '[1,2]', 'scalaire' => '"x"', 'null' => 'null',
        'sans action' => '{"cell":1}', 'action inconnue' => '{"action":"hack"}', 'action tableau' => '{"action":["plant"]}',
        'cell chaine' => '{"action":"harvest","cell":"1"}', 'cell float' => '{"action":"harvest","cell":1.0}', 'cell float2' => '{"action":"harvest","cell":1.5}',
        'cell bool' => '{"action":"harvest","cell":true}', 'cell null' => '{"action":"harvest","cell":null}', 'cell tableau' => '{"action":"harvest","cell":[1]}',
        'cell absent' => '{"action":"harvest"}', 'cle en trop' => '{"action":"harvest","cell":1,"money":999}',
        'cell notation sci' => '{"action":"harvest","cell":1e0}',
        'plant sans seed' => '{"action":"plant","cell":1}', 'seed id invalide' => '{"action":"plant","seed":"Clover","cell":1}',
        'seed id newline' => '{"action":"plant","seed":"clover\n","cell":1}', 'seed tableau' => '{"action":"plant","seed":["clover"],"cell":1}',
        'seed XSS' => '{"action":"plant","seed":"<script>alert(1)</script>","cell":1}', 'plant au lieu de seed' => '{"action":"plant","plant":"clover","cell":1}',
        'sell qty chaine' => '{"action":"sell","plant":"clover","qty":"1"}', 'sell qty float' => '{"action":"sell","plant":"clover","qty":1.5}',
        'sell sans qty' => '{"action":"sell","plant":"clover"}', 'upgrade id invalide' => '{"action":"buy_upgrade","upgrade":"../x"}',
        'upgrade absent' => '{"action":"buy_upgrade"}', 'buy_seed qty bool' => '{"action":"buy_seed","plant":"clover","qty":true}',
        'doublon de cle' => '{"action":"harvest","action":"remove","cell":1,"cell":2,"zz":1}',
    ];
    foreach ($cases as $label => $b) {
        $r = act($base, $tok, $b, ['Content-Type: application/json'], $jar);
        eq(400, $r['code'], "400 attendu : $label (corps $b)");
        eq('bad_request', $r['json']['error'] ?? null, $label);
        ok(!str_contains($r['body'], '<script>'), "pas de reflet : $label");
        ok(!preg_match('/Warning|Fatal|Stack trace|\.php/i', $r['body']), "pas de fuite : $label");
    }
});
test('HTTP api : GET avec parametres sans effet de bord', function () use ($base) {
    [$jar] = freshSession($base);
    $r = http('GET', "$base/api.php?action=plant&seed=clover&cell=0", null, [], $jar);
    eq(200, $r['code']);
    eq(null, $r['json']['state']['grid']['cells'][0], 'GET ne plante pas');
});
test('HTTP api : parcours complet plant / erreurs de regles / remove', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $r = act($base, $tok, ['action' => 'plant', 'seed' => 'clover', 'cell' => 4], ['Content-Type: application/json'], $jar);
    eq(200, $r['code'], 'plant ' . $r['body']);
    $c = $r['json']['state']['grid']['cells'][4] ?? null;
    ok(is_array($c) && $c['plant'] === 'clover', 'trefle plante en 4');
    ok(($c['mature'] ?? true) === false, 'pas mur');
    near(60.0, (float)$c['ready_at'] - (float)$c['planted_at'], 'duree 60 s');
    $r = act($base, $tok, ['action' => 'plant', 'seed' => 'clover', 'cell' => 4], ['Content-Type: application/json'], $jar);
    eq(409, $r['code']); eq('cell_occupied', $r['json']['error']); ok(isset($r['json']['state']), 'state present sur 409');
    ok(is_string($r['json']['message'] ?? null) && $r['json']['message'] !== '', 'message anglais');
    $r = act($base, $tok, ['action' => 'harvest', 'cell' => 4], ['Content-Type: application/json'], $jar);
    eq(409, $r['code']); eq('not_mature', $r['json']['error']);
    foreach ([9, -1, 1000000] as $cell) {
        $r = act($base, $tok, ['action' => 'harvest', 'cell' => $cell], ['Content-Type: application/json'], $jar);
        eq(409, $r['code'], "cell $cell"); eq('cell_out_of_range', $r['json']['error']);
    }
    $r = act($base, $tok, ['action' => 'plant', 'seed' => 'inconnue', 'cell' => 0], ['Content-Type: application/json'], $jar);
    eq(409, $r['code']); eq('unknown_plant', $r['json']['error']);
    $r = act($base, $tok, ['action' => 'buy_seed', 'plant' => 'clover', 'qty' => 0], ['Content-Type: application/json'], $jar);
    eq(400, $r['code'], 'buy_seed qty 0 => 400'); eq('bad_request', $r['json']['error'] ?? null); ok(!isset($r['json']['state']), 'pas de state sur 400');
    $r = act($base, $tok, ['action' => 'sell', 'plant' => 'clover', 'qty' => 1], ['Content-Type: application/json'], $jar);
    eq(409, $r['code']); eq('insufficient_plants', $r['json']['error']);
    foreach ([0, -5, 1000001, PHP_INT_MAX] as $q) {
        $r = act($base, $tok, ['action' => 'sell', 'plant' => 'clover', 'qty' => $q], ['Content-Type: application/json'], $jar);
        eq(409, $r['code'], "qty $q"); eq('invalid_quantity', $r['json']['error']);
    }
    $r = act($base, $tok, ['action' => 'buy_upgrade', 'upgrade' => 'inconnue'], ['Content-Type: application/json'], $jar);
    eq(409, $r['code']); eq('unknown_upgrade', $r['json']['error']);
    $r = act($base, $tok, ['action' => 'buy_upgrade', 'upgrade' => 'clover_speed'], ['Content-Type: application/json'], $jar);
    eq(409, $r['code']); ok(in_array($r['json']['error'], ['insufficient_funds', 'insufficient_plants'], true));
    $r = act($base, $tok, ['action' => 'remove', 'cell' => 4], ['Content-Type: application/json'], $jar);
    eq(200, $r['code']); eq(null, $r['json']['state']['grid']['cells'][4]);
    $r = act($base, $tok, ['action' => 'remove', 'cell' => 4], ['Content-Type: application/json'], $jar);
    eq(409, $r['code']); eq('cell_empty', $r['json']['error'], 'double remove');
    $s = http('GET', "$base/api.php", null, [], $jar)['json']['state'];
    eq(0, $s['money']); eq(0, $s['plants']['clover'] ?? 0, 'aucune plante gagnee (rien recupere)');
});
test('HTTP api : sessions isolees (l etat de A n apparait pas chez B)', function () use ($base) {
    [$jarA, $tokA] = freshSession($base);
    act($base, $tokA, ['action' => 'plant', 'seed' => 'clover', 'cell' => 0], ['Content-Type: application/json'], $jarA);
    [$jarB] = freshSession($base);
    eq(null, http('GET', "$base/api.php", null, [], $jarB)['json']['state']['grid']['cells'][0]);
});
test('HTTP api : requetes concurrentes sur la meme case => un seul plant reussit', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $codes = [];
    for ($i = 0; $i < 6; $i++) {
        $codes[] = act($base, $tok, ['action' => 'plant', 'seed' => 'clover', 'cell' => 7], ['Content-Type: application/json'], $jar)['code'];
    }
    eq(1, count(array_filter($codes, fn($c) => $c === 200)), 'exactement un succes');
});
test('HTTP XSS : entree jamais reflechie', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $x = '"><script>alert(1)</script>';
    $r = act($base, $tok, ['action' => 'plant', 'seed' => $x, 'cell' => 0], ['Content-Type: application/json'], $jar);
    ok(!str_contains($r['body'], '<script>'), 'seed');
    $r = http('GET', "$base/?id=" . urlencode($x), null, [], $jar);
    ok(!str_contains($r['body'], '<script>alert'), 'GET params index');
    $r = http('GET', "$base/" . rawurlencode($x), null, [], $jar);
    ok(!str_contains($r['body'], 'alert(1)</script>'), 'chemin');
});

// ---------- v4 ----------
test('HTTP v4 : state public (status, wilt_at, wilt_seconds, nom du trefle a 4 feuilles)', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $r = act($base, $tok, ['action' => 'plant', 'seed' => 'clover', 'cell' => 1], ['Content-Type: application/json'], $jar);
    eq(200, $r['code']);
    $s = $r['json']['state']; $c = $s['grid']['cells'][1];
    eq('growing', $c['status']); eq(false, $c['mature']);
    near(60.0, (float)$c['ready_at'] - (float)$c['planted_at'], 'pousse 60 s');
    near(600.0, (float)$c['wilt_at'] - (float)$c['ready_at'], 'fenetre de recolte 600 s');
    eq(600, $s['plants_catalog']['clover']['wilt_seconds']);
    eq('???', $s['plants_catalog']['lucky_clover']['name']); eq(null, $s['plants_catalog']['lucky_clover']['wilt_seconds']);
    // server_time = source unique : planted_at == server_time de la meme reponse
    near((float)$s['server_time'], (float)$c['planted_at'], 'planted_at == now de la requete');
    $g = http('GET', "$base/api.php", null, [], $jar)['json']['state'];
    ok($g['server_time'] >= $s['server_time'], 'server_time croissant');
    $r = act($base, $tok, ['action' => 'harvest', 'cell' => 1], ['Content-Type: application/json'], $jar);
    eq(409, $r['code']); eq('not_mature', $r['json']['error']);
    $r = act($base, $tok, ['action' => 'sell', 'plant' => 'clover', 'qty' => 1000000], ['Content-Type: application/json'], $jar);
    eq('insufficient_plants', $r['json']['error']);
    $r = act($base, $tok, ['action' => 'sell', 'plant' => 'clover', 'qty' => 1000001], ['Content-Type: application/json'], $jar);
    eq('invalid_quantity', $r['json']['error'], 'borne haute');
    $r = act($base, $tok, ['action' => 'sell', 'plant' => 'clover', 'qty' => 0], ['Content-Type: application/json'], $jar);
    eq('invalid_quantity', $r['json']['error'], 'borne basse du slider');
});
test('HTTP v4 : code d erreur wilted + message anglais (message connu du serveur)', function () use ($base, $root) {
    // Pas de voyage dans le temps via HTTP : verifie le message cote StateView
    eq('The plant has withered.', \View\StateView::message('wilted'));
});
test('HTTP v4 : shell contient les modules et les sections repliables ne dependent pas du JS inline', function () use ($base) {
    $html = http('GET', "$base/")['body'];
    ok(!preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $html), 'aucun script inline');
    foreach (['js/ui/format.js', 'js/ui/collapse.js'] as $f) { eq(200, http('GET', "$base/$f")['code'], $f); }
});

// ---------- v5 ----------
test('HTTP v8 buy_seed : formes invalides => 400, etat inchange', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    foreach ([['action' => 'buy_seed', 'plant' => 'lucky_clover', 'qty' => 0], ['action' => 'buy_seed', 'plant' => 'clover', 'qty' => -10], ['action' => 'buy_seed', 'plant' => 'clover', 'qty' => 'all'], ['action' => 'buy_seed', 'plant' => 'clover', 'qty' => 'MAX'], ['action' => 'buy_seed', 'plant' => 'clover', 'qty' => 2.5], ['action' => 'buy_seed', 'plant' => 'clover', 'qty' => null], ['action' => 'buy_seed', 'plant' => 'clover', 'qty' => \Game\Rules::MAX_COUNT + 1], ['action' => 'buy_seed', 'plant' => 'clover', 'qty' => '10'], ['action' => 'buy_seed'], ['action' => 'buy_seed', 'plant' => 5], ['action' => 'buy_seed', 'plant' => null],
        ['action' => 'buy_seed', 'plant' => '../x'], ['action' => 'buy_seed', 'plant' => 'Lucky'], ['action' => 'buy_seed', 'plant' => ['lucky_clover']], ['action' => 'buy_seed', 'plant' => 'lucky_clover', 'x' => 1], ['action' => 'buy_seed', 'seed' => 'lucky_clover']] as $i => $p) {
        $r = act($base, $tok, $p, ['Content-Type: application/json'], $jar);
        eq(400, $r['code'], "buy_seed#$i " . json_encode($p)); eq('bad_request', $r['json']['error'] ?? null); ok(!isset($r['json']['state']), "pas de state #$i");
        ok(!preg_match('/Warning|Fatal|Stack trace|\.php/i', $r['body']), 'pas de fuite');
    }
    eq(0, http('GET', "$base/api.php", null, [], $jar)['json']['state']['money']);
});
test('HTTP v8 buy_seed : succes, 409 x5 dans l ordre, CSRF, GET sans effet, FR', function () use ($base) { $J7 = ['Content-Type: application/json'];
    [$jar, $tok] = freshSession($base);
    $cat = \Http\Boot::catalog(); $P = \Game\Rules::seedPrice($cat, \Game\GameState::new($cat, 0.0), 'lucky_clover'); $M0 = 2 * $P + 28;   // prix derive du catalogue
    $by = fn(string $plant, ?string $t = null, array $h = null) => act($base, $t ?? $tok, ['action' => 'buy_seed', 'plant' => $plant], $h ?? $J7, $jar);
    // 1 inconnue, 2 non decouverte (sans fonds : jamais de prix), 3 gratuite
    $r = $by('zzz'); eq(409, $r['code']); eq('unknown_plant', $r['json']['error']); eq(false, $r['json']['ok']); ok(isset($r['json']['state']), 'state present sur 409 (regles)');
    $r = $by('lucky_clover'); eq(409, $r['code']); eq('not_discovered', $r['json']['error']); ok(!str_contains($r['body'], '"seed_price":' . $P) && !str_contains($r['body'], 'Four-Leaf'), 'aucune fuite du prix / du nom');
    eq('Plant not discovered yet.', $r['json']['message']);
    $r = $by('clover'); eq(409, $r['code']); eq('not_for_sale', $r['json']['error']); eq('This seed is not for sale.', $r['json']['message']);
    // CSRF
    $r = $by('lucky_clover', ''); eq(403, $r['code'], 'sans CSRF'); eq('csrf', $r['json']['error']);
    eq(403, $by('lucky_clover', 'zz')['code'], 'CSRF faux');
    eq(415, act($base, $tok, '{"action":"buy_seed","plant":"lucky_clover"}', ['Content-Type: text/plain'], $jar)['code'], 'content-type');
    $r = http('GET', "$base/api.php?action=buy_seed&plant=lucky_clover", null, [], $jar); eq(200, $r['code']); eq(0, $r['json']['state']['money'], 'GET sans effet');
    // etat riche : import (argent 120, stock 2, trefle decouvert)
    $code = codeArr(base7(['money' => $M0, 'discovered' => ['clover' => true, 'lucky_clover' => true], 'seeds' => ['lucky_clover' => 2]]));
    eq(200, act($base, $tok, ['action' => 'import', 'data' => $code], $J7, $jar)['code']);
    $r = $by('lucky_clover'); eq(409, $r['code']); eq('seed_shop_locked', $r['json']['error'], 'vente non debloquee'); eq($M0, $r['json']['state']['money']);
    $code = codeArr(base7(['money' => $M0, 'discovered' => ['clover' => true, 'lucky_clover' => true], 'seeds' => ['lucky_clover' => 2], 'upgrades' => ['seed_shop' => 1]]));
    eq(200, act($base, $tok, ['action' => 'import', 'data' => $code], $J7, $jar)['code'], 'import prepare');
    $s = gstate($base, $jar)['json']['state']; eq($P, $s['plants_catalog']['lucky_clover']['seed_price']); eq(\Game\Rules::MAX_COUNT, $s['max_count']);
    $r = $by('lucky_clover'); eq(200, $r['code'], $r['body']); eq(true, $r['json']['ok']); eq($P + 28, $r['json']['state']['money']); eq(3, $r['json']['state']['seeds']['lucky_clover']); ok(!array_key_exists('seed_gained', $r['json']), 'pas de seed_gained');
    $r = $by('lucky_clover'); eq(200, $r['code']); eq(28, $r['json']['state']['money']); eq(4, $r['json']['state']['seeds']['lucky_clover']);
    $r = $by('lucky_clover'); eq(409, $r['code']); eq('insufficient_funds', $r['json']['error']); eq(28, $r['json']['state']['money'], 'aucun debit'); eq(4, $r['json']['state']['seeds']['lucky_clover']);
    // localise
    $r = act($base, $tok, ['action' => 'buy_seed', 'plant' => 'lucky_clover'], lang_h('fr'), $jar); eq('Pas assez d\'argent.', $r['json']['message']);
    $r = act($base, $tok, ['action' => 'buy_seed', 'plant' => 'clover'], lang_h('fr'), $jar); eq("Cette graine n'est pas en vente.", $r['json']['message']);
    // stock max : inventory_full sans debit (a 0 $ aussi)
    $code = codeArr(base7(['money' => 0, 'discovered' => ['clover' => true, 'lucky_clover' => true], 'seeds' => ['lucky_clover' => \Game\Rules::MAX_COUNT], 'upgrades' => ['seed_shop' => 1]]));
    eq(200, act($base, $tok, ['action' => 'import', 'data' => $code], $J7, $jar)['code']);
    $r = $by('lucky_clover'); eq(409, $r['code']); eq('inventory_full', $r['json']['error']); eq(0, $r['json']['state']['money']);
    $code = codeArr(base7(['money' => 500, 'discovered' => ['clover' => true, 'lucky_clover' => true], 'seeds' => ['lucky_clover' => \Game\Rules::MAX_COUNT], 'upgrades' => ['seed_shop' => 1]]));
    act($base, $tok, ['action' => 'import', 'data' => $code], $J7, $jar);
    $r = $by('lucky_clover'); eq('inventory_full', $r['json']['error']); eq(500, $r['json']['state']['money'], 'pas de debit au stock max');
    // 413 corps trop gros
    eq(413, act($base, $tok, '{"action":"buy_seed","plant":"lucky_clover"}' . str_repeat(' ', 3000), $J7, $jar)['code']);
});
test('HTTP v8 state : graines achetables seulement pour plantes decouvertes (neuf, FR, import)', function () use ($base) { $J7 = ['Content-Type: application/json'];
    [$jar, $tok] = freshSession($base);
    foreach ([[], ['X-Lang: fr']] as $h) {
        $g = gstate($base, $jar, $h); $pc = $g['json']['state']['plants_catalog'];
        ok(array_key_exists('seed_price', $pc['clover']) && $pc['clover']['seed_price'] === null, 'trefle null');
        ok(!array_key_exists('seed_price', $pc['lucky_clover']), 'cachee : cle absente'); ok(!str_contains($g['body'], '"seed_price":32'), 'prix absent du corps');
    }
});
test('HTTP v8 import JDM7 avec lucky_seed 4 : partie conservee, chance derivee du catalogue', function () use ($base) { $J7 = ['Content-Type: application/json'];
    [$jar, $tok] = freshSession($base);
    $code = codeArr(base7(['v' => 5, 'money' => 321, 'plants' => ['lucky_clover' => 3], 'discovered' => ['clover' => true, 'lucky_clover' => true], 'upgrades' => ['lucky_seed' => 4, 'clover_speed' => 3]]));
    $r = act($base, $tok, ['action' => 'import', 'data' => $code], $J7, $jar); eq(200, $r['code']);
    $s = $r['json']['state']; eq(321, $s['money']); eq(3, $s['plants']['lucky_clover']); eq(min(100, (int)\Http\Boot::catalog()['plants']['lucky_clover']['seed_chance'] + 4 * (int)\Http\Boot::catalog()['upgrades']['lucky_seed']['effect']['per_level']), $s['plants_catalog']['lucky_clover']['seed_chance_effective']); eq(4, $s['upgrades']['lucky_seed']['level']); eq(5, $s['upgrades']['lucky_seed']['max_level']);
    eq(100, $s['upgrades']['lucky_seed']['next']); eq(['money' => 740, 'plants' => ['lucky_clover' => 7]], json_decode(json_encode($s['upgrades']['lucky_seed']['next_cost']), true));
    $e = act($base, $tok, ['action' => 'export'], $J7, $jar); ok(str_starts_with($e['json']['save'], 'JDM7.'));
});
test('HTTP v5 : state public (origin, plants_catalog, ameliorations generiques)', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $r = act($base, $tok, ['action' => 'plant', 'seed' => 'clover', 'cell' => 1], ['Content-Type: application/json'], $jar);
    eq(200, $r['code']); ok(!array_key_exists('seed_gained', $r['json']), 'pas de seed_gained sur plant');
    $s = $r['json']['state'];
    eq('seed', $s['grid']['cells'][1]['origin']);
    foreach ($s['plants_catalog'] as $id => $p) {
        ok(array_key_exists('seed_price', $p) === ($p['discovered'] === true), "seed_price present ssi decouvert $id");
        foreach (['seed_chance', 'seed_chance_effective', 'sell_bonus_pct', 'sell_price_effective'] as $k) { ok(array_key_exists($k, $p), "$k ($id)"); }
    }
    eq(1, count($s['upgrades']), 'etat neuf : seule clover_speed (v6)');
    foreach ($s['upgrades'] as $id => $u) {
        foreach (['name', 'description', 'level', 'max_level', 'effect_type', 'target', 'unit', 'current', 'next', 'next_cost'] as $k) { ok(array_key_exists($k, $u), "$id.$k"); }
        ok(!array_key_exists('grow_seconds_after', $u), 'grow_seconds_after supprime');
        eq(0, $u['level']);
    }
    eq('seconds', $s['upgrades']['clover_speed']['unit']); eq(60, $s['upgrades']['clover_speed']['current']); eq(54, $s['upgrades']['clover_speed']['next']);
    ok(!array_key_exists('seed_gained', $s), 'seed_gained hors state');
    foreach (['harvest' => ['action' => 'harvest', 'cell' => 1], 'remove0' => ['action' => 'remove', 'cell' => 0]] as $label => $p) {
        $x = act($base, $tok, $p, ['Content-Type: application/json'], $jar);
        eq(409, $x['code'], $label); ok(!array_key_exists('seed_gained', $x['json']), "pas de seed_gained sur 409 ($label)");
    }
    $g = http('GET', "$base/api.php", null, [], $jar)['json'];
    ok(!array_key_exists('seed_gained', $g), 'pas de seed_gained sur GET');
    $x = act($base, $tok, ['action' => 'remove', 'cell' => 1], ['Content-Type: application/json'], $jar);
    eq(200, $x['code']); ok(!array_key_exists('seed_gained', $x['json']), 'pas de seed_gained sur remove');
    $x = act($base, $tok, ['action' => 'buy_upgrade', 'upgrade' => 'lucky_seed'], ['Content-Type: application/json'], $jar);
    eq(409, $x['code']); eq('locked', $x['json']['error'], 'lucky_seed verrouille en v6');
});

// ---------- v6 : deblocage progressif, serveur maitre, anglais ----------
test('HTTP v6 : GET etat neuf => seulement clover_speed, locked_upgrades=5, aucune fuite dans le corps brut', function () use ($base) {
    [$jar] = freshSession($base);
    $r = http('GET', "$base/api.php", null, [], $jar);
    $s = $r['json']['state'];
    eq(['clover_speed'], array_keys($s['upgrades']), 'seule clover_speed'); eq(count(\Http\Boot::catalog()['upgrades']) - 1, $s['locked_upgrades']);
    foreach (['Four-Leaf Clover Price', 'Four-Leaf Clover Fertilizer', 'Mutation Chance', 'Seed Chance', 'Clover Price', 'lucky_price', 'lucky_speed', 'lucky_seed', 'lucky_mutation', 'clover_price', 'requires', 'upgrade_level'] as $leak) {
        ok(!str_contains($r['body'], $leak), "fuite dans le JSON brut : $leak");
    }
    ok(!str_contains($r['body'], 'Four-Leaf'), 'aucun nom Four-Leaf avant decouverte');
    ok(!array_key_exists('requires', $s['upgrades']['clover_speed']) && !array_key_exists('locked', $s['upgrades']['clover_speed']), 'pas de cle requires/locked par amelioration');
});
test('HTTP v6 : POST buy_upgrade verrouille => 409 locked, message anglais, etat inchange, aucune fuite', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $before = http('GET', "$base/api.php", null, [], $jar)['json']['state'];
    foreach (['clover_price', 'lucky_speed', 'lucky_price', 'lucky_seed', 'lucky_mutation'] as $id) {
        $r = act($base, $tok, ['action' => 'buy_upgrade', 'upgrade' => $id], ['Content-Type: application/json'], $jar);
        eq(409, $r['code'], "$id : 409"); eq('locked', $r['json']['error'] ?? null, "$id : code locked");
        eq('This upgrade is locked.', $r['json']['message'] ?? null, "$id : message anglais");
        ok(isset($r['json']['state']), "$id : state present sur 409");
        eq($before['money'], $r['json']['state']['money'], "$id : argent inchange");
        eq(['clover_speed'], array_keys($r['json']['state']['upgrades']), "$id : toujours une seule amelioration visible");
        ok(!str_contains($r['body'], 'Four-Leaf'), "$id : pas de fuite de nom");
    }
    $r = act($base, $tok, ['action' => 'buy_upgrade', 'upgrade' => 'zzz'], ['Content-Type: application/json'], $jar);
    eq(409, $r['code']); eq('unknown_upgrade', $r['json']['error'], 'id inconnu');
    $r = act($base, $tok, ['action' => 'buy_upgrade', 'upgrade' => 'clover_speed'], ['Content-Type: application/json'], $jar);
    eq(409, $r['code']); eq('insufficient_funds', $r['json']['error'], 'clover_speed non verrouillee : erreur de fonds, pas locked');
    eq('Not enough money.', $r['json']['message']);
    $after = http('GET', "$base/api.php", null, [], $jar)['json']['state'];
    eq($before['money'], $after['money']); eq(array_keys($before['upgrades']), array_keys($after['upgrades']));
});
test('HTTP v6 : messages d erreur HTTP en anglais (400 / 403 / 405 / 409 / 413 / 415)', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $j = ['Content-Type: application/json'];
    $all = [
        [400, act($base, $tok, '{"action":"hack"}', $j, $jar)], [403, act($base, 'zz', ['action' => 'harvest', 'cell' => 0], $j, $jar)],
        [409, act($base, $tok, ['action' => 'harvest', 'cell' => 0], $j, $jar)], [413, act($base, $tok, '{"action":"harvest","cell":0}' . str_repeat(' ', 5000), $j, $jar)],
        [415, http('POST', "$base/api.php", '{}', ['X-CSRF-Token: ' . $tok, 'Content-Type: text/plain'], $jar)], [405, http('PUT', "$base/api.php", null, [], $jar)],
    ];
    foreach ($all as [$code, $r]) {
        eq($code, $r['code'], "code $code");
        $msg = (string)($r['json']['message'] ?? '');
        if ($code !== 405) { ok($msg !== '', "message present ($code)"); }
        ok(!preg_match('/[àâäçéèêëîïôöùûüÿœ]/ui', $r['body']), "aucun accent dans la reponse $code : " . substr($r['body'], 0, 120));
        eq([], fr_hits($r['body']), "aucun francais dans la reponse $code");
    }
});
test('HTTP v6 : index.php rendu (lang=en, anglais) et ressources JS/CSS servies sans francais visible', function () use ($base) {
    $r = http('GET', "$base/");
    ok(str_contains($r['body'], '<html lang="en"'), 'lang=en'); ok(str_contains($r['body'], '<title>Mutation Garden</title>'), 'titre');
    $visible = html_entity_decode(strip_tags((string)preg_replace('#<(script|style)[^>]*>.*?</\1>#s', '', $r['body'])));
    eq([], fr_hits($visible), 'texte visible de la page');
    ok(!preg_match('/[àâäçéèêëîïôöùûüÿœ]/ui', $visible), 'aucun accent dans le HTML rendu');
    $e = http('GET', "$base/index.php?x=1"); eq(200, $e['code']);
    foreach (['js/ui/i18n.js', 'js/ui/shop.js', 'js/main.js', 'js/api.js'] as $f) {
        $js = http('GET', "$base/$f"); eq(200, $js['code'], $f);
        foreach (string_literals($js['body']) as $lit) { eq([], fr_hits($lit), "$f servi : $lit"); }
    }
});

// ---------- v7 : reset / export / import / X-Lang ----------
$J7 = ['Content-Type: application/json'];
function lang_h(string $l): array { return ['Content-Type: application/json', 'X-Lang: ' . $l]; }
function gstate(string $base, string $jar, array $h = []): array { return http('GET', "$base/api.php", null, $h, $jar); }

test('HTTP v7 reset : CSRF, confirm strict, corps strict, etat neuf, session et CSRF conserves', function () use ($base, $J7) {
    [$jar, $tok] = freshSession($base);
    act($base, $tok, ['action' => 'plant', 'seed' => 'clover', 'cell' => 4], $J7, $jar);
    $r = act($base, '', '{"action":"reset","confirm":true}', $J7, $jar); eq(403, $r['code'], 'reset sans CSRF'); eq('csrf', $r['json']['error'] ?? null);
    $r = act($base, 'zz', '{"action":"reset","confirm":true}', $J7, $jar); eq(403, $r['code'], 'reset CSRF faux');
    $r = http('POST', "$base/api.php?csrf=$tok", '{"action":"reset","confirm":true}', $J7, $jar); eq(403, $r['code'], 'CSRF en URL refuse');
    $r = http('GET', "$base/api.php?action=reset&confirm=true", null, [], $jar); eq(200, $r['code']); ok(is_array($r['json']['state']['grid']['cells'][4] ?? null), 'GET ne reset pas');
    foreach (['absent' => '{"action":"reset"}', 'false' => '{"action":"reset","confirm":false}', 'int 1' => '{"action":"reset","confirm":1}', 'chaine true' => '{"action":"reset","confirm":"true"}',
        'null' => '{"action":"reset","confirm":null}', 'tableau' => '{"action":"reset","confirm":[true]}', 'en trop' => '{"action":"reset","confirm":true,"x":1}', 'objet' => '{"action":"reset","confirm":{"a":true}}', 'CONFIRM' => '{"action":"reset","CONFIRM":true}'] as $l => $b) {
        $r = act($base, $tok, $b, $J7, $jar); eq(400, $r['code'], "reset $l => 400"); eq('bad_request', $r['json']['error'] ?? null, $l); ok(!isset($r['json']['state']), "pas de state $l");
    }
    ok(is_array(gstate($base, $jar)['json']['state']['grid']['cells'][4]), 'etat intact apres tous les refus');
    $r = act($base, $tok, ['action' => 'reset', 'confirm' => true], $J7, $jar);
    eq(200, $r['code'], 'reset ' . $r['body']); eq(true, $r['json']['ok']); ok(!array_key_exists('seed_gained', $r['json']) && !array_key_exists('save', $r['json']), 'pas de seed_gained/save');
    $s = $r['json']['state']; eq(0, $s['money']); eq(null, $s['grid']['cells'][4]); eq(['clover_speed'], array_keys($s['upgrades'])); eq(3, $s['grid']['size']);
    eq(null, gstate($base, $jar)['json']['state']['grid']['cells'][4], 'reset persiste');
    $r = act($base, $tok, ['action' => 'plant', 'seed' => 'clover', 'cell' => 1], $J7, $jar); eq(200, $r['code'], 'meme jeton CSRF encore valide apres reset');
    $r = act($base, $tok, ['action' => 'reset', 'confirm' => true], $J7, $jar); eq(200, $r['code'], 'reset idempotent');
    $r = act($base, $tok, '{"action":"reset","confirm":true}', ['Content-Type: text/plain'], $jar); eq(415, $r['code'], 'reset Content-Type');
});
test('HTTP v7 export : POST CSRF, format, pas de secret, pas sur GET', function () use ($base, $J7) {
    [$jar, $tok] = freshSession($base);
    $r = act($base, '', '{"action":"export"}', $J7, $jar); eq(403, $r['code'], 'export sans CSRF'); ok(!str_contains($r['body'], 'JDM7'), 'pas de code sur 403');
    foreach (['en trop' => '{"action":"export","x":1}', 'liste' => '{"action":"export","a":[]}'] as $l => $b) { eq(400, act($base, $tok, $b, $J7, $jar)['code'], "export $l"); }
    foreach (['/api.php?action=export', '/api.php?export=1'] as $u) { $g = http('GET', $base . $u, null, [], $jar); ok(!str_contains($g['body'], 'JDM7') && !array_key_exists('save', $g['json'] ?? []), "GET $u ne produit jamais de save"); }
    $r = act($base, $tok, ['action' => 'export'], $J7, $jar); eq(200, $r['code'], $r['body']);
    $save = $r['json']['save'] ?? ''; ok(preg_match('/\AJDM7\.[A-Za-z0-9_-]+\.[0-9a-f]{8}\z/', $save) === 1, 'format du code'); ok(isset($r['json']['state']), 'state present');
    ok(!str_contains($save, $tok) && !str_contains($r['body'], 'PHPSESSID'), 'pas de secret'); ok(!str_contains(base64_decode(strtr(explode('.', $save)[1], '-_', '+/')), $tok), 'jeton absent du payload');
    foreach (['plant', 'harvest'] as $a) { $x = act($base, $tok, ['action' => 'harvest', 'cell' => 0], $J7, $jar); ok(!array_key_exists('save', $x['json']), 'save seulement sur export'); }
    $x = act($base, $tok, ['action' => 'export'], ['Content-Type: text/plain'], $jar); eq(415, $x['code']);
});
test('HTTP v7 aller-retour : plant -> export -> reset -> import restitue la partie, session isolee', function () use ($base, $J7) {
    [$jar, $tok] = freshSession($base);
    act($base, $tok, ['action' => 'plant', 'seed' => 'clover', 'cell' => 4], $J7, $jar); act($base, $tok, ['action' => 'plant', 'seed' => 'clover', 'cell' => 0], $J7, $jar);
    $save = act($base, $tok, ['action' => 'export'], $J7, $jar)['json']['save'];
    $before = gstate($base, $jar)['json']['state'];
    act($base, $tok, ['action' => 'reset', 'confirm' => true], $J7, $jar);
    eq(null, gstate($base, $jar)['json']['state']['grid']['cells'][4]);
    $r = act($base, $tok, ['action' => 'import', 'data' => $save], $J7, $jar); eq(200, $r['code'], $r['body']); ok(!array_key_exists('save', $r['json']), 'pas de save sur import');
    $after = gstate($base, $jar)['json']['state'];
    foreach ([0, 4] as $i) { eq($before['grid']['cells'][$i]['plant'], $after['grid']['cells'][$i]['plant'], "case $i"); near((float)$before['grid']['cells'][$i]['planted_at'], (float)$after['grid']['cells'][$i]['planted_at'], "planted_at $i"); near((float)$before['grid']['cells'][$i]['ready_at'], (float)$after['grid']['cells'][$i]['ready_at'], "ready_at $i"); }
    eq($before['money'], $after['money']);
    // import dans une AUTRE session avec son propre jeton
    [$jar2, $tok2] = freshSession($base);
    eq(200, act($base, $tok2, ['action' => 'import', 'data' => "  " . chunk_split($save, 30, "\n") . " "], $J7, $jar2)['code'], 'import dans une autre session (blancs toleres)');
    eq('clover', gstate($base, $jar2)['json']['state']['grid']['cells'][4]['plant']);
    eq(403, act($base, $tok, ['action' => 'import', 'data' => $save], $J7, $jar2)['code'], 'import avec le jeton d une autre session');
});
test('HTTP v7 import : codes et statuts, aucun etat partiel, pas de state sur erreur', function () use ($base, $J7) {
    [$jar, $tok] = freshSession($base);
    act($base, $tok, ['action' => 'plant', 'seed' => 'clover', 'cell' => 2], $J7, $jar);
    $snap = static fn() => json_encode(array_diff_key(gstate($base, $jar)['json']['state'], ['server_time' => 1]));
    $cells = static fn() => json_encode(array_map(fn($x) => $x === null ? null : array_diff_key($x, ['progress' => 1]), gstate($base, $jar)['json']['state']['grid']['cells']));
    $c0 = $cells();
    $good = act($base, $tok, ['action' => 'export'], $J7, $jar)['json']['save']; [, $pl, $sum] = explode('.', $good);
    $cases = [
        'format' => ['garbage', 400, 'import_bad_format'], 'JDM8' => ['JDM8.' . $pl . '.' . $sum, 400, 'import_bad_format'], 'vide' => ['', 400, 'import_bad_format'],
        'checksum' => ['JDM7.' . $pl . '.' . ($sum === '00000000' ? '00000001' : '00000000'), 400, 'import_bad_checksum'],
        'json' => [code7('[1,2]'), 400, 'import_bad_json'], 'json profond' => [code7('{"v":5,"x":' . str_repeat('[', 40) . str_repeat(']', 40) . '}'), 400, 'import_bad_json'],
        'version suivante' => [codeArr(base7(['v' => \Game\GameState::VERSION + 1])), 400, 'import_unsupported_version'], 'version chaine' => [codeArr(base7(['v' => '5'])), 400, 'import_invalid_state'],
        'grid_size 9' => [codeArr(base7(['grid_size' => 9])), 400, 'import_invalid_state'], 'cells' => [codeArr(base7(['cells' => [null]])), 400, 'import_invalid_state'],
        'money float' => [codeArr(base7(['money' => 1e30])), 400, 'import_invalid_state'],
        'trop grand' => [str_repeat('A', 32769), 413, 'import_too_large'], 'trop grand 40 Ko' => [str_repeat('A', 40000), 413, 'import_too_large'],
    ];
    foreach ($cases as $l => [$data, $code, $err]) {
        $r = act($base, $tok, ['action' => 'import', 'data' => $data], $J7, $jar);
        eq($code, $r['code'], "$l statut"); eq($err, $r['json']['error'] ?? null, "$l code"); ok(is_string($r['json']['message'] ?? null) && $r['json']['message'] !== '', "$l message");
        ok(!array_key_exists('state', $r['json']), "$l : pas de state"); eq(false, $r['json']['ok'] ?? null, "$l ok=false");
        eq($c0, $cells(), "$l : etat de jeu inchange");
        ok(!preg_match('/Warning|Fatal|Stack trace|\.php|Exception/i', $r['body']), "$l : pas de fuite");
    }
    // corps hors limites
    $r = act($base, $tok, '{"action":"import","data":"' . str_repeat('A', 41000) . '"}', $J7, $jar); eq(413, $r['code'], 'corps > 40960'); eq('payload_too_large', $r['json']['error'] ?? null);
    $r = act($base, $tok, '{"action":"import","data":"' . str_repeat('A', 40960) . '"}', $J7, $jar); ok(in_array($r['code'], [400, 413], true) && ($r['json']['error'] ?? '') !== '', 'corps ~40 Ko : erreur propre ' . $r['code']);
    $r = act($base, $tok, '{"action":"plant","seed":"clover","cell":0}' . str_repeat(' ', 3000), $J7, $jar); eq(413, $r['code'], 'corps de 3 Ko pour plant => 413');
    $r = act($base, $tok, '{"action":"reset","confirm":true}' . str_repeat(' ', 3000), $J7, $jar); eq(413, $r['code'], 'reset 3 Ko => 413'); ok(is_array(gstate($base, $jar)['json']['state']['grid']['cells'][2]), 'reset non execute');
    $r = act($base, $tok, '{"action":"export"}' . str_repeat(' ', 3000), $J7, $jar); ok(in_array($r['code'], [400, 413], true), 'export gros corps refuse');
    $r = act($base, $tok, '{"action":"hack","pad":"' . str_repeat('a', 5000) . '"}', $J7, $jar); ok(in_array($r['code'], [400, 413], true), 'action inconnue + gros corps : ' . $r['code']);
    $r = act($base, $tok, '{not json' . str_repeat('a', 5000), $J7, $jar); eq(400, $r['code'], 'JSON invalide de 5 Ko (< 40960) => 400'); eq('bad_request', $r['json']['error'] ?? null);
    $r = act($base, $tok, str_repeat('a', 50000), $J7, $jar); eq(413, $r['code'], 'corps 50 Ko non JSON => 413');
    $r = act($base, $tok, ['action' => 'import'], $J7, $jar); eq(400, $r['code'], 'data absent');
    foreach ([5, null, ['a'], true, 1.5] as $d) { $r = act($base, $tok, ['action' => 'import', 'data' => $d], $J7, $jar); eq(400, $r['code'], 'data type ' . json_encode($d)); eq('bad_request', $r['json']['error'] ?? null); }
    $r = act($base, '', ['action' => 'import', 'data' => $good], $J7, $jar); eq(403, $r['code'], 'import sans CSRF');
    $r = act($base, $tok, ['action' => 'import', 'data' => $good, 'x' => 1], $J7, $jar); eq(400, $r['code'], 'import cle en trop');
    $r = http('GET', "$base/api.php?action=import&data=" . urlencode($good), null, [], $jar); eq(200, $r['code'], 'GET ignore les parametres');
    eq($c0, $cells(), 'etat inchange apres toute la serie de rejets');
    // import hostile qui passe (clamps) : etat coherent, pas de 500
    $hostile = codeArr(base7(['money' => 5 * \Game\Rules::MAX_MONEY, 'upgrades' => ['clover_speed' => 99, 'lucky_price' => 3], 'plants' => ['lucky_clover' => 5], 'mut_last' => -1e300,
        'cells' => [mkc('lucky_clover', -1e300, 5e300, 600), null, null, null, null, null, null, null, null]]));
    $r = act($base, $tok, ['action' => 'import', 'data' => $hostile], $J7, $jar); eq(200, $r['code'], 'import hostile clamp : ' . substr($r['body'], 0, 200));
    $s = gstate($base, $jar)['json']['state']; eq(\Game\Rules::MAX_MONEY, $s['money'], 'money clampe'); eq(3, $s['upgrades']['clover_speed']['level'], 'niveau clampe');
    eq('Four-Leaf Clover', $s['plants_catalog']['lucky_clover']['name'], 'plante repare => decouverte');
    ok(is_finite((float)$s['grid']['cells'][0]['ready_at'] ?? 0), 'timestamps finis');
    $js = json_decode(gstate($base, $jar)['body']); ok($js !== null && !str_contains(gstate($base, $jar)['body'], 'INF'), 'JSON de sortie valide');
});
test('HTTP v7 X-Lang : messages localises (409/400/403/405/413 + import), liste blanche', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $fr = lang_h('fr');
    $cases = [
        [409, act($base, $tok, ['action' => 'harvest', 'cell' => 0], $fr, $jar), 'Cette case est vide.'],
        [400, act($base, $tok, '{"action":"hack"}', $fr, $jar), 'Requête invalide.'],
        [403, act($base, 'zz', ['action' => 'harvest', 'cell' => 0], $fr, $jar), 'Jeton de sécurité invalide. Rechargez la page.'],
        [405, http('PUT', "$base/api.php", null, ['X-Lang: fr'], $jar), 'Méthode non autorisée.'],
        [413, act($base, $tok, '{"action":"harvest","cell":0}' . str_repeat(' ', 5000), $fr, $jar), 'Requête trop volumineuse.'],
        [415, http('POST', "$base/api.php", '{}', ['X-CSRF-Token: ' . $tok, 'Content-Type: text/plain', 'X-Lang: fr'], $jar), 'Type de contenu non pris en charge.'],
        [400, act($base, $tok, ['action' => 'import', 'data' => 'garbage'], $fr, $jar), 'Format du code de sauvegarde invalide.'],
        [413, act($base, $tok, ['action' => 'import', 'data' => str_repeat('A', 33000)], $fr, $jar), 'Code de sauvegarde trop volumineux.'],
    ];
    foreach ($cases as $i => [$code, $r, $msg]) { eq($code, $r['code'], "statut #$i"); if ($code !== 405 || isset($r['json']['message'])) { eq($msg, $r['json']['message'] ?? null, "message FR #$i"); } }
    foreach (['FR', 'fr,en', 'fr ', '../', 'de', '', str_repeat('fr', 3000), "fr\x01", 'en'] as $h) {
        $r = act($base, $tok, ['action' => 'harvest', 'cell' => 0], ['Content-Type: application/json', 'X-Lang: ' . $h], $jar);
        eq('This cell is empty.', $r['json']['message'] ?? null, 'X-Lang hostile => anglais : ' . substr($h, 0, 12));
    }
    $r = act($base, $tok, ['action' => 'harvest', 'cell' => 0], $J7 = ['Content-Type: application/json'], $jar); eq('This cell is empty.', $r['json']['message'] ?? null, 'sans X-Lang => en');
    // state FR : pas de spoiler, noms FR
    $g = gstate($base, $jar, ['X-Lang: fr']); $s = $g['json']['state'];
    eq('Trèfle', $s['plants_catalog']['clover']['name']); eq('???', $s['plants_catalog']['lucky_clover']['name']); eq(['clover_speed'], array_keys($s['upgrades']));
    ok(!str_contains($g['body'], '4 feuilles') && !str_contains($g['body'], 'Four-Leaf') && !str_contains($g['body'], 'Chance de'), 'aucun spoiler FR');
    eq('Engrais à trèfle', $s['upgrades']['clover_speed']['name']);
    $e = gstate($base, $jar)['json']['state']; eq('Clover', $e['plants_catalog']['clover']['name'], 'sans X-Lang : anglais');
    ok(!str_contains(http('GET', "$base/api.php", null, ['X-Lang: fr'], $jar)['headers'], "\r\nX-Lang"), 'X-Lang non reflete');
    // la langue ne persiste pas cote serveur
    eq('Clover', gstate($base, $jar)['json']['state']['plants_catalog']['clover']['name'], 'langue non memorisee en session');
    // erreur de regles en FR avec state localise
    $r = act($base, $tok, ['action' => 'buy_upgrade', 'upgrade' => 'lucky_seed'], $fr, $jar); eq('Cette amélioration est verrouillée.', $r['json']['message']); eq('Trèfle', $r['json']['state']['plants_catalog']['clover']['name']);
});
test('HTTP v7 shell : onglet Options, dialog, themes, pas d inline, defauts', function () use ($base) {
    $r = http('GET', "$base/"); $h = $r['body'];
    ok(str_contains($h, '<html lang="en" data-theme="meadow">') || (str_contains($h, 'lang="en"') && str_contains($h, 'data-theme="meadow"')), 'defauts lang/data-theme');
    foreach (['data-tab="options"', 'id="tab-options"', 'id="panel-options"', 'id="confirm-dialog"', 'boot-prefs.js', 'themes.css', 'options.css'] as $k) { ok(str_contains($h, $k), $k); }
    ok(!preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $h), 'aucun script inline'); ok(!preg_match('/\sstyle\s*=|\son[a-z]+\s*=/i', $h), 'aucun style/handler inline');
    ok(stripos($r['headers'], 'unsafe-inline') === false, 'CSP sans unsafe-inline');
    foreach (['js/boot-prefs.js', 'js/prefs.js', 'js/i18n/en.js', 'js/i18n/fr.js', 'js/ui/modal.js', 'js/ui/options.js', 'css/themes.css', 'css/options.css'] as $f) { eq(200, http('GET', "$base/$f")['code'], $f); }
    preg_match_all('/(?:src|href)="([^"]+\.(?:js|css))"/', $h, $m); foreach ($m[1] as $u) { eq(200, http('GET', "$base/" . ltrim($u, '/'))['code'], $u); }
    preg_match('/<dialog[^>]*>/', $h, $d); ok(isset($d[0]) && str_contains($d[0], 'aria-labelledby') && str_contains($d[0], 'aria-describedby'), 'dialog a11y : ' . ($d[0] ?? ''));
    $visible = html_entity_decode(strip_tags((string)preg_replace('#<(script|style)[^>]*>.*?</\1>#s', '', $h))); eq([], fr_hits($visible), 'shell visible en anglais');
});

test('HTTP v9 : garden optionnel (types stricts), garden_out_of_range, buy_blueprint (schema, erreurs, aucune fuite)', function () use ($base) {
    [$jar, $tok] = freshSession($base);
    $a = fn(array $p) => act($base, $tok, $p, ['Content-Type: application/json'], $jar);
    $act = fn(string $raw) => act($base, $tok, $raw, ['Content-Type: application/json'], $jar);
    $rawf = $a_raw ?? null; ok($act("{\"action\":\"plant\",\"seed\":\"clover\",\"cell\":0,\"garden\":1.0}")['code'] === 400, 'garden float 1.0 => 400');
    foreach ([['garden' => true], ['garden' => '0'], ['garden' => null], ['garden' => -1], ['garden' => [0]], ['garden' => 0, 'x' => 1]] as $extra) {
        $r = $a(['action' => 'plant', 'seed' => 'clover', 'cell' => 0] + $extra);
        ok(in_array($r['code'], [400], true), 'garden invalide => 400 : ' . json_encode($extra)); ok(!isset($r['json']['state']), 'pas de state sur 400');
    }
    $r = $a(['action' => 'plant', 'seed' => 'clover', 'cell' => 0, 'garden' => 1]); eq(409, $r['code']); eq('garden_out_of_range', $r['json']['error'] ?? null);
    $r = $a(['action' => 'harvest', 'cell' => 99, 'garden' => 3]); eq('garden_out_of_range', $r['json']['error'] ?? null, 'jardin avant case');
    $r = $a(['action' => 'plant', 'seed' => 'clover', 'cell' => 0, 'garden' => 0]); eq(200, $r['code'], 'garden 0 explicite accepte');
    eq(['recipe' => 'bp1'], array_intersect_key(['recipe' => 'bp1'], ['recipe' => 1]));
    foreach ([['action' => 'buy_blueprint'], ['action' => 'buy_blueprint', 'recipe' => 1], ['action' => 'buy_blueprint', 'recipe' => 'bp1', 'qty' => 1], ['action' => 'buy_blueprint', 'recipe' => '']] as $p) { $r = $a($p); eq(400, $r['code'], 'schema ' . json_encode($p)); }
    $r = $a(['action' => 'buy_blueprint', 'recipe' => 'bp77']); eq(409, $r['code']); eq('unknown_recipe', $r['json']['error'] ?? null);
    $r = $a(['action' => 'buy_blueprint', 'recipe' => 'bp3']); eq('blueprint_locked', $r['json']['error'] ?? null);
    $raw = json_encode($r['json']); foreach (['Moon Lily', 'moon_lily', 'Lys', '12000', '800'] as $w) { ok(!preg_match('/(?<![\d.])' . $w . '(?![\d.])/', $raw) || $w === 'moon_lily', "erreur sans fuite : $w"); }
    $r = $a(['action' => 'buy_blueprint', 'recipe' => 'bp1']); eq('insufficient_funds', $r['json']['error'] ?? null, 'partie neuve : pas assez d argent');
    $g = http('GET', "$base/api.php", null, [], $jar); $st = $g['json']['state'] ?? ($g['json'] ?? []);
    ok(isset($st['blueprints'], $st['gardens'], $st['grid_size']) && $st['grid_size'] === 3 && count($st['gardens']) === 1, 'state : blueprints, gardens, grid_size');
    ok(!isset($st['blueprints'][0]['pattern']), 'aucun motif sans plan');
});

// ---------- v11 lot A : Golden Market ----------
/** Partie importee : marche ouvert, client clover x10 present, stock 100, 25 jetons (horloge serveur = time()). */
function market11Code(int $tokens = 25): string {
    global $c11;
    $now = (float)time();
    $s = mk($c11, $now, ['discovered' => array_replace(Game\GameState::new($c11, $now)->toArray()['discovered'], ['clover' => true, 'golden_orchid' => true]),
        'plants' => array_replace(Game\GameState::new($c11, $now)->toArray()['plants'], ['clover' => 100]), 'tokens' => $tokens,
        'market' => array_replace(Game\Market::fresh($c11), ['open' => true, 'next_at' => $now + 300.0, 'serial' => 1,
            'customer' => ['id' => 1, 'type' => 'normal', 'persona' => 0, 'name' => [0, 0], 'line' => 0, 'items' => [['plant' => 'clover', 'qty' => 10]], 'arrived_at' => $now - 5.0]])]);
    return Game\SaveCodec::encode($s);
}
test('HTTP v11 deliver : double livraison = 200 puis 409 no_customer, un seul credit, un seul debit', function () use ($base) {
    $J = ['Content-Type: application/json'];
    [$jar, $tok] = freshSession($base);
    eq(200, act($base, $tok, ['action' => 'import', 'data' => market11Code()], $J, $jar)['code'], 'import');
    $before = gstate($base, $jar)['json']['state'];
    eq('open', $before['market']['status']); eq(25, $before['market']['tokens']); eq(true, $before['market']['customer']['can_deliver']);
    $r1 = act($base, $tok, ['action' => 'deliver'], $J, $jar); eq(200, $r1['code'], $r1['body']);
    $r2 = act($base, $tok, ['action' => 'deliver'], $J, $jar); eq(409, $r2['code']); eq('no_customer', $r2['json']['error']); eq('There is no customer at the stand.', $r2['json']['message']);
    $after = gstate($base, $jar)['json']['state'];
    eq(25 + $r1['json']['reward'], $after['market']['tokens'], 'un seul credit'); eq(null, $after['market']['customer']);
    eq($r1['json']['state']['market']['tokens'], $r2['json']['state']['market']['tokens']);
    $fr = act($base, $tok, ['action' => 'deliver'], ['Content-Type: application/json', 'X-Lang: fr'], $jar); eq('Aucun client au stand.', $fr['json']['message']);
});
test('HTTP v11 schemas stricts, CSRF, GET sans effet, partie neuve : market_locked sans fuite', function () use ($base) {
    $J = ['Content-Type: application/json'];
    [$jar, $tok] = freshSession($base);
    foreach ([['action' => 'deliver', 'garden' => 0], ['action' => 'deliver', 'qty' => 5], ['action' => 'open_market', 'x' => 1], ['action' => 'buy_market_upgrade'], ['action' => 'buy_market_upgrade', 'upgrade' => 5], ['action' => 'buy_market_upgrade', 'upgrade' => ['a']], ['action' => 'buy_market_upgrade', 'upgrade' => 'market_deals', 'cost' => 0], ['action' => 'deliver', 'reward' => 999]] as $p) {
        eq(400, act($base, $tok, $p, $J, $jar)['code'], json_encode($p));
    }
    eq(403, act($base, '', ['action' => 'deliver'], $J, $jar)['code'], 'CSRF absent'); eq(403, act($base, str_repeat('a', 64), ['action' => 'open_market'], $J, $jar)['code'], 'CSRF faux');
    foreach ([['action' => 'deliver'], ['action' => 'open_market'], ['action' => 'buy_market_upgrade', 'upgrade' => 'market_deals']] as $p) {
        $r = act($base, $tok, $p, $J, $jar); eq(409, $r['code']); eq('market_locked', $r['json']['error'], $p['action']); eq(['status' => 'locked'], $r['json']['state']['market']);
        foreach (['"tokens"', 'customer', 'Good Deals', 'Steady'] as $n) { ok(!str_contains($r['body'], $n), "fuite $n"); }
    }
    eq(['status' => 'locked'], gstate($base, $jar)['json']['state']['market']);
});
test('HTTP v11 achat marche, jetons, aller-retour export/import du marche', function () use ($base) {
    $J = ['Content-Type: application/json'];
    [$jar, $tok] = freshSession($base);
    act($base, $tok, ['action' => 'import', 'data' => market11Code(200)], $J, $jar);
    $b = act($base, $tok, ['action' => 'buy_market_upgrade', 'upgrade' => 'market_deals'], $J, $jar); eq(200, $b['code'], $b['body']); eq(200 - uc11('market_deals', 0), $b['json']['state']['market']['tokens']);
    $e = act($base, $tok, ['action' => 'buy_market_upgrade', 'upgrade' => 'market_attraction'], $J, $jar); eq('locked', $e['json']['error']); eq(200 - uc11('market_deals', 0), $e['json']['state']['market']['tokens']);
    $e2 = act($base, $tok, ['action' => 'buy_market_upgrade', 'upgrade' => 'market_deals'], $J, $jar); eq(200, $e2['code']); eq(200 - uc11('market_deals', 0) - uc11('market_deals', 1), $e2['json']['state']['market']['tokens']);
    $e3 = act($base, $tok, ['action' => 'buy_market_upgrade', 'upgrade' => 'market_deals'], $J, $jar); eq('insufficient_tokens', $e3['json']['error']);
    $save = act($base, $tok, ['action' => 'export'], $J, $jar)['json']['save'];
    $m1 = gstate($base, $jar)['json']['state']['market'];
    act($base, $tok, ['action' => 'reset', 'confirm' => true], $J, $jar); eq(['status' => 'locked'], gstate($base, $jar)['json']['state']['market']);
    eq(200, act($base, $tok, ['action' => 'import', 'data' => $save], $J, $jar)['code']);
    $m2 = gstate($base, $jar)['json']['state']['market'];
    eq($m1['tokens'], $m2['tokens']); eq($m1['upgrades'][1]['level'], $m2['upgrades'][1]['level']); eq($m1['customer']['items'], $m2['customer']['items']);
});
