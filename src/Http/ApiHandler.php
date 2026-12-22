<?php
declare(strict_types=1);

namespace Http;

use Game\Engine;
use Game\SaveCodec;
use Game\SaveException;
use View\StateView;

/**
 * Corps de l'API JSON, partagé par public/api.php (session PHP) et
 * src/Static/entry.php (build statique php-wasm). Aucun accès global :
 * temps, langue, entrées et store sont injectés.
 */
final class ApiHandler
{
    public const BODY_MAX = 40960;
    public const BODY_MAX_DEFAULT = 2048;

    /**
     * Méthode déjà validée (GET ou POST), CSRF déjà vérifié par l'appelant.
     * Ordre des erreurs POST : 415, 413, 400.
     *
     * @return array{status:int, body:array}
     */
    public static function handle(string $method, string $lang, array $cat, ?string $contentType, mixed $contentLength, string $raw, StateStore $store, float $now): array
    {
        if ($method === 'GET') {
            $state = Engine::tick($store->load($cat, $now), $cat, $now);
            $store->save($state);
            return self::ok(['ok' => true, 'state' => StateView::build($state, $cat, $now, $lang)]);
        }

        $ct = strtolower(trim(explode(';', (string)$contentType)[0]));
        if ($ct !== 'application/json') {
            return self::err(415, 'unsupported_media_type', $lang);
        }
        if (is_string($contentLength) && ctype_digit($contentLength) && (int)$contentLength > self::BODY_MAX) {
            return self::err(413, 'payload_too_large', $lang);
        }
        if (strlen($raw) > self::BODY_MAX) {
            return self::err(413, 'payload_too_large', $lang);
        }
        $a = ApiRequest::parse($raw);
        if (isset($a['error'])) {
            return self::err(400, 'bad_request', $lang);
        }
        if ($a['action'] !== 'import' && strlen($raw) > self::BODY_MAX_DEFAULT) {
            return self::err(413, 'payload_too_large', $lang);
        }

        if ($a['action'] === 'import') {
            try {
                $imported = SaveCodec::decode($a['data'], $cat, $now);
            } catch (SaveException $e) {
                return self::err($e->errorCode === 'import_too_large' ? 413 : 400, $e->errorCode, $lang);
            }
            $state = Engine::tick($imported, $cat, $now);
            $store->save($state);
            return self::ok(['ok' => true, 'state' => StateView::build($state, $cat, $now, $lang)]);
        }

        $state = $store->load($cat, $now);
        if ($a['action'] === 'export') {
            $state = Engine::tick($state, $cat, $now);
            $store->save($state);
            return self::ok(['ok' => true, 'save' => SaveCodec::encode($state), 'state' => StateView::build($state, $cat, $now, $lang)]);
        }
        $r = match ($a['action']) {
            'plant' => Engine::plant($state, $cat, $now, $a['seed'], $a['cell'], null, $a['garden'] ?? 0),
            'harvest' => Engine::harvest($state, $cat, $now, $a['cell'], null, $a['garden'] ?? 0),
            'remove' => Engine::remove($state, $cat, $now, $a['cell'], null, $a['garden'] ?? 0),
            'sell' => Engine::sell($state, $cat, $now, $a['plant'], $a['qty']),
            'sell_all' => Engine::sellAll($state, $cat, $now, $a['plant']),
            'buy_upgrade' => Engine::buyUpgrade($state, $cat, $now, $a['upgrade']),
            'buy_seed' => Engine::buySeed($state, $cat, $now, $a['plant'], null, $a['qty'] ?? 1),
            'buy_blueprint' => Engine::buyBlueprint($state, $cat, $now, $a['recipe']),
            'gardener_move' => Engine::moveGardener($state, $cat, $now, $a['cell'], null, $a['garden'] ?? 0),
            'cell_config' => Engine::configureCell($state, $cat, $now, $a['cell'], $a['harvest'], $a['replant'], null, $a['garden'] ?? 0),
            'open_market' => Engine::openMarket($state, $cat, $now),
            'deliver' => Engine::deliver($state, $cat, $now),
            'buy_market_upgrade' => Engine::buyMarketUpgrade($state, $cat, $now, $a['upgrade']),
            'buy_mastery' => Engine::buyMarketUpgrade($state, $cat, $now, $a['upgrade'], null, true),
            'reset' => Engine::reset($cat, $now),
        };
        $store->save($r->state);
        $view = StateView::build($r->state, $cat, $now, $lang);
        if ($r->ok) {
            $body = ['ok' => true, 'state' => $view];
            if ($a['action'] === 'harvest') {
                $body['seed_gained'] = $r->seedGained;
            }
            if ($a['action'] === 'deliver') {
                $body['reward'] = $r->reward;
                $body['perfect'] = $r->perfect;
            }
            return self::ok($body);
        }
        $err = (string)$r->error;
        return ['status' => 409, 'body' => ['ok' => false, 'error' => $err, 'message' => StateView::message($err, $lang), 'state' => $view]];
    }

    /** @return array{status:int, body:array} */
    public static function err(int $code, string $err, string $lang): array
    {
        return ['status' => $code, 'body' => ['ok' => false, 'error' => $err, 'message' => StateView::message($err, $lang)]];
    }

    private static function ok(array $body): array
    {
        return ['status' => 200, 'body' => $body];
    }
}
