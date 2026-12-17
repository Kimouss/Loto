<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** The first set published after a given draw. Only the subsequent outcome can be added. */
#[ORM\Entity]
class ForecastSnapshot
{
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $outcome = null;

    public function __construct(
        #[ORM\Id, ORM\Column(length: 20)]
        private string $game,
        #[ORM\Id, ORM\Column(length: 10)]
        private string $period,
        #[ORM\Id, ORM\Column(length: 20)]
        private string $slot,
        #[ORM\Column(type: 'json')]
        private array $grids,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getGrids(): array
    {
        return $this->grids;
    }

    public function getPeriod(): string
    {
        return $this->period;
    }

    public function getSlot(): string
    {
        return $this->slot;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getOutcome(): ?array
    {
        return $this->outcome;
    }

    public function settle(array $outcome): void
    {
        $this->outcome ??= $outcome;
    }
}
