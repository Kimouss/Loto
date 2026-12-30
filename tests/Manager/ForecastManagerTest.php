<?php

namespace App\Tests\Manager;

use App\Entity\Draw;
use App\Entity\ForecastSnapshot;
use App\Enum\Country;
use App\Manager\ForecastManager;
use App\Repository\DrawRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ForecastManagerTest extends KernelTestCase
{
    private DrawRepository $repository;
    private ForecastManager $manager;

    protected function setUp(): void
    {
        $this->repository = static::getContainer()->get(DrawRepository::class);
        static::getContainer()->get('doctrine')->getManager()->createQuery('DELETE FROM '.ForecastSnapshot::class.' s')->execute();
        $this->repository->createQueryBuilder('d')->delete()->getQuery()->execute();
        $this->manager = static::getContainer()->get(ForecastManager::class);
    }

    public function testSpecialGamesAndSecondDrawsDoNotPolluteTheMainSeries(): void
    {
        $this->createDraw('loto', '2026-12-14', [1, 2, 3, 4, 45], 7, ['second_tirage' => [1, 2, 3, 4, 45]]);
        $this->createDraw('loto', '2026-12-16', [1, 2, 3, 4, 45], 7);
        $this->createDraw('superloto', '2026-12-11', [1, 2, 3, 4, 45], 7);
        $this->createDraw('loto', '2026-12-16', [6, 7, 80, 81, 82], null, null, Country::Belgium);

        $forecasts = $this->compute('2026-12-17');

        self::assertSame(['loto', 'superloto'], array_keys($forecasts));
        self::assertNull($forecasts['superloto']['date']);
        self::assertCount(10, $forecasts['superloto']['grids']);
        self::assertSame('Loto', $forecasts['loto']['label']);
        self::assertSame(2, $forecasts['loto']['draws']);
        self::assertSame(5, $forecasts['loto']['world_draws']);
        self::assertCount(5, $forecasts['loto']['numbers']);
        self::assertLessThanOrEqual(49, max($forecasts['loto']['numbers']));
        self::assertSame([7], $forecasts['loto']['bonus']);
        self::assertSame(19068840, $forecasts['loto']['odds']);
        // Monday and Wednesday only: the Friday of the Super Loto does not count.
        self::assertSame('2026-12-21', $forecasts['loto']['date']->format('Y-m-d'));
    }

    public function testEveryGameHasItsOwnForecast(): void
    {
        $this->createDraw('amigo', '2026-12-17', range(1, 7));
        $this->createDraw('crescendo', '2026-12-12', range(1, 10));
        $this->createDraw('keno', '2026-12-16', range(1, 16));
        $this->createDraw('eurodreams', '2026-12-14', range(1, 6), null, ['numero_dream' => '1']);
        $this->createDraw('euromillions', '2026-12-15', range(1, 5), null, ['etoiles' => [2, 6]]);

        $forecasts = $this->compute('2026-12-17');

        self::assertEquals(
            ['amigo' => 1184040, 'crescendo' => 3268760, 'keno' => 4446435, 'eurodreams' => 19191900, 'euromillions' => 139838160],
            array_column($forecasts, 'odds', 'game')
        );
        self::assertEquals(
            ['amigo' => 7, 'crescendo' => 10, 'keno' => 10, 'eurodreams' => 6, 'euromillions' => 5],
            array_map(static fn (array $forecast) => count($forecast['numbers']), $forecasts)
        );
        self::assertSame([2, 6], $forecasts['euromillions']['bonus']);
        foreach ($forecasts as $forecast) {
            self::assertCount(10, $forecast['grids']);
            self::assertSame($forecast['numbers'], $forecast['grids'][0]['numbers']);
            self::assertSame($forecast['bonus'], $forecast['grids'][0]['bonus']);
        }
        self::assertCount(2, $forecasts['euromillions']['grids'][9]['bonus']);
        self::assertSame([], $forecasts['amigo']['grids'][9]['bonus']);
        self::assertSame('2026-12-17', $forecasts['amigo']['date']->format('Y-m-d'));
        self::assertSame('2026-12-19', $forecasts['crescendo']['date']->format('Y-m-d'));
    }

    public function testFirstPublicationIsFrozenAndComparedToTheImmediateNextDraw(): void
    {
        $this->createDraw('loto', '2008-10-04', [1, 2, 3, 4, 5, 6]);
        $this->createDraw('loto', '2026-12-14', [3, 5, 8, 12, 49], 7);
        $first = $this->compute('2026-12-15')['loto'];
        self::assertSame(1, $first['draws']);
        self::assertCount(1, $this->compute('2026-12-15')['loto']['history']);

        $this->createDraw('loto', '2026-12-16', $first['numbers'], $first['bonus'][0], [
            'second_tirage' => $first['grids'][3]['numbers'],
        ]);
        $this->createDraw('loto', '2026-12-19', [7, 11, 12, 21, 33], 3);
        $history = $this->compute('2026-12-20')['loto']['history'];

        self::assertCount(2, $history);
        self::assertNull($history[0]->getOutcome());
        self::assertSame($first['grids'], $history[1]->getGrids());
        $outcome = $history[1]->getOutcome();
        self::assertSame('2026-12-16', $outcome['date']);
        self::assertSame(5, $outcome['best']['hits']);
        self::assertSame(1, $outcome['best']['bonus']);
        self::assertSame(4, $outcome['second_best']['index']);
    }

    public function testSeveralDrawsOnOneDayHaveDistinctSnapshots(): void
    {
        foreach (['13:00:00', '14:00:00'] as $slot) {
            $this->repository->save((new Draw())->setGame('crescendo')->setDate(new \DateTime('2026-12-12'))
                ->setSlot($slot)->setBalls(range(1, 10)), true);
            $result = $this->compute('2026-12-12')['crescendo'];
        }
        self::assertSame('14:00:00', $result['history'][1]->getOutcome()['slot']);
    }

    public function testGeneralLotoLearnsFromEveryCountryAndIsCheckedAgainstTheNextLoto(): void
    {
        $this->createDraw('loto', '2026-12-14', [3, 5, 8, 12, 49], 7, ['second_tirage' => [1, 2, 3, 4, 5]]);
        $this->createDraw('keno', '2026-12-15', range(31, 50), null, null, Country::Belgium);
        $this->createDraw('euromillions', '2026-12-15', [1, 2, 3, 4, 50], null, ['etoiles' => [11, 12]], Country::Austria);
        $this->createDraw('pick3', '2026-12-15', [1, 2, 3], null, null, Country::Texas);

        $this->manager->computeAll();
        $general = $this->manager->general(new \DateTimeImmutable('2026-12-15'));

        // Digit games are left out; the loto, its second draw, the keno and the EuroMillions are in.
        self::assertSame(4, $general['draws']);
        self::assertSame(3, $general['games']);
        self::assertCount(10, $general['grids']);
        foreach ($general['grids'] as $grid) {
            self::assertCount(5, $grid['numbers']);
            self::assertLessThanOrEqual(49, max($grid['numbers']));
            self::assertCount(1, $grid['bonus']);
            self::assertLessThanOrEqual(10, $grid['bonus'][0]);
        }
        // Numbers above 49 and stars above 10 are left out.
        self::assertSame(2, $general['numbers']['statistics'][49]['count']);
        self::assertArrayNotHasKey(50, $general['numbers']['statistics']);
        self::assertSame(1, $general['bonus']['statistics'][7]['count']);
        self::assertSame('2026-12-21', $general['date']->format('Y-m-d'));
        self::assertArrayNotHasKey('general', $this->manager->forecasts(new \DateTimeImmutable('2026-12-15')));

        $first = $general['grids'][0];
        $this->createDraw('loto', '2026-12-16', $first['numbers'], $first['bonus'][0]);
        $this->manager->computeAll();
        $outcome = $this->manager->general(new \DateTimeImmutable('2026-12-17'))['history'][1]->getOutcome();
        self::assertSame(['index' => 1, 'hits' => 5, 'bonus' => 1, 'total' => $outcome['best']['total']], $outcome['best']);
    }

    public function testNoDrawGivesNoForecast(): void
    {
        self::assertSame([], $this->compute('2026-12-17'));
        self::assertNull($this->manager->general(new \DateTimeImmutable('2026-12-17')));
    }

    private function compute(string $today): array
    {
        $this->manager->computeAll();

        return $this->manager->forecasts(new \DateTimeImmutable($today));
    }

    private function createDraw(string $game, string $date, array $balls, ?int $luckyBall = null, ?array $extras = null, Country $country = Country::France): void
    {
        $this->repository->save(
            (new Draw())->setCountry($country)->setGame($game)->setDate(new \DateTime($date))->setBalls($balls)->setLuckyBall($luckyBall)->setExtras($extras),
            true
        );
    }
}
