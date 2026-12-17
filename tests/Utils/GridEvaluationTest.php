<?php

namespace App\Tests\Utils;

use App\Utils\GridEvaluation;
use App\Utils\GridPicker;
use PHPUnit\Framework\TestCase;

class GridEvaluationTest extends TestCase
{
    public function testBestGridDoesNotCombineHitsFromDifferentTickets(): void
    {
        $grids = [
            ['numbers' => [1, 2], 'bonus' => [5]],
            ['numbers' => [1, 3], 'bonus' => [4]],
        ];
        $result = GridEvaluation::compare($grids, [1, 2], [4]);
        self::assertSame(1, $result['index']);
        self::assertSame(0, $result['bonus']);
        self::assertSame(2, GridEvaluation::compare($grids, [2, 3], [4])['index']);
    }

    public function testExactAndSimulatedReferencesForTwoDistinctSinglesAmongFour(): void
    {
        $results = new GridEvaluation();
        $results->record([['numbers' => [1], 'bonus' => []], ['numbers' => [2], 'bonus' => []]], [1], []);
        self::assertEqualsWithDelta(0.5, $results->summary(4, 1, 1, 2)['reference'], 1e-9);
        $control = GridEvaluation::control([[0], [1]], 4, 1, 10000);
        self::assertEqualsWithDelta(0.5, $control['mean'], 0.02);
        self::assertEqualsWithDelta(0.25, $control['variance'], 0.002);
    }

    public function testLotoDesignNeverRepeatsAPair(): void
    {
        $picker = new GridPicker();
        $coverage = $picker->coverage($picker->pick(range(1, 49), 5, 10));
        self::assertSame(100, $coverage['pairs']);
        self::assertGreaterThanOrEqual(45, $coverage['numbers']);
        self::assertSame(1, $coverage['overlap']);
    }
}
