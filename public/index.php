<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Http\Boot;
use Http\Csrf;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
Boot::headers('text/html; charset=utf-8');

if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    echo View\errorPage('Method not allowed', 'This method is not accepted.');
    exit;
}

Boot::session();
$token = Csrf::token($_SESSION);
if ($method === 'HEAD') {
    exit;
}
echo View\shell($token);
