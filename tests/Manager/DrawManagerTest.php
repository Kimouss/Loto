<?php

namespace App\Tests\Manager;

use App\Entity\Draw;
use App\Enum\Country;
use App\Manager\DrawManager;
use App\Repository\DrawRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class DrawManagerTest extends KernelTestCase
{
    private DrawRepository $repository;

    protected function setUp(): void
    {
        $this->repository = static::getContainer()->get(DrawRepository::class);
        $this->repository->createQueryBuilder('d')->delete()->getQuery()->execute();
    }

    public function testStatisticsCountEveryBallOfTheRequestedGameOnly(): void
    {
        $this->createDraw('eurodreams', '2026-12-14', [1, 2, 3, 4, 5, 6]);
        $this->createDraw('eurodreams', '2026-12-10', [6, 7, 8, 9, 10, 11]);
        $this->createDraw('loto', '2026-12-14', [6, 40, 41, 42, 43]);
        $this->createDraw('eurodreams', '2026-12-14', [6, 12, 13, 14, 15, 16], Country::Belgium);

        $average = static::getContainer()->get(DrawManager::class)->getAverageAll(Country::France, 'eurodreams');

        self::assertSame(range(1, 11), array_keys($average['result']));
        self::assertSame(2, $average['result'][6]['count']);
        self::assertEqualsWithDelta(12 / 11, $average['result'][6]['expected'], 0.0001);
        self::assertSame(6, $average['ten_most'][0]['ball']);
        self::assertCount(10, $average['ten_most']);
    }

    public function testWorldStatisticsCountEveryGameOfEveryCountry(): void
    {
        $this->createDraw('loto', '2026-12-14', [1, 2, 3, 40, 5]);
        $this->createDraw('keno', '2026-12-14', [5, 80, 81], Country::Belgium);

        $average = static::getContainer()->get(DrawManager::class)->getAverageAll(limit: 49);

        self::assertSame([1, 2, 3, 5, 40], array_keys($average['result']));
        self::assertSame(2, $average['result'][5]['count']);
        self::assertEqualsWithDelta(2, $average['result'][5]['expected'], 0.0001);
    }

    public function testWorldCountsOnlyOnceADrawSharedByCountries(): void
    {
        $this->createDraw('euromillions', '2026-12-15', [43, 25, 50, 19, 11]);
        $this->createDraw('euromillions', '2026-12-15', [11, 19, 25, 43, 50], Country::Belgium);
        $this->createDraw('powerball', '2026-12-15', [1, 2, 3, 4, 65], Country::Texas);
        $this->createDraw('powerball', '2026-12-15', [1, 12, 13, 14, 15], Country::Australia);

        $result = static::getContainer()->get(DrawManager::class)->getAverageAll(limit: 49)['result'];

        self::assertSame(1, $result[43]['count']);
        self::assertSame(2, $result[1]['count']);
    }

    public function testStatisticsFollowTheChangesOfTheDraws(): void
    {
        $manager = static::getContainer()->get(DrawManager::class);
        $this->createDraw('loto', '2026-12-14', [1, 2, 3, 40, 5]);
        self::assertSame(1, $manager->getAverageAll(limit: 49)['result'][5]['count']);

        $this->createDraw('loto', '2026-12-15', [5, 6, 7, 8, 49]);
        self::assertSame(2, $manager->getAverageAll(limit: 49)['result'][5]['count']);

        $this->repository->remove($this->repository->findOneBy(['period' => '2026-12-14']), true);
        self::assertSame(1, $manager->getAverageAll(limit: 49)['result'][5]['count']);
    }

    public function testBallsWithTheSameCountAllReachTheTopTen(): void
    {
        $this->createDraw('loto', '2026-12-14', [1, 2, 3, 4, 5]);

        $average = static::getContainer()->get(DrawManager::class)->getAverageAll(Country::France, 'loto');

        self::assertCount(5, $average['ten_most']);
    }

    private function createDraw(string $game, string $date, array $balls, Country $country = Country::France): void
    {
        $this->repository->save(
            (new Draw())->setCountry($country)->setGame($game)->setDate(new \DateTime($date))->setBalls($balls),
            true
        );
    }
}
