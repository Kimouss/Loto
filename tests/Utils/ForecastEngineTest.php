<?php

namespace App\Tests\Utils;

use App\Utils\ForecastEngine;
use PHPUnit\Framework\TestCase;

class ForecastEngineTest extends TestCase
{
    public function testLoadedDrumIsFoundAndBeatsChance(): void
    {
        $result = (new ForecastEngine())->run($this->draws(600, loaded: true), ['2020-01-01' => 20], 3);

        self::assertEqualsCanonicalizing([1, 2, 3], array_slice($result['ranking'], 0, 3));
        self::assertCount(20, $result['ranking']);
        $frequency = $result['methods']['frequency'];
        self::assertSame(500, $frequency['tested']);
        self::assertEqualsWithDelta(3 * 3 / 20, $frequency['chance'], 1e-9);
        self::assertGreaterThan(5, $frequency['score']);
        self::assertGreaterThan(5, $result['methods']['combined']['score']);
    }

    public function testFairDrumGivesNoAdvantage(): void
    {
        foreach ((new ForecastEngine())->run($this->draws(3000, loaded: false), ['2020-01-01' => 20], 3)['methods'] as $method) {
            self::assertLessThan(4, abs($method['score']));
        }
    }

    public function testNumbersOutOfTheCurrentRangeAreNeverPlayed(): void
    {
        $draws = [];
        for ($i = 0; $i < 150; $i++) {
            $draws[] = ['date' => '2020-01-01', 'balls' => [19, 20, 1 + $i % 10]];
        }
        $draws[] = ['date' => '2021-01-01', 'balls' => [1, 2, 3]];

        $result = (new ForecastEngine())->run($draws, ['2020-01-01' => 20, '2021-01-01' => 10], 3);

        self::assertEqualsCanonicalizing(range(1, 10), $result['ranking']);
        self::assertSame(151, $result['draws']);
    }

    public function testWorldDrawsWeighOnTheForecast(): void
    {
        $world = [10 => ['2019-12' => [7 => [900, 500.0, 250.0]] + array_fill(1, 10, [480, 500.0, 250.0])]];

        $result = (new ForecastEngine())->run([['date' => '2020-01-01', 'balls' => [1]]], ['2020-01-01' => 10], 1, $world);

        self::assertSame(7, $result['ranking'][0]);
    }

    private function draws(int $number, bool $loaded): array
    {
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(42));
        $draws = [];
        for ($i = 0; $i < $number; $i++) {
            $pool = $loaded && $i % 3 === 0 ? [1, 2, 3] : range(1, 20);
            $draws[] = ['date' => '2020-01-01', 'balls' => array_slice($random->shuffleArray($pool), 0, 3)];
        }

        return $draws;
    }
}
