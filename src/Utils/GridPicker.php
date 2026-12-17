<?php

namespace App\Utils;

/** Build a design in rank space once, then apply it to each successive ranking. */
class GridPicker
{
    private array $designs = [];

    /** @return list<list<int>> */
    public function pick(array $ranking, int $size, int $number): array
    {
        $grids = [];
        foreach ($this->design(count($ranking), $size, $number) as $positions) {
            $grid = [];
            foreach ($positions as $position) {
                $grid[] = $ranking[$position];
            }
            sort($grid);
            $grids[] = $grid;
        }

        return $grids;
    }

    /** @return list<list<int>> zero-based positions */
    public function design(int $range, int $size, int $number): array
    {
        if ($size < 1 || $size > $range || $number < 1) {
            throw new \InvalidArgumentException('Invalid grid dimensions');
        }
        $key = "$range/$size/$number";
        if (isset($this->designs[$key])) {
            return $this->designs[$key];
        }

        $grids = [];
        $uses = array_fill(0, $range, 0);
        $pairs = [];
        while (count($grids) < $number) {
            if ($size === 1) {
                $grids[] = [count($grids) % $range];
                continue;
            }

            // Keep the first grid intact. Penalise repeated pairs more than individual reuse.
            for ($limit = intdiv($size, 2); $limit < $size; $limit++) {
                $grid = [];
                $available = $uses;
                while (count($grid) < $size) {
                    $best = null;
                    $minimum = INF;
                    foreach ($available as $rank => $times) {
                        $cost = $rank + $times * 0.8 * $range;
                        foreach ($grid as $other) {
                            $cost += ($pairs[$rank][$other] ?? 0) * $range;
                        }
                        if ($cost < $minimum) {
                            $best = $rank;
                            $minimum = $cost;
                        }
                    }
                    if ($best === null) {
                        break;
                    }
                    $grid[] = $best;
                    unset($available[$best]);
                    foreach ($grids as $previous) {
                        if (count(array_intersect($grid, $previous)) >= $limit) {
                            foreach ($previous as $rank) {
                                unset($available[$rank]);
                            }
                        }
                    }
                }
                if (count($grid) === $size) {
                    break;
                }
            }
            if (count($grid) !== $size) {
                throw new \LogicException('Cannot construct another distinct grid');
            }
            foreach ($grid as $rank) {
                $uses[$rank]++;
                foreach ($grid as $other) {
                    $pairs[$rank][$other] = ($pairs[$rank][$other] ?? 0) + 1;
                }
            }
            $grids[] = $grid;
        }

        return $this->designs[$key] = $grids;
    }

    /** @return array{numbers: int, pairs: int, overlap: int} */
    public function coverage(array $grids): array
    {
        $numbers = $pairs = [];
        $overlap = 0;
        foreach ($grids as $i => $grid) {
            foreach (array_slice($grids, 0, $i) as $previous) {
                $overlap = max($overlap, count(array_intersect($grid, $previous)));
            }
            foreach ($grid as $ball) {
                $numbers[$ball] = true;
                foreach ($grid as $other) {
                    if ($other > $ball) {
                        $pairs[$ball.'-'.$other] = true;
                    }
                }
            }
        }

        return ['numbers' => count($numbers), 'pairs' => count($pairs), 'overlap' => $overlap];
    }
}
