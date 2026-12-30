<?php

namespace App\Utils;

/**
 * Learns from draws of every size and range, brought back to the numbers 1 to $limit.
 *
 * Each draw only tells about the numbers it could have drawn: a number is expected count/range times in a draw
 * whose numbers go up to range, and never in a draw that cannot hold it. Every signal compares what was drawn
 * with that expectation, so that the small games do not favour the small numbers.
 */
final class WorldModel
{
    public const METHODS = ['frequency', 'bayes', 'recent', 'overdue', 'following', 'learned'];
    private const FEATURES = ['frequency', 'bayes', 'recent', 'overdue', 'following'];
    /** Half-life of the recent signal, in draws. */
    private const HALF_LIFE = 5000;
    private const LEARNING_RATE = 0.02;
    private const CLIP = 3.0;

    private int $draws = 0;
    private array $count;
    private array $expected;
    private array $variance;
    private array $recentCount;
    private array $recentExpected;
    private array $recentVariance;
    private float $scale = 1.0;
    private readonly float $decay;
    private array $lastExpected;
    /** @var array<int, array<int, int>> how many times b followed a, in the same game */
    private array $followers;
    /** @var array<int, array<int, float>> by previous number and range of the next draw */
    private array $followersExpected;
    private array $followersVariance;
    /** @var array<string, list<int>> last draw of each game */
    private array $previous = [];
    private array $weights;
    private array $squares;
    private array $records = [];

    public function __construct(private readonly int $limit, private readonly int $pick)
    {
        $this->count = $this->recentCount = array_fill(1, $limit, 0.0);
        $this->expected = $this->variance = $this->recentExpected = $this->recentVariance = $this->lastExpected = $this->count;
        $this->followers = array_fill(1, $limit, array_fill(1, $limit, 0));
        $this->followersExpected = $this->followersVariance = array_fill(1, $limit, array_fill(1, $limit, 0.0));
        $this->weights = array_fill_keys(self::FEATURES, 0.0);
        $this->squares = array_fill_keys(self::FEATURES, 1e-8);
        $this->decay = 2 ** (-1 / self::HALF_LIFE);
    }

    /**
     * @param list<int> $balls numbers drawn, all from 1 to $range
     */
    public function learn(string $source, array $balls, int $range): void
    {
        $drawn = count($balls);
        if ($drawn === 0 || $range < 1) {
            return;
        }
        $chance = $drawn / $range;
        $spread = $chance * (1 - $chance);

        $this->scale /= $this->decay;
        if ($this->scale > 1e100) {
            $this->rescale();
        }
        for ($ball = 1; $ball <= $range; $ball++) {
            $this->expected[$ball] += $chance;
            $this->variance[$ball] += $spread;
            $this->recentExpected[$ball] += $this->scale * $chance;
            $this->recentVariance[$ball] += $this->scale * $this->scale * $spread;
        }
        foreach ($this->previous[$source] ?? [] as $before) {
            $this->followersExpected[$before][$range] += $chance;
            $this->followersVariance[$before][$range] += $spread;
            foreach ($balls as $ball) {
                $this->followers[$before][$ball]++;
            }
        }
        foreach ($balls as $ball) {
            $this->count[$ball]++;
            $this->recentCount[$ball] += $this->scale;
            $this->lastExpected[$ball] = $this->expected[$ball];
        }
        $this->previous[$source] = $balls;
        $this->draws++;
    }

    /**
     * Ranks every number before the draw is known, scores each method, then lets the learned model improve.
     *
     * @param list<int> $balls numbers drawn, all from 1 to $limit
     */
    public function evaluate(string $source, array $balls, string $category): void
    {
        $drawn = count($balls);
        $prediction = $this->predict($source, $drawn);
        $chance = $drawn / $this->limit;
        $isDrawn = array_flip($balls);

        $record = &$this->records[$category];
        $record ??= ['tested' => 0, 'expected' => 0.0, 'variance' => 0.0, 'hits' => array_fill_keys(self::METHODS, 0), 'loss' => 0.0, 'chance_loss' => 0.0];
        $record['tested']++;
        $record['expected'] += $this->pick * $chance;
        $record['variance'] += $this->pick * $chance * (1 - $chance) * ($this->limit - $this->pick) / ($this->limit - 1);
        foreach ($prediction['rankings'] as $method => $ranking) {
            for ($i = 0; $i < $this->pick; $i++) {
                $record['hits'][$method] += isset($isDrawn[$ranking[$i]]) ? 1 : 0;
            }
        }

        // Log-loss of the probabilities, against the same with every number at its fair chance.
        $gradient = array_fill_keys(self::FEATURES, 0.0);
        foreach ($prediction['raw'] as $ball => $probability) {
            $outcome = isset($isDrawn[$ball]) ? 1 : 0;
            $record['loss'] -= log($outcome ? $probability : 1 - $probability);
            $record['chance_loss'] -= log($outcome ? $chance : 1 - $chance);
            foreach (self::FEATURES as $feature) {
                $gradient[$feature] += ($outcome - $probability) * $prediction['features'][$ball][$feature];
            }
        }
        // AdaGrad: each weight moves less as evidence accumulates, and stays near 0 if the signal is noise.
        foreach (self::FEATURES as $feature) {
            $this->squares[$feature] += $gradient[$feature] ** 2;
            $this->weights[$feature] += self::LEARNING_RATE * $gradient[$feature] / sqrt($this->squares[$feature]);
        }
    }

    /**
     * @return array{ranking: list<int>, rankings: array<string, list<int>>, probabilities: array<int, float>, raw: array<int, float>, features: array<int, array<string, float>>}
     */
    public function predict(string $source, int $drawn): array
    {
        $statistics = $this->numbers();
        $following = $this->following($this->previous[$source] ?? []);
        $values = [];
        foreach ($statistics as $ball => $number) {
            $values['frequency'][$ball] = $number['score'];
            $values['bayes'][$ball] = log($number['bayes']);
            $values['recent'][$ball] = $number['recent'];
            // Appearances expected since the number was last drawn: about 1 on average, whatever the game.
            $values['overdue'][$ball] = $this->expected[$ball] - $this->lastExpected[$ball] - 1;
            $values['following'][$ball] = $following[$ball];
        }

        $features = array_fill(1, $this->limit, []);
        foreach (self::FEATURES as $feature) {
            $mean = array_sum($values[$feature]) / $this->limit;
            $deviation = sqrt(array_sum(array_map(static fn (float $v) => ($v - $mean) ** 2, $values[$feature])) / $this->limit);
            foreach ($values[$feature] as $ball => $value) {
                $features[$ball][$feature] = $deviation > 1e-12 ? max(-self::CLIP, min(self::CLIP, ($value - $mean) / $deviation)) : 0.0;
            }
        }

        $chance = $drawn / $this->limit;
        $offset = log($chance / (1 - $chance));
        $raw = $learned = [];
        foreach ($features as $ball => $feature) {
            $learned[$ball] = 0.0;
            foreach (self::FEATURES as $name) {
                $learned[$ball] += $this->weights[$name] * $feature[$name];
            }
            $raw[$ball] = min(1 - 1e-9, max(1e-9, 1 / (1 + exp(-$offset - $learned[$ball]))));
        }
        $values['learned'] = $learned;

        $rankings = [];
        foreach (self::METHODS as $method) {
            $order = $values[$method];
            // Ties: the smaller number first, so that the ranking never depends on the order of the data.
            uksort($order, static fn (int $a, int $b) => $order[$b] <=> $order[$a] ?: $a <=> $b);
            $rankings[$method] = array_keys($order);
        }
        $total = array_sum($raw);

        return [
            'ranking' => $rankings['learned'],
            'rankings' => $rankings,
            'probabilities' => array_map(static fn (float $p) => $p * $drawn / $total, $raw),
            'raw' => $raw,
            'features' => $features,
        ];
    }

    /**
     * @return array{numbers: array<int, array<string, float>>, chi2: array{statistic: float, freedom: int, p: float}, prior: ?float, draws: int}
     */
    public function statistics(): array
    {
        $numbers = $this->numbers($prior);
        $statistic = 0.0;
        $freedom = -1;
        foreach ($numbers as $number) {
            if ($number['expected'] > 0) {
                $statistic += $number['score'] ** 2;
                $freedom++;
            }
        }

        return [
            'numbers' => $numbers,
            'chi2' => ['statistic' => $statistic, 'freedom' => max(1, $freedom), 'p' => self::chiSquareTail($statistic, max(1, $freedom))],
            'prior' => $prior,
            'draws' => $this->draws,
        ];
    }

    /**
     * @return array<string, array{tested: int, methods: array<string, array{hits: float, chance: float, score: float}>, information_gain: float}>
     */
    public function summary(): array
    {
        $summary = [];
        foreach ($this->records as $category => $record) {
            $methods = [];
            foreach ($record['hits'] as $method => $hits) {
                $methods[$method] = [
                    'hits' => $hits / $record['tested'],
                    'chance' => $record['expected'] / $record['tested'],
                    'score' => $record['variance'] > 0 ? ($hits - $record['expected']) / sqrt($record['variance']) : 0.0,
                ];
            }
            $summary[$category] = [
                'tested' => $record['tested'],
                'methods' => $methods,
                // In percent: how much better than chance the probabilities were. Negative: worse.
                'information_gain' => 100 * ($record['chance_loss'] - $record['loss']) / $record['chance_loss'],
            ];
        }

        return $summary;
    }

    /** @return array<string, float> */
    public function weights(): array
    {
        return $this->weights;
    }

    /**
     * Empirical Bayes: the spread of the true chances between numbers is measured on the data itself
     * (gamma-Poisson model). Without a real spread, every number keeps its fair chance.
     *
     * @return array<int, array{count: int, expected: float, deviation: float, score: float, recent: float, bayes: float}>
     */
    private function numbers(?float &$prior = null): array
    {
        $spread = 0.0;
        $known = 0;
        foreach ($this->expected as $ball => $expected) {
            if ($expected > 0) {
                $spread += (($this->count[$ball] - $expected) / $expected) ** 2 - $this->variance[$ball] / $expected ** 2;
                $known++;
            }
        }
        $spread = $known ? $spread / $known : 0.0;
        // Prior strength, in expected appearances: infinite when the numbers do not differ more than chance allows.
        $prior = $spread > 0 ? 1 / $spread : null;

        $numbers = [];
        foreach ($this->expected as $ball => $expected) {
            $count = $this->count[$ball];
            $numbers[$ball] = [
                'count' => (int) $count,
                'expected' => $expected,
                'deviation' => $expected > 0 ? 100 * ($count - $expected) / $expected : 0.0,
                'score' => $this->variance[$ball] > 0 ? ($count - $expected) / sqrt($this->variance[$ball]) : 0.0,
                'recent' => $this->recentVariance[$ball] > 0 ? ($this->recentCount[$ball] - $this->recentExpected[$ball]) / sqrt($this->recentVariance[$ball]) : 0.0,
                'bayes' => $prior === null ? 1.0 : ($prior + $count) / ($prior + $expected),
            ];
        }

        return $numbers;
    }

    /**
     * @param list<int> $previous last draw of the game
     *
     * @return array<int, float> in standard deviations
     */
    private function following(array $previous): array
    {
        $difference = $spread = array_fill(1, $this->limit, 0.0);
        foreach ($previous as $before) {
            // A transition to a draw of range r can bring any number up to r.
            $expected = $variance = 0.0;
            for ($ball = $this->limit; $ball >= 1; $ball--) {
                $expected += $this->followersExpected[$before][$ball];
                $variance += $this->followersVariance[$before][$ball];
                $difference[$ball] += $this->followers[$before][$ball] - $expected;
                $spread[$ball] += $variance;
            }
        }

        $scores = [];
        foreach ($difference as $ball => $value) {
            $scores[$ball] = $spread[$ball] > 0 ? $value / sqrt($spread[$ball]) : 0.0;
        }

        return $scores;
    }

    private function rescale(): void
    {
        foreach ($this->recentCount as $ball => $count) {
            $this->recentCount[$ball] = $count / $this->scale;
            $this->recentExpected[$ball] /= $this->scale;
            $this->recentVariance[$ball] /= $this->scale ** 2;
        }
        $this->scale = 1.0;
    }

    /**
     * Upper tail of the chi-square law, by the Wilson-Hilferty approximation (precise to about 1e-3 from 10 degrees of freedom).
     */
    public static function chiSquareTail(float $statistic, int $freedom): float
    {
        $variance = 2 / (9 * $freedom);
        $z = ((($statistic / $freedom) ** (1 / 3)) - (1 - $variance)) / sqrt($variance);

        return 0.5 * self::complementaryError($z / M_SQRT2);
    }

    /** Abramowitz and Stegun 7.1.26, error below 1.5e-7. */
    private static function complementaryError(float $x): float
    {
        $sign = $x < 0 ? -1 : 1;
        $x = abs($x);
        $t = 1 / (1 + 0.3275911 * $x);
        $y = $t * (0.254829592 + $t * (-0.284496736 + $t * (1.421413741 + $t * (-1.453152027 + $t * 1.061405429)))) * exp(-$x * $x);

        return $sign > 0 ? $y : 2 - $y;
    }
}
