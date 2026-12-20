<?php
declare(strict_types=1);

// Point d'entrée du build statique (php-wasm) et du test CLI équivalent.
// Entrée : enveloppe JSON {method, lang, ctype, body, now, game}
//   - lue dans le fichier indiqué par la variable d'environnement MG_IN, sinon stdin.
//   - game = code de sauvegarde (SaveCodec) précédent, ou null.
// Sortie : une ligne JSON {status, body, game}. Pas de session, pas de CSRF
// (un seul utilisateur, aucun serveur), pas de microtime : `now` est injecté.

require __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/SaveStringStore.php';

use Game\Locale;
use Game\SaveException;
use Http\ApiHandler;
use Http\Boot;
use StaticBuild\SaveStringStore;
use View\StateView;

const MG_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

function mg_emit(int $status, array $body, ?string $game): never
{
    $j = json_encode(['status' => $status, 'body' => $body, 'game' => $game], MG_FLAGS);
    if ($j === false) {
        $j = '{"status":500,"body":{"ok":false,"error":"server_error"},"game":null}';
    }
    echo $j, "\n";
    exit;
}

$lang = 'en';
$game = null;
try {
    $in = getenv('MG_IN');
    $json = is_string($in) && $in !== '' ? file_get_contents($in) : stream_get_contents(STDIN);
    $env = is_string($json) ? json_decode($json, true, 8) : null;
    if (!is_array($env)) {
        throw new RuntimeException('bad envelope');
    }
    $method = is_string($env['method'] ?? null) ? strtoupper($env['method']) : 'GET';
    $lang = Locale::pick(is_string($env['lang'] ?? null) ? $env['lang'] : null);
    $game = is_string($env['game'] ?? null) ? $env['game'] : null;
    $now = is_int($env['now'] ?? null) || is_float($env['now'] ?? null) ? (float)$env['now'] : 0.0;
    $raw = is_string($env['body'] ?? null) ? $env['body'] : '';
    $ctype = is_string($env['ctype'] ?? null) ? $env['ctype'] : null;

    if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
        $r = ApiHandler::err(405, 'method_not_allowed', $lang);
        mg_emit($r['status'], $r['body'], $game);
    }
    if ($method === 'HEAD') {
        mg_emit(200, [], $game);
    }
    $cat = Boot::catalog();
    $store = new SaveStringStore($game);
    try {
        $r = ApiHandler::handle($method, $lang, $cat, $ctype, (string)strlen($raw), $raw, $store, $now);
    } catch (SaveException) {
        // la partie vient d'une version plus récente : on la rend intacte, la page doit être rechargée
        mg_emit(409, ['ok' => false, 'error' => 'outdated', 'message' => StateView::message('outdated', $lang)], $game);
    }
    mg_emit($r['status'], $r['body'], $store->code());
} catch (Throwable $t) {
    error_log('entry.php: ' . $t::class . ': ' . $t->getMessage());
    mg_emit(500, ['ok' => false, 'error' => 'server_error', 'message' => StateView::message('server_error', $lang)], $game);
}
