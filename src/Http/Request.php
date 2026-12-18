<?php
declare(strict_types=1);

namespace Http;

use Game\Rules;

final class Request
{
    /** @return array{action:string,id?:string}|array{error:string} */
    public static function parseAction(array $post): array
    {
        $action = $post['action'] ?? null;
        if (!is_string($action)) {
            return ['error' => 'bad_input'];
        }
        if (array_key_exists('id', $post) && !is_string($post['id'])) {
            return ['error' => 'bad_input'];
        }
        if (array_key_exists('csrf', $post) && !is_string($post['csrf'])) {
            return ['error' => 'bad_input'];
        }
        if ($action === 'click') {
            return ['action' => 'click'];
        }
        if ($action === 'buy') {
            $id = $post['id'] ?? null;
            if (!is_string($id) || preg_match(Rules::ID_REGEX, $id) !== 1) {
                return ['error' => 'bad_id'];
            }
            return ['action' => 'buy', 'id' => $id];
        }
        return ['error' => 'bad_action'];
    }
}
