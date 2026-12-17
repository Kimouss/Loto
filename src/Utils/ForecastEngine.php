<?php

namespace App\Utils;

/** Chronological replay. Freeze the entire ticket before observing any part of a draw. */
class ForecastEngine
{
    private const WARM_UP = 100;
    private const GRIDS = 10;

    public function __construct(private readonly GridPicker $picker = new GridPicker())
    {
    }

    /**
     * @param iterable<array{date: string, balls: list<int>, slot?: string, bonus?: list<int>, second?: list<int>}> $draws
     * @param array<string,int> $eras maximum ball by first day
     * @param array|null $world causal month-end aggregates keyed by range
     * @param array{eras: array<string,int>, pick: int}|null $bonus
     */
    public function run(iterable $draws, array $eras, int $pick, ?array $world = null, ?array $bonus = null): array
    {
        $range = $bonusRange = $drawn = $count = $seen = $bonusSeen = 0;
        $last = $month = $bonusModel = $worldScores = null;
        $slot = '';
        $months = $totals = [];
        $pointer = 0;
        foreach ($draws as $row) {
            $date = $row['date'];
            if ($last !== null && $date < $last) {
                throw new \UnexpectedValueException('Draws must be chronological');
            }
            $last = $date;
            $slot = $row['slot'] ?? '';
            $balls = $row['balls'];
            $extra = $row['bonus'] ?? [];
            $second = $row['second'] ?? [];
            $current = $this->rangeAt($eras, $date);
            $this->validate($balls, $current, $date);
            if ($range !== $current || $drawn !== count($balls)) {
                $range = $current;
                $drawn = count($balls);
                $seen = $pointer = 0;
                $model = new ForecastModel($range, $pick);
                $mainResults = new GridEvaluation();
                $secondResults = new GridEvaluation();
                $month = null;
                $months = array_keys($world[$range] ?? []);
                $totals = array_fill(1, $range, [0, 0.0, 0.0]);
            }
            if ($bonus !== null) {
                $currentBonus = $this->rangeAt($bonus['eras'], $date);
                if ($currentBonus !== $bonusRange) {
                    $bonusSeen = 0;
                    $bonusRange = $currentBonus;
                    $bonusModel = new ForecastModel($bonusRange, $bonus['pick']);
                }
                if ($extra) {
                    $this->validate($extra, $bonusRange, $date, $bonus['pick']);
                }
            }
            if ($world !== null && $month !== substr($date, 0, 7)) {
                $month = substr($date, 0, 7);
                while (isset($months[$pointer]) && $months[$pointer] < $month) {
                    foreach ($world[$range][$months[$pointer++]] as $ball => [$c, $e, $v]) {
                        $totals[$ball][0] += $c;
                        $totals[$ball][1] += $e;
                        $totals[$ball][2] += $v;
                    }
                }
                $worldScores = array_map(static fn ($t) => $t[2] > 0 ? ($t[0] - $t[1]) / sqrt($t[2]) : 0, $totals);
            }

            if ($seen >= self::WARM_UP) {
                $main = $model->rank($worldScores);
                $extras = $bonusSeen ? $bonusModel->rank(null) : [];
                $grids = $this->grids($main['combined'], $pick, $extras['combined'] ?? [], $bonus['pick'] ?? 0);
                $mainResults->record($grids, $balls, $extra);
                $model->evaluate($main, $balls);
                if ($extra && $extras && $bonusSeen >= self::WARM_UP) {
                    $bonusModel->evaluate($extras, $extra);
                }
                if ($second) {
                    $this->validate($second, $range, $date, $drawn);
                    $secondResults->record($grids, $second, []);
                }
            }
            $model->learn($balls);
            if ($bonusModel && $extra) {
                $bonusModel->learn($extra);
                $bonusSeen++;
            }
            $seen++;
            $count++;
        }

        if (!$count) {
            return ['draws' => 0, 'ranking' => [], 'methods' => [], 'last' => null, 'grids' => []];
        }
        $ranking = $range === end($eras) ? $model->rank($worldScores)['combined'] : range(1, end($eras));
        $bonusRanking = $bonusSeen && $bonusRange === end($bonus['eras']) ? $bonusModel->rank(null)['combined'] : [];
        $grids = $this->grids($ranking, $pick, $bonusRanking, $bonus['pick'] ?? 0);

        return [
            'ranking' => $ranking, 'draws' => $count, 'current_draws' => $seen, 'last' => $last, 'slot' => $slot,
            'methods' => $model->summary(), 'bonus_methods' => $bonusModel?->summary() ?? [],
            'grids' => $grids, 'coverage' => $this->picker->coverage(array_column($grids, 'numbers')),
            'evaluation' => $mainResults->summary($range, $pick, $drawn, self::GRIDS),
            'second' => $secondResults->summary($range, $pick, $drawn, self::GRIDS),
        ];
    }

    private function grids(array $ranking, int $pick, array $bonusRanking, int $bonusPick): array
    {
        $extras = $bonusRanking ? $this->picker->pick($bonusRanking, $bonusPick, self::GRIDS) : [];
        $grids = [];
        foreach ($this->picker->pick($ranking, $pick, self::GRIDS) as $i => $numbers) {
            $grids[] = ['numbers' => $numbers, 'bonus' => $extras[$i] ?? []];
        }

        return $grids;
    }

    private function rangeAt(array $eras, string $date): int
    {
        $range = reset($eras);
        foreach ($eras as $start => $maximum) {
            if ($date < $start) {
                break;
            }
            $range = $maximum;
        }

        return $range;
    }

    private function validate(array $balls, int $range, string $date, ?int $size = null): void
    {
        if (!$balls || min($balls) < 1 || max($balls) > $range || count(array_flip($balls)) !== count($balls)
            || ($size !== null && count($balls) !== $size)) {
            throw new \UnexpectedValueException("Invalid draw on $date for range 1-$range");
        }
    }
}
