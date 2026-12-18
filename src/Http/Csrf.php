<?php
declare(strict_types=1);

namespace Http;

final class Csrf
{
    public static function token(array &$session): string
    {
        $t = $session['csrf'] ?? null;
        if (!is_string($t) || $t === '') {
            $t = bin2hex(random_bytes(32));
            $session['csrf'] = $t;
        }
        return $t;
    }

    public static function verify(array $session, mixed $given): bool
    {
        $t = $session['csrf'] ?? null;
        if (!is_string($t) || $t === '' || !is_string($given) || $given === '') {
            return false;
        }
        return hash_equals($t, $given);
    }
}
