<?php

namespace App\Utils;

abstract class RowMapper
{
    private const RANKS = 10;
    private const PRIZE_COLUMN = '/^(nombre_de_gagnant_au|rapport_du)_rang(\d+)(_Euro_Millions|_Euro_Dreams)?(_en_europe)?$/';

    /**
     * @return list<int>
     */
    protected function numbers(array $row, string $pattern): array
    {
        $numbers = [];
        foreach ($row as $name => $value) {
            if ($value !== '' && preg_match($pattern, $name)) {
                $numbers[] = (int) $value;
            }
        }

        return $numbers;
    }

    /**
     * @param list<int> $balls
     *
     * @return array<string, int|null>
     */
    protected function firstBalls(array $balls): array
    {
        return array_combine(
            ['ball1', 'ball2', 'ball3', 'ball4', 'ball5'],
            array_slice(array_pad($balls, 5, null), 0, 5)
        );
    }

    /**
     * @return array<string, int|float|null>
     */
    protected function prizes(array $row): array
    {
        $prizes = [];
        for ($rank = 1; $rank <= self::RANKS; $rank++) {
            $prizes['nb_win_rank'.$rank] = null;
            $prizes['amount_rank'.$rank] = null;
        }

        foreach ($row as $name => $value) {
            if (!$this->isStoredPrize($name)) {
                continue;
            }
            preg_match(self::PRIZE_COLUMN, $name, $match);
            if ($match[1] === 'rapport_du') {
                $prizes['amount_rank'.$match[2]] = $this->parseFloat($value);
            } else {
                $prizes['nb_win_rank'.$match[2]] = $this->parseInt($value);
            }
        }

        return $prizes;
    }

    protected function isStoredPrize(string $name): bool
    {
        return preg_match(self::PRIZE_COLUMN, $name, $match) && $match[2] <= self::RANKS;
    }

    protected function parseInt(string $value): ?int
    {
        $number = $this->parseFloat($value);

        return $number === null ? null : (int) $number;
    }

    protected function parseFloat(string $value): ?float
    {
        $value = str_replace(',', '.', preg_replace('/\s+/u', '', $value));
        if ($value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            throw new \UnexpectedValueException(sprintf('"%s" is not a number', $value));
        }

        return (float) $value;
    }
}
