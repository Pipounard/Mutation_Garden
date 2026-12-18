<?php
declare(strict_types=1);

namespace Game;

final class ActionResult
{
    public function __construct(
        public GameState $state,
        public bool $ok,
        public ?string $error = null,
        public ?bool $seedGained = null,
        public ?int $reward = null,
        public ?bool $perfect = null,
    ) {
    }
}
