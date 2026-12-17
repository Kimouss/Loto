<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Stored because replaying a million draws takes minutes.
 */
#[ORM\Entity]
class Forecast
{
    #[ORM\Id]
    #[ORM\Column(length: 20)]
    private string $game;

    #[ORM\Column(type: Types::JSON)]
    private array $result;

    public function __construct(string $game, array $result)
    {
        $this->game = $game;
        $this->result = $result;
    }

    public function update(array $result): void
    {
        $this->result = $result;
    }

    public function getGame(): string
    {
        return $this->game;
    }

    public function getResult(): array
    {
        return $this->result;
    }
}
