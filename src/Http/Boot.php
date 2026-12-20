<?php
declare(strict_types=1);

namespace Http;

final class Boot
{
    public static function session(): void
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $https,
            'path' => '/',
        ]);
        session_cache_limiter('');
        session_start();
    }

    public static function headers(string $contentType): void
    {
        header('Content-Type: ' . $contentType);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');
        if (str_starts_with($contentType, 'application/json')) {
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        } else {
            header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'");
        }
    }

    public static function catalog(): array
    {
        $dir = __DIR__ . '/../config';
        $cat = [
            'plants' => require $dir . '/plants.php',
            'mutations' => require $dir . '/mutations.php',
            'upgrades' => require $dir . '/upgrades.php',
            'economy' => require $dir . '/economy.php',
            'settings' => require $dir . '/settings.php',
            'market' => require $dir . '/market.php',
            'customers' => require $dir . '/customers.php',
            'currencies' => require $dir . '/currencies.php',
            'categories' => require $dir . '/categories.php',
        ];
        \Game\Rules::validateCatalog($cat);
        return $cat;
    }
}
