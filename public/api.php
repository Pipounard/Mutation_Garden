<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Game\Locale;
use Http\ApiHandler;
use Http\Boot;
use Http\Csrf;
use Http\SessionStateStore;
use View\StateView;

// Routage des actions et limites de taille : voir Http\ApiHandler.
const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

function out(int $code, array $data): never
{
    http_response_code($code);
    echo json_encode($data, JSON_FLAGS);
    exit;
}

function proto_error(int $code, string $err): never
{
    global $lang;
    out($code, ['ok' => false, 'error' => $err, 'message' => StateView::message($err, $lang ?? 'en')]);
}

Boot::headers('application/json; charset=utf-8');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$hl = $_SERVER['HTTP_X_LANG'] ?? null;
$lang = Locale::pick(is_string($hl) ? $hl : null);

try {
    if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
        header('Allow: GET, HEAD, POST');
        proto_error(405, 'method_not_allowed');
    }

    $cat = Boot::catalog();
    Boot::session();
    $now = microtime(true);
    $store = new SessionStateStore($_SESSION);

    if ($method === 'HEAD') {
        exit;
    }

    $raw = '';
    if ($method === 'POST') {
        // CSRF -> (415 -> 413 -> 400 dans ApiHandler)
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!Csrf::verify($_SESSION, $token)) {
            proto_error(403, 'csrf');
        }
        $len = $_SERVER['CONTENT_LENGTH'] ?? null;
        $ctype = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        if ($ctype === 'application/json' && !(is_string($len) && ctype_digit($len) && (int)$len > ApiHandler::BODY_MAX)) {
            $raw = file_get_contents('php://input', false, null, 0, ApiHandler::BODY_MAX + 1);
            if ($raw === false) {
                $raw = '';
            }
        }
    }
    $r = ApiHandler::handle($method, $lang, $cat, $_SERVER['CONTENT_TYPE'] ?? null, $_SERVER['CONTENT_LENGTH'] ?? null, $raw, $store, $now);
    out($r['status'], $r['body']);
} catch (Throwable $t) {
    error_log('api.php: ' . $t::class . ': ' . $t->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo json_encode(['ok' => false, 'error' => 'server_error', 'message' => StateView::message('server_error', $lang ?? 'en')], JSON_FLAGS);
}
