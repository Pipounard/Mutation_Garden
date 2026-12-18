<?php
declare(strict_types=1);

namespace Http;

use Game\GameState;

final class ArrayStateStore implements StateStore
{
    private mixed $raw = null;

    public function load(array $defs, float $now): GameState
    {
        return GameState::fromArray($this->raw, $defs, $now);
    }

    public function save(GameState $s): void
    {
        $this->raw = $s->toArray();
    }
}
