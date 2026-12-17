<?php

namespace App\Utils;

/**
 * Makes several different grids out of a ranking of numbers.
 *
 * The very best grids would only differ by one number: here a number gives way to others each time it is played.
 */
class GridPicker
{
    /**
     * @param list<int> $ranking numbers, the best first
     *
     * @return list<list<int>> the best grid first, each in ascending order; two grids share at most half of their numbers,
     *                         unless the game has too few numbers for that
     */
    public function pick(array $ranking, int $size, int $number): array
    {
        $grids = [];
        $uses = array_fill_keys($ranking, 0);
        while (count($grids) < $number) {
            $shared = intdiv($size, 2);
            do {
                $grid = $this->next($this->order($ranking, $uses, $size), $grids, $size, $shared++);
            } while (count($grid) < $size && $shared <= $size);

            foreach ($grid as $ball) {
                $uses[$ball]++;
            }
            sort($grid);
            $grids[] = $grid;
        }

        return $grids;
    }

    /**
     * Each time it is played, a number loses as many places as a grid holds numbers.
     *
     * @return list<int>
     */
    private function order(array $ranking, array $uses, int $size): array
    {
        $places = [];
        foreach ($ranking as $place => $ball) {
            $places[$ball] = $place + $uses[$ball] * $size;
        }
        asort($places);

        return array_keys($places);
    }

    /**
     * @param list<list<int>> $grids  grids already made
     * @param int             $shared how many numbers may be shared with each of them
     *
     * @return list<int> incomplete when it is impossible
     */
    private function next(array $order, array $grids, int $size, int $shared): array
    {
        $grid = [];
        $common = array_fill_keys(array_keys($grids), 0);
        foreach ($order as $ball) {
            $holders = array_keys(array_filter($grids, static fn (array $other) => in_array($ball, $other, true)));
            foreach ($holders as $holder) {
                if ($common[$holder] >= $shared) {
                    continue 2;
                }
            }
            foreach ($holders as $holder) {
                $common[$holder]++;
            }
            $grid[] = $ball;
            if (count($grid) === $size) {
                break;
            }
        }

        return $grid;
    }
}
