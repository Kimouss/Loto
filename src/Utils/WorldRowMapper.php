<?php

namespace App\Utils;

/**
 * Turns a row of a foreign file, converted to the FDJ format, into the columns of the draw table.
 */
class WorldRowMapper extends RowMapper
{
    private const SLOT_COLUMNS = ['heure_de_tirage', 'roue', 'tirage_a_ou_b'];
    private const COMBINATION_COLUMNS = ['combinaison_gagnante_en_ordre_croissant', 'combinaison_gagnante'];

    /**
     * @param array<string, string> $row
     *
     * @return array<string, mixed>
     */
    public function map(array $row, string $game, string $country): array
    {
        $number = $row['annee_numero_de_tirage'];
        $date = $this->parseDate($row['date_de_tirage']);
        $balls = $this->numbers($row, '/^boule_\d+$/');

        $draw = [
            'country' => $country,
            'game' => $game,
            'nb_draw' => $number === '' ? null : $number.'_'.$game,
            'day' => ($row['jour_de_tirage'] ?? '') ?: null,
            'date' => $date,
            'period' => $date ?? $this->week($number),
            'slot' => implode(' ', array_filter(
                array_map(static fn (string $name) => $row[$name] ?? '', self::SLOT_COLUMNS),
                static fn (string $value) => $value !== ''
            )),
            'balls' => $balls,
            'extras' => $this->extras($row) ?: null,
            'lucky_ball' => null,
            // Not sorted for the games where the order matters: the file knows which ones.
            'win_combo_asc' => $row[self::COMBINATION_COLUMNS[0]] ?? $row[self::COMBINATION_COLUMNS[1]] ?? null,
        ];

        return $draw + $this->firstBalls($balls) + $this->prizes(array_filter($row, $this->isStorable(...), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * The Austrian EuroDreams annuity is written in words: "20000 mtl. für 30 Jahre".
     */
    private function isStorable(string $value, string $name): bool
    {
        return !$this->isStoredPrize($name) || $value === '' || preg_match('/^[\d\s]+(,\d+)?$/', $value);
    }

    private function parseDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!d/m/Y', $value);
        if (!$date || $date->format('d/m/Y') !== $value) {
            throw new \UnexpectedValueException(sprintf('Unreadable draw date "%s"', $value));
        }

        return $date->format('Y-m-d');
    }

    /**
     * The Hungarian numbers are a year and a week. The space sorts them after the dated draws of the same year.
     */
    private function week(string $number): string
    {
        if (!preg_match('/^(\d{4})(\d{2})$/', $number, $match)) {
            throw new \UnexpectedValueException(sprintf('Draw "%s" has neither a date nor a week', $number));
        }

        return $match[1].' S'.$match[2];
    }

    /**
     * Everything that has no column of its own, so that nothing of the file is lost.
     *
     * @return array<string, string|list<int>>
     */
    private function extras(array $row): array
    {
        $extras = [
            'etoiles' => $this->numbers($row, '/^etoile_\d$/'),
            'second_tirage' => $this->numbers($row, '/^boule_\d+_second_tirage$/'),
        ];
        foreach ($row as $name => $value) {
            if (!in_array($name, ['annee_numero_de_tirage', 'jour_de_tirage', 'date_de_tirage', ...self::SLOT_COLUMNS], true)
                && !preg_match('/^(boule_|etoile_|combinaison_gagnante)/', $name)
                && !($this->isStoredPrize($name) && $this->isStorable($value, $name))
            ) {
                $extras[$name] = $value;
            }
        }

        return array_filter($extras, static fn ($value) => $value !== '' && $value !== []);
    }
}
