<?php

namespace App\Utils;

/** Mutable state for one pool under one set of rules. Never shared across games or bonuses. */
final class ForecastModel
{
    private const WINDOWS = [10 => 'last10', 30 => 'last30', 50 => 'last50', 100 => 'recent', 250 => 'last250', 500 => 'last500'];
    private const DECAY = 0.995;

    private int $seen = 0;
    private array $counts;
    private array $lastSeen;
    private array $windows;
    private array $ring = [];
    private array $previous = [];
    private array $followers;
    private array $pairs;
    private array $strength = [];
    private array $hits = [];
    private int $tested = 0;
    private float $expected = 0.0;
    private float $variance = 0.0;
    private array $weights = [];

    public function __construct(private readonly int $range, private readonly int $pick)
    {
        if ($pick < 1 || $pick > $range) {
            throw new \InvalidArgumentException('Invalid pick size');
        }
        $this->counts = $this->lastSeen = array_fill(1, $range, 0);
        $this->windows = array_fill_keys(array_keys(self::WINDOWS), $this->counts);
        $this->followers = $this->pairs = array_fill(1, $range, $this->counts);
    }

    /** @return array<string, list<int>> full ranking of each method */
    public function rank(?array $world): array
    {
        $signals = ['frequency' => $this->counts];
        foreach (self::WINDOWS as $width => $name) {
            // Do not count the same all-history signal multiple times during warm-up.
            if ($this->seen > $width) {
                $signals[$name] = $this->windows[$width];
            }
        }
        if ($this->seen > 0) {
            $overdue = $following = $pairs = [];
            for ($ball = 1; $ball <= $this->range; $ball++) {
                $overdue[$ball] = $this->seen - $this->lastSeen[$ball];
                $next = $together = 0;
                foreach ($this->previous as $before) {
                    $next += $this->followers[$before][$ball];
                    if ($before !== $ball) {
                        $together += $this->pairs[$before][$ball];
                    }
                }
                $following[$ball] = $next;
                if ($this->pick > 1) {
                    // Centre co-occurrence on the conditional expectation given the ball's own count.
                    $others = count($this->previous) - (int) in_array($ball, $this->previous, true);
                    $pairs[$ball] = $together - $this->counts[$ball] * $others * (count($this->previous) - 1) / ($this->range - 1);
                }
            }
            $signals['overdue'] = $overdue;
            $signals['following'] = $following;
            if ($pairs) {
                $signals['pairs'] = $pairs;
            }
        }
        if ($world !== null) {
            $signals['world'] = $world;
        }

        // Standardise across the current pool, clip outliers and share one prior across nested windows.
        $combined = array_fill(1, $this->range, 0.0);
        $this->weights = [];
        $windowCount = count(array_intersect(array_values(self::WINDOWS), array_keys($signals)));
        $rankings = [];
        foreach ($signals as $name => $values) {
            $mean = array_sum($values) / $this->range;
            $sum = 0.0;
            foreach ($values as $value) {
                $sum += ($value - $mean) ** 2;
            }
            $prior = in_array($name, self::WINDOWS, true) ? 1 / $windowCount : 1;
            $weight = $sum > 1e-12 ? $prior * exp(max(-1.5, min(1.5, $this->strength[$name] ?? 0))) : 0;
            $this->weights[$name] = $weight;
            if ($weight > 0) {
                $scale = sqrt($this->range / $sum);
                foreach ($values as $ball => $value) {
                    $combined[$ball] += $weight * max(-3.0, min(3.0, ($value - $mean) * $scale));
                }
            }
            arsort($values);
            $rankings[$name] = array_keys($values);
        }
        $total = array_sum($this->weights);
        foreach ($this->weights as &$weight) {
            $weight /= $total ?: 1;
        }
        arsort($combined);
        $rankings['combined'] = array_keys($combined);

        return $rankings;
    }

    /** Score frozen rankings first. Only the next prediction can use this evidence. */
    public function evaluate(array $rankings, array $balls): void
    {
        $p = count($balls) / $this->range;
        $expected = $this->pick * $p;
        $variance = $expected * (1 - $p) * ($this->range - $this->pick) / max(1, $this->range - 1);
        $this->expected += $expected;
        $this->variance += $variance;
        $this->tested++;
        $drawn = array_flip($balls);
        foreach ($rankings as $name => $ranking) {
            $hits = 0;
            for ($i = 0; $i < $this->pick; $i++) {
                $hits += isset($drawn[$ranking[$i]]) ? 1 : 0;
            }
            $this->hits[$name] ??= ['total' => 0, 'start' => $this->tested - 1, 'mean' => $this->expected - $expected, 'variance' => $this->variance - $variance];
            $this->hits[$name]['total'] += $hits;
            if ($variance > 0 && $name !== 'combined') {
                // Discounted excess hits, scaled by the long-run SD of an exponentially weighted sum.
                $this->strength[$name] = self::DECAY * ($this->strength[$name] ?? 0)
                    + 0.5 * sqrt((1 - self::DECAY ** 2) / $variance) * ($hits - $expected);
            }
        }
    }

    public function learn(array $balls): void
    {
        foreach ($this->previous as $before) {
            foreach ($balls as $ball) {
                $this->followers[$before][$ball]++;
            }
        }
        foreach ($balls as $ball) {
            $this->counts[$ball]++;
            $this->lastSeen[$ball] = $this->seen + 1;
            foreach ($balls as $other) {
                $this->pairs[$ball][$other]++;
            }
        }
        foreach ($this->windows as $width => &$window) {
            if ($this->seen >= $width) {
                foreach ($this->ring[($this->seen - $width) % 500] as $ball) {
                    $window[$ball]--;
                }
            }
            foreach ($balls as $ball) {
                $window[$ball]++;
            }
        }
        $this->ring[$this->seen % 500] = $this->previous = $balls;
        $this->seen++;
    }

    public function summary(): array
    {
        $methods = [];
        foreach ($this->hits as $name => $record) {
            $tested = $this->tested - $record['start'];
            $expected = $this->expected - $record['mean'];
            $variance = $this->variance - $record['variance'];
            $methods[$name] = [
                'tested' => $tested,
                'hits' => $record['total'] / $tested,
                'chance' => $expected / $tested,
                'score' => $variance > 0 ? ($record['total'] - $expected) / sqrt($variance) : 0.0,
                'weight' => $this->weights[$name] ?? 0,
            ];
        }

        return $methods;
    }
}
