<?php

namespace App\Tests\Utils;

use App\Utils\GridPicker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GridPickerTest extends TestCase
{
    #[DataProvider('games')]
    public function testGridsShareAtMostHalfOfTheirNumbers(int $size, int $range): void
    {
        $grids = (new GridPicker())->pick(range(1, $range), $size, 10);

        self::assertCount(10, $grids);
        foreach ($grids as $index => $grid) {
            self::assertCount($size, array_unique($grid));
            foreach (array_slice($grids, $index + 1) as $other) {
                self::assertLessThanOrEqual(intdiv($size, 2), count(array_intersect($grid, $other)));
            }
        }
    }

    public static function games(): iterable
    {
        yield 'Loto' => [5, 49];
        yield 'EuroMillions' => [5, 50];
        yield 'EuroMillions stars' => [2, 12];
        yield 'EuroDreams' => [6, 40];
        yield 'Keno' => [10, 56];
        yield 'Amigo' => [7, 28];
    }

    public function testFirstGridHoldsTheBestNumbersInAscendingOrder(): void
    {
        self::assertSame([3, 7, 9], (new GridPicker())->pick([9, 3, 7, 1, 2, 4, 5, 6, 8], 3, 2)[0]);
    }

    public function testBetterNumbersComeBackMoreOften(): void
    {
        $uses = array_count_values(array_merge(...(new GridPicker())->pick(range(1, 49), 5, 10)));

        self::assertGreaterThan($uses[20] ?? 0, $uses[1]);
        self::assertArrayNotHasKey(49, $uses);
    }

    public function testSingleNumbersAreAllPlayedBeforeBeingRepeated(): void
    {
        $grids = array_merge(...(new GridPicker())->pick([4, 2, 5, 1, 3], 1, 10));

        self::assertSame([4, 2, 5, 1, 3], array_slice($grids, 0, 5));
        self::assertCount(10, $grids);
    }

    public function testGridsStayDifferentWhenTheRangeIsTooSmallToShareOnlyHalf(): void
    {
        // Crescendo: 10 numbers out of 25.
        $grids = (new GridPicker())->pick(range(1, 25), 10, 10);

        self::assertCount(10, array_unique(array_map(static fn (array $grid) => implode('-', $grid), $grids)));
    }
}
