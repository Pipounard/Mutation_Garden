<?php
declare(strict_types=1);

namespace StaticBuild;

use Game\GameState;
use Game\SaveCodec;
use Game\SaveException;
use Http\StateStore;

/**
 * Store du build statique : l'état persiste sous forme de code de sauvegarde
 * (SaveCodec), donc validé par les bornes d'import. Toute valeur corrompue,
 * hostile ou de version inconnue donne une partie neuve, jamais une exception.
 */
final class SaveStringStore implements StateStore
{
    private ?string $code;

    public function __construct(?string $code)
    {
        $this->code = $code;
    }

    public function load(array $defs, float $now): GameState
    {
        if (is_string($this->code) && $this->code !== '') {
            try {
                return SaveCodec::decode($this->code, $defs, $now);
            } catch (SaveException | \InvalidArgumentException | \TypeError) {
                // partie neuve ci-dessous
            }
        }
        return GameState::fromArray(null, $defs, $now);
    }

    public function save(GameState $s): void
    {
        $this->code = SaveCodec::encode($s);
    }

    public function code(): ?string
    {
        return $this->code;
    }
}
