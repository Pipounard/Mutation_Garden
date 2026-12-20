<?php
declare(strict_types=1);

namespace Game;

final class SaveException extends \RuntimeException
{
    /** @param bool $newer sauvegarde écrite par une version plus récente du jeu */
    public function __construct(public readonly string $errorCode, public readonly bool $newer = false)
    {
        parent::__construct($errorCode);
    }
}

final class SaveCodec
{
    public const MAX_LEN = 32768;
    public const PREFIX = 'JDM7.';

    public static function encode(GameState $s): string
    {
        $json = json_encode($s->toArray(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        $payload = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        return self::PREFIX . $payload . '.' . hash('crc32b', $payload);
    }

    /** @throws SaveException */
    public static function decode(string $code, array $cat, float $now): GameState
    {
        $code = preg_replace('/\s+/u', '', $code);
        if ($code === null) {
            throw new SaveException('import_bad_format');
        }
        if (strlen($code) > self::MAX_LEN) {
            throw new SaveException('import_too_large');
        }
        if (preg_match('/\AJDM7\.([A-Za-z0-9_-]+)\.([0-9a-f]{8})\z/', $code, $m) !== 1) {
            throw new SaveException('import_bad_format');
        }
        [, $payload, $sum] = $m;
        if (!hash_equals(hash('crc32b', $payload), $sum)) {
            throw new SaveException('import_bad_checksum');
        }
        $b64 = strtr($payload, '-_', '+/');
        $b64 .= str_repeat('=', (4 - strlen($b64) % 4) % 4);
        $raw = base64_decode($b64, true);
        if ($raw === false || rtrim(strtr(base64_encode($raw), '+/', '-_'), '=') !== $payload) {
            throw new SaveException('import_bad_format');
        }
        try {
            $data = json_decode($raw, true, 6, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new SaveException('import_bad_json');
        }
        if (!is_array($data) || ($data !== [] && array_is_list($data)) || $data === []) {
            throw new SaveException('import_bad_json');
        }
        $v = $data['v'] ?? null;
        if (!is_int($v)) {
            throw new SaveException('import_invalid_state');
        }
        if ($v < 4 || $v > GameState::VERSION) {
            throw new SaveException('import_unsupported_version', $v > GameState::VERSION);
        }
        try {
            return GameState::fromImport($data, $cat, $now);
        } catch (\InvalidArgumentException) {
            throw new SaveException('import_invalid_state');
        }
    }
}
