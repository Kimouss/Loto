<?php

namespace App\Tests\Utils;

use App\Utils\WorldForecastEngine;
use PHPUnit\Framework\TestCase;

class WorldForecastEngineTest extends TestCase
{
    public function testWorldDrawsAreBroughtBackToTheLotoAndItsBonus(): void
    {
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(3));
        $rows = [];
        for ($i = 0; $i < 3000; $i++) {
            $date = (new \DateTimeImmutable('2000-01-01'))->modify("+$i day")->format('Y-m-d');
            // A 20/80 keno, a 5/49 loto with a lucky number out of 10, and stars out of 12.
            $rows[] = ['date' => $date, 'slot' => 'a', 'source' => 'x/keno', 'balls' => array_slice($random->shuffleArray(range(1, 80)), 0, 20), 'top' => 80, 'bonus' => [], 'bonus_top' => null];
            $rows[] = ['date' => $date, 'slot' => 'b', 'source' => 'france/loto', 'balls' => array_slice($random->shuffleArray(range(1, 49)), 0, 5), 'top' => 49, 'bonus' => [$random->getInt(1, 10)], 'bonus_top' => 10];
            $rows[] = ['date' => $date, 'slot' => 'c', 'source' => 'x/stars', 'balls' => array_slice($random->shuffleArray(range(1, 50)), 0, 5), 'top' => 50, 'bonus' => array_slice($random->shuffleArray(range(1, 12)), 0, 2), 'bonus_top' => 12];
        }

        $result = (new WorldForecastEngine())->run($rows);

        self::assertSame(9000, $result['draws']);
        self::assertCount(10, $result['grids']);
        foreach ($result['grids'] as $grid) {
            self::assertCount(5, $grid['numbers']);
            self::assertLessThanOrEqual(49, max($grid['numbers']));
            self::assertCount(1, $grid['bonus']);
            self::assertLessThanOrEqual(10, $grid['bonus'][0]);
        }
        self::assertCount(49, $result['numbers']['probabilities']);
        self::assertEqualsWithDelta(5, array_sum($result['numbers']['probabilities']), 1e-9);
        self::assertEqualsWithDelta(1, array_sum($result['bonus']['probabilities']), 1e-9);
        self::assertGreaterThan(0, $result['numbers']['evaluation']['loto']['tested']);
        self::assertGreaterThan(0, $result['numbers']['evaluation']['world']['tested']);
        self::assertSame(19068840, $result['odds']);
        self::assertSame([$date, 'b'], [$result['target']['period'], $result['target']['slot']]);
    }
}
