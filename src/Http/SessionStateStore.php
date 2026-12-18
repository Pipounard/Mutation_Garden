<?php
declare(strict_types=1);

namespace Http;

use Game\GameState;

final class SessionStateStore implements StateStore
{
    private array $session;

    public function __construct(array &$session)
    {
        $this->session = &$session;
    }

    public function load(array $defs, float $now): GameState
    {
        return GameState::fromArray($this->session['game'] ?? null, $defs, $now);
    }

    public function save(GameState $s): void
    {
        $this->session['game'] = $s->toArray();
    }
}
