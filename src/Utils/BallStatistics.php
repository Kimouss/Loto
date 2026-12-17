<?php

namespace App\Utils;

/**
 * Compares how often each number was drawn with what fair draws would give.
 *
 * Each draw weighs what it can teach: a number is only expected in the games, and at the times, where it can be drawn.
 */
class BallStatistics
{
    /**
     * A number expected that many times in a row without showing up was not in the game: the risk of being wrong is e^-15.
     */
    private const IMPOSSIBLE_ABSENCE = 15;

    /**
     * @param iterable<array{source: string, month: string, ball: int, count: int, draws: float}> $rows  see monthly()
     * @param int                                                                                 $limit highest number kept
     *
     * @return array<int, array{count: int, expected: float, deviation: float, score: float}> see summarize()
     */
    public function compute(iterable $rows, bool $withDigitGames, int $limit = PHP_INT_MAX): array
    {
        return $this->summarize($this->monthly($rows, $withDigitGames, [$limit])['limits'][$limit]);
    }

    /**
     * Brings the draws back to the numbers from 1 to each limit: higher numbers are ignored, as if they had not been drawn.
     * The remaining ones are still fairly drawn among the numbers up to the limit, which renumbering would not be.
     *
     * @param iterable<array{source: string, month: string, ball: int, count: int, draws: float}> $rows   sorted by source, then month;
     *                                                                                                   the draws of a month are the sum over its balls
     * @param list<int>                                                                           $limits
     *
     * @return array{draws: int, limits: array<int, array<string, array<int, array{int, float, float}>>>} by limit, month and number:
     *                                                                                                  count, expected count and variance
     */
    public function monthly(iterable $rows, bool $withDigitGames, array $limits): array
    {
        $result = array_fill_keys($limits, []);
        $draws = 0.0;
        $source = null;
        $months = [];
        $addSource = function () use (&$result, &$draws, &$months, $withDigitGames): void {
            $balls = [];
            foreach ($months as $month) {
                $balls += $month['counts'];
            }
            $isDigitGame = $balls !== [] && max(array_keys($balls)) <= 9;
            if ($balls === [] || ($isDigitGame && !$withDigitGames)) {
                return;
            }
            $draws += array_sum(array_column($months, 'draws'));
            foreach ($result as $limit => &$totals) {
                $this->addSource($totals, $months, $limit, $isDigitGame);
            }
        };
        foreach ($rows as $row) {
            if ($row['source'] !== $source) {
                $addSource();
                $source = $row['source'];
                $months = [];
            }
            $months[$row['month']]['counts'][(int) $row['ball']] = (int) $row['count'];
            $months[$row['month']]['draws'] = ($months[$row['month']]['draws'] ?? 0) + (float) $row['draws'];
        }
        $addSource();
        foreach ($result as &$totals) {
            ksort($totals, SORT_STRING);
        }

        return ['draws' => (int) round($draws), 'limits' => $result];
    }

    /**
     * @param array<string, array<int, array{int, float, float}>> $months
     *
     * @return array<int, array{count: int, expected: float, deviation: float, score: float}> by number;
     *                                                                                       deviation in percent, score in standard deviations
     */
    public function summarize(array $months): array
    {
        $totals = [];
        foreach ($months as $balls) {
            foreach ($balls as $ball => [$count, $expected, $variance]) {
                $totals[$ball] ??= [0, 0.0, 0.0];
                $totals[$ball][0] += $count;
                $totals[$ball][1] += $expected;
                $totals[$ball][2] += $variance;
            }
        }
        ksort($totals);

        return array_map(static fn (array $total): array => [
            'count' => $total[0],
            'expected' => $total[1],
            'deviation' => 100 * ($total[0] - $total[1]) / $total[1],
            'score' => $total[2] > 1e-9 ? ($total[0] - $total[1]) / sqrt($total[2]) : 0.0,
        ], $totals);
    }

    private function addSource(array &$totals, array $months, int $limit, bool $isDigitGame): void
    {
        $balls = [];
        foreach ($months as $name => $month) {
            $months[$name]['counts'] = array_filter($month['counts'], static fn (int $ball) => $ball <= $limit, ARRAY_FILTER_USE_KEY);
            $balls += $months[$name]['counts'];
        }

        $inPlay = [];
        foreach (array_keys($balls) as $ball) {
            foreach ($this->monthsInPlay($months, $ball, count($balls)) as $month) {
                $inPlay[$month][] = $ball;
            }
        }

        foreach ($months as $name => $month) {
            if ($month['counts'] === []) {
                continue;
            }
            $expected = array_sum($month['counts']) / count($inPlay[$name]);
            // A ball leaves the drum once drawn, a digit can come again.
            $chance = $isDigitGame ? 1 / count($inPlay[$name]) : min(1, $expected / $month['draws']);
            foreach ($inPlay[$name] as $ball) {
                $total = &$totals[$name][$ball];
                $total ??= [0, 0.0, 0.0];
                $total[0] += $month['counts'][$ball] ?? 0;
                $total[1] += $expected;
                $total[2] += $expected * (1 - $chance);
                unset($total);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function monthsInPlay(array $months, int $ball, int $numberOfBalls): array
    {
        $inPlay = [];
        $absence = [];
        $missed = 0.0;
        foreach ($months as $name => $month) {
            if (!isset($month['counts'][$ball])) {
                $absence[] = $name;
                $missed += array_sum($month['counts']) / $numberOfBalls;
                continue;
            }
            if ($missed <= self::IMPOSSIBLE_ABSENCE) {
                array_push($inPlay, ...$absence);
            }
            $inPlay[] = $name;
            $absence = [];
            $missed = 0.0;
        }
        if ($missed <= self::IMPOSSIBLE_ABSENCE) {
            array_push($inPlay, ...$absence);
        }

        return $inPlay;
    }
}
