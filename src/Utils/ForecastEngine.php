<?php

namespace App\Utils;

/**
 * Ranks the numbers of a game with several methods, and replays each method on every past draw, knowing only what came before.
 *
 * Draws being independent, no method is supposed to do better than chance: the replay shows it.
 */
class ForecastEngine
{
    /** Draws seen before the replay starts. */
    private const WARM_UP = 100;
    private const RECENT_DRAWS = 100;

    /**
     * @param iterable<array{date: string, balls: list<int>}>                          $draws in chronological order
     * @param array<string, int>                                                       $eras  highest number, by first day
     * @param int                                                                      $pick  how many numbers to play
     * @param array<int, array<string, array<int, array{int, float, float}>>>|null $world see BallStatistics::monthly(), for the range of each era
     *
     * @return array{numbers: list<int>, draws: int, last: ?string, methods: array<string, array{tested: int, hits: float, chance: float, score: float}>}
     */
    public function run(iterable $draws, array $eras, int $pick, ?array $world = null): array
    {
        $size = max($eras);
        $zeros = array_fill(1, $size, 0);
        $eraDates = array_keys($eras);
        $era = 0;
        $range = $eras[$eraDates[0]];
        $number = 0;
        $date = null;

        $count = $expected = $variance = $recentCount = $recentExpected = $recentVariance = $absence = $zeros;
        $followers = $followersExpected = array_fill(1, $size, $zeros);
        $followersVariance = array_fill(1, $size, $zeros);
        $recent = [];
        $previous = [];

        $worldTotals = $worldScores = $worldPointers = $worldMonths = [];
        foreach ($world ?? [] as $limit => $months) {
            $worldTotals[$limit] = array_fill(1, $limit, [0, 0.0, 0.0]);
            $worldScores[$limit] = array_fill(1, $limit, 0.0);
            $worldMonths[$limit] = array_keys($months);
            $worldPointers[$limit] = 0;
        }
        $advanceWorld = static function (?string $before) use ($world, &$worldTotals, &$worldScores, &$worldPointers, $worldMonths): void {
            foreach ($worldTotals as $limit => $totals) {
                $pointer = $worldPointers[$limit];
                for (; isset($worldMonths[$limit][$pointer]) && ($before === null || strcmp($worldMonths[$limit][$pointer], $before) < 0); $pointer++) {
                    foreach ($world[$limit][$worldMonths[$limit][$pointer]] as $ball => [$c, $e, $v]) {
                        if ($ball > 0) {
                            $totals[$ball][0] += $c;
                            $totals[$ball][1] += $e;
                            $totals[$ball][2] += $v;
                        }
                    }
                }
                $worldPointers[$limit] = $pointer;
                $worldTotals[$limit] = $totals;
                foreach ($totals as $ball => [$c, $e, $v]) {
                    $worldScores[$limit][$ball] = $v > 1e-9 ? ($c - $e) / sqrt($v) : 0.0;
                }
            }
        };

        $rank = static function () use (
            &$range, &$previous, &$count, &$expected, &$variance, &$recentCount, &$recentExpected, &$recentVariance,
            &$absence, &$followers, &$followersExpected, &$followersVariance, &$worldScores, $world, $pick
        ): array {
            $scores = ['frequency' => [], 'recent' => [], 'overdue' => [], 'following' => []];
            if ($world !== null) {
                $scores['world'] = $worldScores[$range];
            }
            $combined = [];
            for ($ball = 1; $ball <= $range; $ball++) {
                $frequency = $variance[$ball] > 0 ? ($count[$ball] - $expected[$ball]) / sqrt($variance[$ball]) : 0.0;
                $latest = $recentVariance[$ball] > 1e-9 ? ($recentCount[$ball] - $recentExpected[$ball]) / sqrt($recentVariance[$ball]) : 0.0;
                // The absence, counted in expected appearances, has a mean and a standard deviation close to 1.
                $overdue = $absence[$ball] - 1;
                $difference = $spread = 0.0;
                foreach ($previous as $before) {
                    $difference += $followers[$before][$ball] - $followersExpected[$before][$ball];
                    $spread += $followersVariance[$before][$ball];
                }
                $following = $spread > 0 ? $difference / sqrt($spread) : 0.0;

                $scores['frequency'][$ball] = $frequency;
                $scores['recent'][$ball] = $latest;
                $scores['overdue'][$ball] = $overdue;
                $scores['following'][$ball] = $following;
                $combined[$ball] = $frequency + $latest + $overdue + $following + ($world !== null ? $scores['world'][$ball] : 0.0);
            }
            $scores['combined'] = $combined;

            foreach ($scores as $method => $values) {
                arsort($values);
                $scores[$method] = array_slice(array_keys($values), 0, $pick);
            }

            return $scores;
        };

        $hits = [];
        $tested = 0;
        $chance = $chanceVariance = 0.0;
        $month = null;
        foreach ($draws as ['date' => $date, 'balls' => $balls]) {
            while (isset($eraDates[$era + 1]) && strcmp($date, $eraDates[$era + 1]) >= 0) {
                $range = $eras[$eraDates[++$era]];
            }
            if (max($balls) > $range || min($balls) < 1) {
                throw new \UnexpectedValueException(sprintf('The draw of %s does not fit the range 1-%d', $date, $range));
            }
            $drawn = count($balls);

            if ($number >= self::WARM_UP) {
                // Months of the world are complete only once over.
                if ($world !== null && $month !== substr($date, 0, 7)) {
                    $month = substr($date, 0, 7);
                    $advanceWorld($month);
                }
                $isDrawn = array_flip($balls);
                foreach ($rank() as $method => $numbers) {
                    $hits[$method] ??= 0;
                    foreach ($numbers as $ball) {
                        $hits[$method] += isset($isDrawn[$ball]) ? 1 : 0;
                    }
                }
                $tested++;
                $chance += $pick * $drawn / $range;
                $chanceVariance += $pick * ($drawn / $range) * (1 - $drawn / $range) * ($range - $pick) / ($range - 1);
            }

            $probability = $drawn / $range;
            $spread = $probability * (1 - $probability);
            for ($ball = 1; $ball <= $range; $ball++) {
                $expected[$ball] += $probability;
                $variance[$ball] += $spread;
                $recentExpected[$ball] += $probability;
                $recentVariance[$ball] += $spread;
                $absence[$ball] += $probability;
            }
            foreach ($previous as $before) {
                for ($ball = 1; $ball <= $range; $ball++) {
                    $followersExpected[$before][$ball] += $probability;
                    $followersVariance[$before][$ball] += $spread;
                }
                foreach ($balls as $ball) {
                    $followers[$before][$ball]++;
                }
            }
            foreach ($balls as $ball) {
                $count[$ball]++;
                $recentCount[$ball]++;
                $absence[$ball] = 0;
            }
            $recent[$number] = [$balls, $range, $probability, $spread];
            if (isset($recent[$number - self::RECENT_DRAWS])) {
                [$oldBalls, $oldRange, $oldProbability, $oldSpread] = $recent[$number - self::RECENT_DRAWS];
                unset($recent[$number - self::RECENT_DRAWS]);
                for ($ball = 1; $ball <= $oldRange; $ball++) {
                    $recentExpected[$ball] -= $oldProbability;
                    $recentVariance[$ball] -= $oldSpread;
                }
                foreach ($oldBalls as $ball) {
                    $recentCount[$ball]--;
                }
            }
            $previous = $balls;
            $number++;
        }

        $range = $eras[end($eraDates)];
        $advanceWorld(null);
        $numbers = $rank()['combined'];
        sort($numbers);

        $methods = [];
        foreach ($hits as $method => $total) {
            $methods[$method] = [
                'tested' => $tested,
                'hits' => $total / $tested,
                'chance' => $chance / $tested,
                'score' => $chanceVariance > 0 ? ($total - $chance) / sqrt($chanceVariance) : 0.0,
            ];
        }

        return ['numbers' => $numbers, 'draws' => $number, 'last' => $date, 'methods' => $methods];
    }
}
