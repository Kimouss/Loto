<?php

namespace App\Manager;

use App\Entity\Forecast;
use App\Enum\Game;
use App\Repository\DrawRepository;
use App\Utils\ForecastEngine;
use App\Utils\GridPicker;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Forecasts the next draw of every French game. It has no better chance than any other grid: see ForecastEngine.
 */
class ForecastManager
{
    /**
     * games: those sharing the same rules, studied together
     * eras: highest number, by first day (read in the FDJ files)
     * pick: numbers on a grid, drawn: numbers drawn under the current rules
     * daily: several draws a day, so that one may remain on the last day known
     */
    private const RULES = [
        Game::Loto->value => [
            'games' => [Game::Loto, Game::SuperLoto, Game::GrandLoto, Game::LotoNoel],
            'eras' => ['1976-01-01' => 49], 'pick' => 5, 'drawn' => 5, 'daily' => false,
            'bonus' => ['label' => 'Numéro Chance', 'column' => 'CASE WHEN lucky_ball IS NOT NULL THEN jsonb_build_array(lucky_ball) END', 'eras' => ['2008-10-06' => 10], 'pick' => 1],
        ],
        Game::EuroMillions->value => [
            'games' => [Game::EuroMillions],
            'eras' => ['2004-01-01' => 50], 'pick' => 5, 'drawn' => 5, 'daily' => false,
            'bonus' => ['label' => 'Étoiles', 'column' => "(extras->'etoiles')::jsonb", 'eras' => ['2004-01-01' => 9, '2011-05-10' => 11, '2016-09-27' => 12], 'pick' => 2],
        ],
        Game::EuroDreams->value => [
            'games' => [Game::EuroDreams],
            'eras' => ['2023-01-01' => 40], 'pick' => 6, 'drawn' => 6, 'daily' => false,
            'bonus' => ['label' => 'Numéro Dream', 'column' => "CASE WHEN extras->>'numero_dream' IS NOT NULL THEN jsonb_build_array((extras->>'numero_dream')::int) END", 'eras' => ['2023-01-01' => 5], 'pick' => 1],
        ],
        Game::Keno->value => [
            'games' => [Game::Keno],
            'eras' => ['1993-01-01' => 70, '2025-11-03' => 56], 'pick' => 10, 'drawn' => 16, 'daily' => false,
        ],
        Game::Amigo->value => [
            'games' => [Game::Amigo],
            'eras' => ['2011-01-01' => 28], 'pick' => 7, 'drawn' => 7, 'daily' => true,
        ],
        // Its letter is given at random to the player: nothing to forecast.
        Game::Crescendo->value => [
            'games' => [Game::Crescendo],
            'eras' => ['2025-01-01' => 25], 'pick' => 10, 'drawn' => 10, 'daily' => false,
        ],
    ];
    /** Enough to see every weekday of the game. */
    private const RECENT_DAYS = 10;
    private const GRIDS = 10;

    public function __construct(
        private readonly DrawRepository $drawRepository,
        private readonly ForecastEngine $engine,
        private readonly GridPicker $gridPicker,
        private readonly EntityManagerInterface $entityManager,
    )
    {
    }

    /**
     * @return array<string, array{label: string, range: int}> numbers to which the world can be brought back, by game
     */
    public function references(): array
    {
        return array_map(static fn (array $rules) => [
            'label' => $rules['games'][0]->label(),
            'range' => end($rules['eras']),
        ], self::RULES);
    }

    public function computeAll(?callable $log = null): void
    {
        $log ??= static fn (string $message) => null;

        $ranges = array_values(array_unique(array_merge(...array_map(static fn (array $rules) => array_values($rules['eras']), array_values(self::RULES)))));
        $world = $this->drawRepository->worldByMonth($ranges);
        $log(sprintf('%d draws of the world read', $world['draws']));

        foreach (self::RULES as $name => $rules) {
            $games = array_map(static fn (Game $game) => $game->value, $rules['games']);
            $result = $this->engine->run(
                $this->drawRepository->iterateFrenchDraws($games),
                $rules['eras'],
                $rules['pick'],
                array_intersect_key($world['limits'], array_flip($rules['eras']))
            );
            $result['world_draws'] = $world['draws'];
            $grids = $this->gridPicker->pick($result['ranking'], $rules['pick'], self::GRIDS);
            $bonuses = [];
            if (isset($rules['bonus'])) {
                $bonus = $this->engine->run(
                    $this->drawRepository->iterateFrenchBonuses($games, $rules['bonus']['column']),
                    $rules['bonus']['eras'],
                    $rules['bonus']['pick']
                );
                if ($bonus['draws'] > 0) {
                    $bonuses = $this->gridPicker->pick($bonus['ranking'], $rules['bonus']['pick'], self::GRIDS);
                }
            }
            $result['grids'] = array_map(
                static fn (array $numbers, int $index) => ['numbers' => $numbers, 'bonus' => $bonuses[$index] ?? []],
                $grids,
                array_keys($grids)
            );

            $forecast = $this->entityManager->find(Forecast::class, $name);
            if ($forecast) {
                $this->entityManager->remove($forecast);
                $this->entityManager->flush();
            }
            if ($result['draws'] > 0) {
                $this->entityManager->persist(new Forecast($name, $result));
                $this->entityManager->flush();
                $log(sprintf('%s: %d draws replayed', $name, $result['draws']));
            }
        }
    }

    /**
     * @return array<string, array<string, mixed>> by game, the next draw first
     */
    public function forecasts(\DateTimeImmutable $today): array
    {
        $forecasts = [];
        foreach ($this->entityManager->getRepository(Forecast::class)->findAll() as $forecast) {
            $rules = self::RULES[$forecast->getGame()];
            $game = Game::from($forecast->getGame());
            $days = $this->drawRepository->findLastDays($game, self::RECENT_DAYS);
            $forecasts[$game->value] = array_merge([
                'game' => $game->value,
                'label' => implode(', ', array_map(static fn (Game $game) => $game->label(), $rules['games'])),
                'date' => $days ? $this->nextDate($days, $today, $rules['daily']) : null,
                'bonus_label' => $rules['bonus']['label'] ?? null,
                'odds' => $this->odds($rules),
                'range' => end($rules['eras']),
            ], $forecast->getResult(), $forecast->getResult()['grids'][0]);
        }
        uasort($forecasts, static fn (array $a, array $b) => $a['date'] <=> $b['date']);

        return $forecasts;
    }

    /**
     * @param non-empty-list<string> $days most recent first
     */
    private function nextDate(array $days, \DateTimeImmutable $today, bool $daily): \DateTimeImmutable
    {
        $weekdays = array_map(static fn (string $day) => (new \DateTimeImmutable($day))->format('N'), $days);
        $next = max($today->setTime(0, 0), (new \DateTimeImmutable($days[0]))->modify($daily ? '+0 day' : '+1 day'));
        while (!in_array($next->format('N'), $weekdays, true)) {
            $next = $next->modify('+1 day');
        }

        return $next;
    }

    /**
     * One chance out of how many that every number of the grid is drawn.
     */
    private function odds(array $rules): int
    {
        $odds = intdiv($this->combinations($rules['pick'], end($rules['eras'])), $this->combinations($rules['pick'], $rules['drawn']));
        if (isset($rules['bonus'])) {
            $odds *= $this->combinations($rules['bonus']['pick'], end($rules['bonus']['eras']));
        }

        return $odds;
    }

    private function combinations(int $drawn, int $size): int
    {
        $result = 1;
        for ($i = 1; $i <= $drawn; $i++) {
            $result = intdiv($result * ($size - $drawn + $i), $i);
        }

        return $result;
    }
}
