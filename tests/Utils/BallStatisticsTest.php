<?php

namespace App\Tests\Utils;

use App\Utils\BallStatistics;
use PHPUnit\Framework\TestCase;

class BallStatisticsTest extends TestCase
{
    public function testEachNumberIsComparedWithAFairDrawOfItsOwnGame(): void
    {
        // Small: 100 draws of 1 ball among 2. Large: 100 draws of 2 balls among 4.
        $statistics = $this->compute([
            ...$this->month('small', '2026-01', 100, [11 => 60, 12 => 40]),
            ...$this->month('large', '2026-01', 100, [11 => 50, 12 => 50, 13 => 60, 14 => 40]),
        ]);

        self::assertSame([11, 12, 13, 14], array_keys($statistics));
        self::assertSame(110, $statistics[11]['count']);
        self::assertEqualsWithDelta(100, $statistics[11]['expected'], 1e-9);
        self::assertEqualsWithDelta(10, $statistics[11]['deviation'], 1e-9);
        // Variance: 100 * 1/2 * 1/2 for each game.
        self::assertEqualsWithDelta(10 / sqrt(50), $statistics[11]['score'], 1e-9);
        self::assertEqualsWithDelta(50, $statistics[13]['expected'], 1e-9);
        self::assertEqualsWithDelta(20, $statistics[13]['deviation'], 1e-9);
    }

    public function testNumberIsNotExpectedBeforeItEntersTheGame(): void
    {
        $statistics = $this->compute([
            ...$this->month('lotto', '2026-01', 100, [11 => 50, 12 => 50]),
            ...$this->month('lotto', '2026-02', 100, [11 => 25, 12 => 25, 13 => 25, 14 => 25]),
        ]);

        self::assertEqualsWithDelta(75, $statistics[11]['expected'], 1e-9);
        self::assertEqualsWithDelta(25, $statistics[13]['expected'], 1e-9);
        self::assertEqualsWithDelta(0, $statistics[13]['score'], 1e-9);
    }

    public function testShortAbsenceIsBadLuckAndStillExpected(): void
    {
        $statistics = $this->compute([
            ...$this->month('lotto', '2026-01', 4, [11 => 4]),
            ...$this->month('lotto', '2026-02', 4, [11 => 2, 12 => 2]),
        ]);

        self::assertEqualsWithDelta(4, $statistics[12]['expected'], 1e-9);
    }

    public function testOnlyTheNumbersOfTheReferenceRangeAreKeptAndStayFair(): void
    {
        // 100 draws of 2 balls among 4, of which 120 balls in the range 1-12.
        $statistics = (new BallStatistics())->compute($this->month('lotto', '2026-01', 100, [11 => 70, 12 => 50, 88 => 40, 90 => 40]), false, 12);

        self::assertSame([11, 12], array_keys($statistics));
        self::assertEqualsWithDelta(60, $statistics[11]['expected'], 1e-9);
        self::assertEqualsWithDelta(60, $statistics[12]['expected'], 1e-9);
    }

    public function testDigitGamesAreLeftOutOfTheWorldButNotOfTheirOwnPage(): void
    {
        $rows = $this->month('pick3', '2026-01', 100, [0 => 150, 9 => 150]);

        self::assertSame([], $this->compute($rows));
        self::assertEqualsWithDelta(150, (new BallStatistics())->compute($rows, true)[9]['expected'], 1e-9);
    }

    public function testForecastMonthDoesNotDependOnFutureAppearancesOrFrenchDraws(): void
    {
        $stats = new BallStatistics();
        $first = $this->month('italie/lotto', '2020-01', 100, [1 => 40, 12 => 60]);
        $all = [
            ...$this->month('france/loto', '2020-01', 100, [1 => 70, 40 => 30]),
            ...$first,
            ...$this->month('italie/lotto', '2020-02', 100, [1 => 20, 50 => 80]),
        ];
        $initial = $stats->monthly($first, false, [49], true)['signals'][49]['2020-01'];
        self::assertCount(12, $initial);
        self::assertSame($initial, $stats->monthly($all, false, [49], true)['signals'][49]['2020-01']);
    }

    private function compute(array $rows): array
    {
        return (new BallStatistics())->compute($rows, false);
    }

    private function month(string $game, string $month, int $draws, array $counts): array
    {
        $rows = [];
        foreach ($counts as $ball => $count) {
            $rows[] = ['source' => $game, 'month' => $month, 'ball' => $ball, 'count' => $count, 'draws' => $draws * $count / array_sum($counts)];
        }

        return $rows;
    }
}
