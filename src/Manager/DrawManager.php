<?php

namespace App\Manager;

use App\Enum\Country;
use App\Repository\DrawRepository;

class DrawManager
{
    public function __construct(
        private readonly DrawRepository $drawRepository,
    )
    {
    }

    /**
     * @return array{result: array<int, array<string, mixed>>, ten_most: list<array<string, mixed>>}
     */
    public function getAverageAll(?Country $country = null, ?string $game = null, int $limit = PHP_INT_MAX): array
    {
        $result = [];
        foreach ($this->drawRepository->ballStatistics($country, $game, $limit) as $ball => $statistics) {
            $result[$ball] = ['ball' => $ball] + $statistics;
        }

        $tenMost = $result;
        uasort($tenMost, static fn (array $a, array $b) => $b['score'] <=> $a['score']);
        $tenMost = array_slice($tenMost, 0, 10, true);
        foreach (array_keys($tenMost) as $ball) {
            $result[$ball]['attr'] = ['bold' => true];
        }

        return [
            'result' => $result,
            'ten_most' => array_values($tenMost),
        ];
    }
}
