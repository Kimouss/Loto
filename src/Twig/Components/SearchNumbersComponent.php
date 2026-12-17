<?php

namespace App\Twig\Components;

use App\Enum\Country;
use App\Enum\Game;
use App\Repository\DrawRepository;
use Knp\Component\Pager\Pagination\PaginationInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent('search_numbers')]
class SearchNumbersComponent
{
    use DefaultActionTrait;

    #[LiveProp(writable: true)]
    public ?string $query = null;

    #[LiveProp]
    public ?Country $country = null;

    #[LiveProp]
    public ?string $game = null;

    #[LiveProp(writable: true)]
    public int $limit = 10;

    public function __construct(
        private readonly DrawRepository     $drawRepository,
        private readonly PaginatorInterface $paginator,
        private readonly RequestStack $requestStack,
    )
    {
    }

    public function getHighestBall(): int
    {
        return match (true) {
            $this->country !== Country::France => 90,
            $this->game === Game::Keno->value => 70,
            default => 50,
        };
    }

    public function getPagination(): PaginationInterface
    {
        $query = $this->drawRepository->getAllQuery($this->query, $this->country, $this->game);

        return $this->paginator->paginate(
            $query,
            $this->requestStack->getCurrentRequest()->query->getInt('page', 1),
            $this->limit,
            [PaginatorInterface::DISTINCT => false]
        );
    }
}
