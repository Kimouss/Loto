<?php

namespace App\Manager;

use App\Entity\Forecast;
use App\Entity\ForecastSnapshot;
use App\Enum\Game;
use App\Repository\DrawRepository;
use App\Utils\ForecastEngine;
use App\Utils\GridEvaluation;
use App\Utils\GridPicker;
use App\Utils\WorldForecastEngine;
use Doctrine\ORM\EntityManagerInterface;

class ForecastManager
{
    private const LOTO = [
        'eras' => ['2008-10-06' => 49], 'pick' => 5, 'drawn' => 5,
        'bonus' => ['label' => 'Numéro Chance', 'eras' => ['2008-10-06' => 10], 'pick' => 1],
    ];

    /** Only the current main format is comparable. Bonus pools can change independently. */
    private const RULES = [
        Game::Loto->value => self::LOTO,
        Game::SuperLoto->value => self::LOTO + ['special' => true],
        Game::GrandLoto->value => self::LOTO + ['special' => true],
        Game::LotoNoel->value => self::LOTO + ['special' => true],
        Game::EuroMillions->value => [
            'eras' => ['2004-01-01' => 50], 'pick' => 5, 'drawn' => 5,
            'bonus' => ['label' => 'Étoiles', 'eras' => ['2004-01-01' => 9, '2011-05-10' => 11, '2016-09-27' => 12], 'pick' => 2],
        ],
        Game::EuroDreams->value => [
            'eras' => ['2023-01-01' => 40], 'pick' => 6, 'drawn' => 6,
            'bonus' => ['label' => 'Numéro Dream', 'eras' => ['2023-01-01' => 5], 'pick' => 1],
        ],
        Game::Keno->value => ['eras' => ['2025-11-03' => 56], 'pick' => 10, 'drawn' => 16],
        Game::Crescendo->value => ['eras' => ['2025-01-01' => 25], 'pick' => 10, 'drawn' => 10],
        Game::Amigo->value => ['eras' => ['2011-01-01' => 28], 'pick' => 7, 'drawn' => 7, 'daily' => true],
    ];
    /** Classic loto brought back from the whole world: 5 numbers out of 49 and 1 out of 10. */
    public const GENERAL = 'general';
    /** Enough to see every weekday of the game. */
    private const RECENT_DAYS = 10;

    public function __construct(
        private readonly DrawRepository $drawRepository,
        private readonly ForecastEngine $engine,
        private readonly GridPicker $picker,
        private readonly EntityManagerInterface $entityManager,
        private readonly WorldForecastEngine $worldEngine,
    )
    {
    }

    /**
     * @return array<string, array{label: string, range: int}> numbers to which the world can be brought back, by game
     */
    public function references(): array
    {
        $references = [];
        foreach (self::RULES as $name => $rules) {
            if (!isset($rules['special'])) {
                $references[$name] = ['label' => Game::from($name)->label(), 'range' => end($rules['eras'])];
            }
        }

        return $references;
    }

    public function computeAll(?callable $log = null): void
    {
        $log ??= static fn (string $message) => null;
        $ranges = array_unique(array_column($this->references(), 'range'));
        $world = $this->drawRepository->worldByMonth($ranges);
        $log(sprintf('%d draws of the world read', $world['draws']));
        foreach (self::RULES as $name => $rules) {
            $game = Game::from($name);
            $range = end($rules['eras']);
            $result = $this->engine->run(
                $this->drawRepository->iterateFrenchDraws($game, array_key_first($rules['eras'])),
                $rules['eras'], $rules['pick'], [$range => $world['signals'][$range]], $rules['bonus'] ?? null
            );
            $result['world_draws'] = $world['draws'];
            if ($result['evaluation'] ?? []) {
                $design = $this->picker->design($range, $rules['pick'], count($result['grids']));
                $control = GridEvaluation::control($design, $range, $rules['drawn']);
                $result['evaluation']['control'] = $control + [
                    'margin' => 1.96 * sqrt($control['variance'] * (1 / $control['trials'] + 1 / $result['evaluation']['tested'])),
                ];
            }
            $forecast = $this->entityManager->find(Forecast::class, $name);
            if ($result['draws'] > 0) {
                $this->record($game->value, $game, $result['last'], $result['slot'], $result['grids']);
                if ($forecast) {
                    $forecast->update($result);
                } else {
                    $this->entityManager->persist(new Forecast($name, $result));
                }
            } elseif ($forecast) {
                $this->entityManager->remove($forecast);
            }
            $log(sprintf('%s: %d draws, %d evaluated', $name, $result['draws'], $result['evaluation']['tested'] ?? 0));
        }
        $general = $this->worldEngine->run($this->drawRepository->iterateWorldDraws());
        $forecast = $this->entityManager->find(Forecast::class, self::GENERAL);
        if ($general['target'] !== null) {
            // Checked against the next draw of the French Loto, like its grids are meant to be played.
            $this->record(self::GENERAL, Game::Loto, $general['target']['period'], $general['target']['slot'], $general['grids']);
            $forecast ? $forecast->update($general) : $this->entityManager->persist(new Forecast(self::GENERAL, $general));
        } elseif ($forecast) {
            $this->entityManager->remove($forecast);
        }
        $log(sprintf('general: %d draws of %d games', $general['draws'], $general['games']));

        // Publish all games and their checkpoints in one transaction.
        $this->entityManager->flush();
    }

    /**
     * @param string $key    game, or general
     * @param Game   $game   game whose next draw settles the grids
     * @param string $period last draw known of that game
     */
    private function record(string $key, Game $game, string $period, string $slot, array $grids): void
    {
        $history = $this->entityManager->getRepository(ForecastSnapshot::class);
        $id = ['game' => $key, 'period' => $period, 'slot' => $slot];
        foreach ($history->findBy(['game' => $key, 'outcome' => null]) as $snapshot) {
            if ([$snapshot->getPeriod(), $snapshot->getSlot()] >= [$period, $slot]) {
                continue;
            }
            foreach ($this->drawRepository->iterateFrenchDraws($game, $snapshot->getPeriod(), $snapshot->getSlot()) as $next) {
                $snapshot->settle($next + [
                    'best' => GridEvaluation::compare($snapshot->getGrids(), $next['balls'], $next['bonus']),
                    'second_best' => $next['second'] ? GridEvaluation::compare($snapshot->getGrids(), $next['second'], []) : null,
                ]);
            }
        }
        if (!$history->find($id)) {
            $this->entityManager->persist(new ForecastSnapshot($key, $period, $slot, $grids));
        }
    }

    /**
     * @return array<string, array<string, mixed>> by game, the next draw first
     */
    public function forecasts(\DateTimeImmutable $today): array
    {
        $forecasts = [];
        foreach ($this->entityManager->getRepository(Forecast::class)->findAll() as $forecast) {
            if (!isset(self::RULES[$forecast->getGame()])) {
                continue;
            }
            $rules = self::RULES[$forecast->getGame()];
            $game = Game::from($forecast->getGame());
            $days = isset($rules['special']) ? [] : $this->drawRepository->findLastDays($game, self::RECENT_DAYS);
            $history = $this->entityManager->getRepository(ForecastSnapshot::class)->findBy(
                ['game' => $game->value], ['period' => 'DESC', 'slot' => 'DESC'], 6
            );
            $forecasts[$game->value] = array_merge([
                'game' => $game->value,
                'label' => $game->label(),
                'history' => $history,
                'date' => $days ? $this->nextDate($days, $today, $rules['daily'] ?? false) : null,
                'bonus_label' => $rules['bonus']['label'] ?? null,
                'odds' => $this->odds($rules),
                'range' => end($rules['eras']),
            ], $forecast->getResult(), $forecast->getResult()['grids'][0]);
        }
        uasort($forecasts, static fn (array $a, array $b) => ($a['date'] === null) <=> ($b['date'] === null) ?: $a['date'] <=> $b['date'] ?: $a['label'] <=> $b['label']);

        return $forecasts;
    }

    /**
     * @return array<string, mixed>|null the classic loto forecast from the whole world, for the next French Loto
     */
    public function general(\DateTimeImmutable $today): ?array
    {
        $forecast = $this->entityManager->find(Forecast::class, self::GENERAL);
        if (!$forecast) {
            return null;
        }
        $days = $this->drawRepository->findLastDays(Game::Loto, self::RECENT_DAYS);

        return $forecast->getResult() + [
            'date' => $days ? $this->nextDate($days, $today, false) : null,
            'history' => $this->entityManager->getRepository(ForecastSnapshot::class)->findBy(
                ['game' => self::GENERAL], ['period' => 'DESC', 'slot' => 'DESC'], 6
            ),
        ];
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
        $odds = GridEvaluation::combinations(end($rules['eras']), $rules['pick'])
            / GridEvaluation::combinations($rules['drawn'], $rules['pick']);
        if (isset($rules['bonus'])) {
            $odds *= GridEvaluation::combinations(end($rules['bonus']['eras']), $rules['bonus']['pick']);
        }

        return (int) round($odds);
    }
}
