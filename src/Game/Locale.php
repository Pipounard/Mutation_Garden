<?php
declare(strict_types=1);

namespace Game;

final class Locale
{
    public const LANGS = ['en', 'fr'];
    public const DEFAULT = 'en';

    /** Valeur EXACTE de la liste blanche, sinon la langue par défaut. */
    public static function pick(?string $header): string
    {
        return ($header !== null && in_array($header, self::LANGS, true)) ? $header : self::DEFAULT;
    }

    /** @param array<string,string> $v */
    public static function text(array $v, string $lang): string
    {
        return $v[$lang] ?? $v[self::DEFAULT];
    }
}
