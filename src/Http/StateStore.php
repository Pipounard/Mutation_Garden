<?php
declare(strict_types=1);

namespace Http;

use Game\GameState;

interface StateStore
{
    public function load(array $defs, float $now): GameState;

    public function save(GameState $s): void;
}
