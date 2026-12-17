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

    public function testSecondDrawReusesTicketsIncludingWhenMainResultChanges(): void
    {
        $engine = new ForecastEngine();
        $era = ['2020-01-01' => 20];
        $draws = $this->draws(100, false);
        $grids = $engine->run($draws, $era, 3)['grids'];
        $draws[] = ['date' => '2020-01-02', 'balls' => $grids[0]['numbers'], 'second' => $grids[9]['numbers']];
        $result = $engine->run($draws, $era, 3);
        self::assertSame(1, $result['evaluation']['tested']);
        self::assertEquals(3, $result['methods']['combined']['hits']);
        self::assertEquals(3, $result['second']['best']);
        $draws[100]['balls'] = $grids[4]['numbers'];
        self::assertSame($result['second'], $engine->run($draws, $era, 3)['second']);
    }

    public function testWeightsAreNormalisedAndUpdatedOnlyAfterEvaluation(): void
    {
        $data = $this->draws(600, true);
        $engine = new ForecastEngine();
        $era = ['2020-01-01' => 20];
        $result = $engine->run($data, $era, 3);
        self::assertEqualsWithDelta(1, array_sum(array_column($result['methods'], 'weight')), 1e-10);
        self::assertGreaterThan($result['methods']['overdue']['weight'], $result['methods']['frequency']['weight']);
        self::assertSame(99, $result['methods']['last500']['tested']);
        self::assertSame(500, array_sum($result['evaluation']['histogram']));
        self::assertSame($result, $engine->run($data, $era, 3));
    }

    public function testFutureAndOngoingWorldMonthsAreNeverUsed(): void
    {
        $engine = new ForecastEngine();
        $data = $this->draws(200, false);
        $era = ['2020-01-01' => 20];
        $month = [20 => [900, 0.0, 1.0]];
        $world = [20 => ['2020-01' => $month, '2020-02' => $month]];
        self::assertSame($engine->run($data, $era, 3, [20 => []]), $engine->run($data, $era, 3, $world));
    }

    public function testChangingBonusPoolResetsOnlyBonusLearning(): void
    {
        $draws = $this->draws(250, false);
        foreach ($draws as $i => &$row) {
            $row['date'] = $i < 110 ? '2020-01-01' : '2020-02-01';
            $row['bonus'] = [$i < 110 ? 1 : 6];
        }
        $result = (new ForecastEngine())->run($draws, ['2020-01-01' => 20], 3, null, [
            'pick' => 1, 'eras' => ['2020-01-01' => 5, '2020-02-01' => 6],
        ]);
        self::assertSame(150, $result['methods']['combined']['tested']);
        self::assertSame(40, $result['bonus_methods']['combined']['tested']);
        self::assertSame([6], $result['grids'][0]['bonus']);
    }

    public function testDuplicateBallIsRejected(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        (new ForecastEngine())->run([['date' => '2020-01-01', 'balls' => [1, 2, 2]]], ['2020-01-01' => 20], 3);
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
