<?php
declare(strict_types=1);

namespace Http;

use Game\Rules;

final class ApiRequest
{
    private const SCHEMAS = [
        'plant' => ['seed' => 'id', 'cell' => 'int'],
        'harvest' => ['cell' => 'int'],
        'remove' => ['cell' => 'int'],
        'sell' => ['plant' => 'id', 'qty' => 'int'],
        'sell_all' => ['plant' => 'id'],
        'buy_upgrade' => ['upgrade' => 'id'],
        'buy_seed' => ['plant' => 'id'],
        'buy_blueprint' => ['recipe' => 'id'],
        'reset' => ['confirm' => 'true'],
        'export' => [],
        'import' => ['data' => 'string'],
        'gardener_move' => ['cell' => 'int'],
        'cell_config' => ['cell' => 'int', 'harvest' => 'bool', 'replant' => 'bool'],
        'open_market' => [],
        'deliver' => [],
        'buy_market_upgrade' => ['upgrade' => 'id'],
        'buy_mastery' => ['upgrade' => 'id'],
    ];

    /** Champs facultatifs : absents => valeur par défaut côté handler. 'qty' = entier 1..MAX_COUNT ou "max". */
    private const OPTIONAL = [
        'buy_seed' => ['qty' => 'qty'],
    ];

    private const GARDEN_ACTIONS = ['plant', 'harvest', 'remove', 'gardener_move', 'cell_config'];

    /** @return array<string,mixed>|array{error:string} action + champs, ou ['error'=>'bad_request'] */
    public static function parse(string $raw): array
    {
        $bad = ['error' => 'bad_request'];
        try {
            $data = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $bad;
        }
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            return $bad;
        }
        $action = $data['action'] ?? null;
        if (!is_string($action) || !isset(self::SCHEMAS[$action])) {
            return $bad;
        }
        $schema = self::SCHEMAS[$action];
        $out = ['action' => $action];
        $extra = 0;
        if (in_array($action, self::GARDEN_ACTIONS, true) && array_key_exists('garden', $data)) {
            if (!is_int($data['garden']) || $data['garden'] < 0) {
                return $bad;
            }
            $out['garden'] = $data['garden'];
            $extra = 1;
        }
        foreach (self::OPTIONAL[$action] ?? [] as $key => $type) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $v = $data[$key];
            if ($type === 'qty' && $v !== 'max' && (!is_int($v) || $v < 1 || $v > Rules::MAX_COUNT)) {
                return $bad;
            }
            $out[$key] = $v;
            $extra++;
        }
        if (count($data) !== count($schema) + 1 + $extra) {
            return $bad;
        }
        foreach ($schema as $key => $type) {
            $v = $data[$key] ?? null;
            if ($type === 'true' && $v !== true) {
                return $bad;
            }
            if ($type === 'bool' && !is_bool($v)) {
                return $bad;
            }
            if ($type === 'string' && !is_string($v)) {
                return $bad;
            }
            if ($type === 'int' && !is_int($v)) {
                return $bad;
            }
            if ($type === 'id' && (!is_string($v) || preg_match(Rules::ID_REGEX, $v) !== 1)) {
                return $bad;
            }
            $out[$key] = $v;
        }
        return $out;
    }
}
