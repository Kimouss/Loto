<?php

namespace App\Tests\Utils;

use App\Utils\WorldModel;
use PHPUnit\Framework\TestCase;

class WorldModelTest extends TestCase
{
    public function testSmallerGamesDoNotFavourTheirNumbers(): void
    {
        $model = new WorldModel(20, 3);
        $random = $this->random();
        for ($i = 0; $i < 4000; $i++) {
            // Half of the draws only hold numbers 1 to 10.
            $range = $i % 2 ? 10 : 20;
            $model->learn('game'.$range, $this->draw($random, $range, 3), $range);
        }

        $statistics = $model->statistics();

        self::assertLessThan(4, max(array_map('abs', array_column($statistics['numbers'], 'score'))));
        self::assertGreaterThan(0.001, $statistics['chi2']['p']);
        self::assertEqualsWithDelta(2000 * 3 / 20 + 2000 * 3 / 10, $statistics['numbers'][1]['expected'], 1e-6);
        self::assertEqualsWithDelta(300, $statistics['numbers'][20]['expected'], 1e-6);
    }

    public function testFairDrawsGiveEveryNumberTheSameProbability(): void
    {
        $model = new WorldModel(20, 3);
        $random = $this->random();
        for ($i = 0; $i < 4000; $i++) {
            $model->learn('lotto', $this->draw($random, 20, 3), 20);
        }

        $probabilities = $model->predict('lotto', 3)['probabilities'];

        self::assertEqualsWithDelta(3, array_sum($probabilities), 1e-9);
        // With no real difference between numbers, the empirical Bayes estimate stays at 3/20 for each.
        foreach ($model->statistics()['numbers'] as $number) {
            self::assertEqualsWithDelta(1, $number['bayes'], 0.02);
        }
    }

    public function testLoadedNumberIsFoundAndTheModelLearnsToTrustIt(): void
    {
        $model = new WorldModel(20, 3);
        $random = $this->random();
        for ($i = 0; $i < 6000; $i++) {
            $balls = $i % 4 === 0 ? array_values(array_unique([7, ...$this->draw($random, 20, 2)])) : $this->draw($random, 20, 3);
            $balls = array_slice($balls, 0, 3);
            if (count($balls) < 3) {
                continue;
            }
            if ($i > 1000) {
                $model->evaluate('lotto', $balls, 'all');
            }
            $model->learn('lotto', $balls, 20);
        }

        self::assertSame(7, $model->predict('lotto', 3)['ranking'][0]);
        $summary = $model->summary()['all'];
        self::assertGreaterThan(5, $summary['methods']['frequency']['score']);
        self::assertGreaterThan(5, $summary['methods']['learned']['score']);
        self::assertGreaterThan(0.5, $summary['information_gain']);
        self::assertGreaterThan(1.1, $model->statistics()['numbers'][7]['bayes']);
    }

    public function testFairDrawsTeachTheModelNothing(): void
    {
        $model = new WorldModel(20, 3);
        $random = $this->random();
        for ($i = 0; $i < 6000; $i++) {
            $balls = $this->draw($random, 20, 3);
            if ($i > 1000) {
                $model->evaluate('lotto', $balls, 'all');
            }
            $model->learn('lotto', $balls, 20);
        }

        $summary = $model->summary()['all'];
        foreach ($summary['methods'] as $method) {
            self::assertLessThan(4, abs($method['score']));
        }
        self::assertLessThan(0.2, abs($summary['information_gain']));
    }

    public function testFollowingDependsOnTheLastDrawOfTheSameGame(): void
    {
        $model = new WorldModel(20, 2);
        for ($i = 0; $i < 300; $i++) {
            // In game A, 1 and 2 are always followed by 9 and 10; game B draws in between.
            $model->learn('a', $i % 2 ? [9, 10] : [1, 2], 20);
            $model->learn('b', [($i % 18) + 1, (($i + 5) % 18) + 1], 20);
        }
        $model->learn('a', [1, 2], 20);

        self::assertEqualsCanonicalizing([9, 10], array_slice($model->predict('a', 2)['rankings']['following'], 0, 2));
    }

    private function random(): \Random\Randomizer
    {
        return new \Random\Randomizer(new \Random\Engine\Mt19937(7));
    }

    private function draw(\Random\Randomizer $random, int $range, int $size): array
    {
        return array_slice($random->shuffleArray(range(1, $range)), 0, $size);
    }
}
