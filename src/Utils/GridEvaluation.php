<?php

namespace App\Utils;

/** Measurements on the whole selection, keeping main and bonus hits on the same line. */
final class GridEvaluation
{
    private int $tested = 0;
    private int $total = 0;
    private int $best = 0;
    private int $bonus = 0;
    private int $withBonus = 0;
    private array $histogram = [];

    public function record(array $grids, array $balls, array $bonus): void
    {
        $best = self::compare($grids, $balls, $bonus);
        $this->tested++;
        $this->total += $best['total'];
        $this->best += $best['hits'];
        $this->histogram[$best['hits']] = ($this->histogram[$best['hits']] ?? 0) + 1;
        if ($bonus && $grids[0]['bonus']) {
            $this->withBonus++;
            $this->bonus += $best['bonus'];
        }
    }

    /** Break ties on main hits by bonus hits, then by the original grid order. */
    public static function compare(array $grids, array $balls, array $bonus): array
    {
        $drawn = array_flip($balls);
        $extras = array_flip($bonus);
        $total = 0;
        $best = ['index' => 0, 'hits' => -1, 'bonus' => 0];
        foreach ($grids as $i => $grid) {
            $hits = $extra = 0;
            foreach ($grid['numbers'] as $ball) {
                $hits += isset($drawn[$ball]) ? 1 : 0;
            }
            $total += $hits;
            foreach ($grid['bonus'] as $ball) {
                $extra += isset($extras[$ball]) ? 1 : 0;
            }
            if ($hits > $best['hits'] || ($hits === $best['hits'] && $extra > $best['bonus'])) {
                $best = ['index' => $i + 1, 'hits' => $hits, 'bonus' => $extra];
            }
        }

        return $best + ['total' => $total];
    }

    public function summary(int $range, int $pick, int $drawn, int $number): array
    {
        if (!$this->tested) {
            return [];
        }
        ksort($this->histogram);

        return [
            'tested' => $this->tested,
            'mean' => $this->total / ($number * $this->tested),
            'best' => $this->best / $this->tested,
            'reference' => $this->reference($range, $pick, $drawn, $number),
            'histogram' => $this->histogram,
            'bonus' => $this->withBonus ? $this->bonus / $this->withBonus : null,
            'with_bonus' => $this->withBonus,
        ];
    }

    /**
     * Control for the coverage design itself. Uniform draws against fixed positions have
     * the same distribution as uniform permutations of the ranking against a fixed draw.
     * Sample without replacement with a private deterministic byte stream (no global RNG).
     */
    public static function control(array $design, int $range, int $drawn, int $trials = 200000): array
    {
        $holders = array_fill(0, $range, []);
        foreach ($design as $index => $positions) {
            foreach ($positions as $position) {
                $holders[$position][] = $index;
            }
        }
        $empty = array_fill(0, count($design), 0);
        $pool = range(0, $range - 1);
        $sum = $squares = $counter = 0;
        $stream = [];
        for ($trial = 0; $trial < $trials; $trial++) {
            $hits = $empty;
            $remaining = $range;
            for ($i = 0; $i < $drawn; $i++) {
                do {
                    if (!$stream) {
                        $stream = unpack('v*', hash('sha256', 'grids-'.($counter++), true));
                    }
                    $value = array_pop($stream);
                } while ($value >= 65536 - 65536 % $remaining);
                $index = $value % $remaining;
                $position = $pool[$index];
                $pool[$index] = $pool[--$remaining];
                $pool[$remaining] = $position;
                foreach ($holders[$position] as $grid) {
                    $hits[$grid]++;
                }
            }
            $best = max($hits);
            $sum += $best;
            $squares += $best * $best;
        }

        return [
            'trials' => $trials,
            'mean' => $sum / $trials,
            'variance' => ($squares - $sum ** 2 / $trials) / ($trials - 1),
        ];
    }

    /** E[max hits] = sum P(max >= k), sampling distinct main grids without replacement. */
    private function reference(int $range, int $pick, int $drawn, int $number): float
    {
        $population = self::combinations($range, $pick);
        $below = $expected = 0;
        for ($k = 1; $k <= min($pick, $drawn); $k++) {
            $below += self::combinations($drawn, $k - 1) * self::combinations($range - $drawn, $pick - $k + 1);
            $probability = 1.0;
            for ($i = 0; $i < $number; $i++) {
                $probability *= max(0, $below - $i) / ($population - $i);
            }
            $expected += 1 - $probability;
        }

        return $expected;
    }

    public static function combinations(int $size, int $pick): int
    {
        if ($pick > $size) {
            return 0;
        }
        $result = 1;
        for ($i = 1; $i <= $pick; $i++) {
            $result = intdiv($result * ($size - $pick + $i), $i);
        }

        return $result;
    }
}
