<?php

namespace App\Utils;

/**
 * Forecasts a classic loto (5 numbers out of 49 and 1 out of 10) from the draws of the whole world.
 *
 * The draws are read in chronological order. Before each draw of the target, and of one in $stride other draws
 * holding every number, the model ranks the numbers knowing only the past: that is how it is judged.
 */
class WorldForecastEngine
{
    public const SOURCES = ['france/loto', 'france/superloto', 'france/grandloto', 'france/lotonoel'];
    private const LIMIT = 49;
    private const PICK = 5;
    private const BONUS_LIMIT = 10;
    private const BONUS_PICK = 1;
    private const GRIDS = 10;
    private const WARM_UP = 1000;

    public function __construct(
        private readonly GridPicker $picker = new GridPicker(),
        private readonly int $stride = 25,
    ) {
    }

    /**
     * @param iterable<array{date: string, slot: string, source: string, balls: list<int>, top: int, bonus: list<int>, bonus_top: ?int}> $rows
     *        in chronological order; top: highest number of the game that year
     */
    public function run(iterable $rows): array
    {
        $numbers = new WorldModel(self::LIMIT, self::PICK);
        $bonus = new WorldModel(self::BONUS_LIMIT, self::BONUS_PICK);
        $target = array_flip(self::SOURCES);
        $draws = $learned = $bonusLearned = $counter = $bonusCounter = 0;
        $last = $lastTarget = null;
        $sources = [];

        foreach ($rows as $row) {
            $draws++;
            $last = $row['date'];
            $sources[$row['source']] = true;
            $isTarget = isset($target[$row['source']]);
            if ($isTarget) {
                $lastTarget = ['period' => $row['date'], 'slot' => $row['slot']];
            }

            [$balls, $range] = $this->bringBack($row['balls'], $row['top'], self::LIMIT);
            if ($balls) {
                if ($range === self::LIMIT && $learned >= self::WARM_UP && ($isTarget || ++$counter % $this->stride === 0)) {
                    $numbers->evaluate($row['source'], $balls, $isTarget ? 'loto' : 'world');
                }
                $numbers->learn($row['source'], $balls, $range);
                $learned++;
            }

            [$extra, $bonusRange] = $this->bringBack($row['bonus'], $row['bonus_top'] ?? 0, self::BONUS_LIMIT);
            if ($extra) {
                if ($bonusRange === self::BONUS_LIMIT && $bonusLearned >= self::WARM_UP) {
                    $bonus->evaluate($row['source'], $extra, $isTarget ? 'loto' : 'world');
                }
                $bonus->learn($row['source'], $extra, $bonusRange);
                $bonusLearned++;
            }
        }

        $main = $numbers->predict(self::SOURCES[0], self::PICK);
        $extras = $bonus->predict(self::SOURCES[0], self::BONUS_PICK);
        $bonusGrids = $this->picker->pick($extras['ranking'], self::BONUS_PICK, self::GRIDS);
        $grids = [];
        foreach ($this->picker->pick($main['ranking'], self::PICK, self::GRIDS) as $i => $line) {
            $grids[] = ['numbers' => $line, 'bonus' => $bonusGrids[$i]];
        }

        return [
            'draws' => $draws,
            'games' => count($sources),
            'last' => $last,
            'target' => $lastTarget,
            'grids' => $grids,
            'coverage' => $this->picker->coverage(array_column($grids, 'numbers')),
            'odds' => GridEvaluation::combinations(self::LIMIT, self::PICK) * self::BONUS_LIMIT,
            'numbers' => $this->describe($numbers, $main, $learned),
            'bonus' => $this->describe($bonus, $extras, $bonusLearned),
        ];
    }

    /**
     * Keeps the numbers from 1 to $limit. Among them, a fair draw stays fair: none is favoured.
     *
     * @return array{list<int>, int} the numbers kept, and the highest one the draw could hold
     */
    private function bringBack(array $balls, int $top, int $limit): array
    {
        $kept = array_values(array_filter($balls, static fn (int $ball) => $ball >= 1 && $ball <= $limit));

        return [$kept, min($limit, $top)];
    }

    private function describe(WorldModel $model, array $prediction, int $draws): array
    {
        $statistics = $model->statistics();

        return [
            'draws' => $draws,
            'ranking' => $prediction['ranking'],
            'probabilities' => $prediction['probabilities'],
            'statistics' => $statistics['numbers'],
            'chi2' => $statistics['chi2'],
            'prior' => $statistics['prior'],
            'weights' => $model->weights(),
            'evaluation' => $model->summary(),
        ];
    }
}
