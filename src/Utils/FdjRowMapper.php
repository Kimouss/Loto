<?php

namespace App\Utils;

use App\Enum\Country;

/**
 * Turns a row of an FDJ file, whatever the game and the period, into the columns of the draw table.
 */
class FdjRowMapper extends RowMapper
{
    private const DAYS = [1 => 'LUNDI', 'MARDI', 'MERCREDI', 'JEUDI', 'VENDREDI', 'SAMEDI', 'DIMANCHE'];
    private const EXTRA_COLUMNS = [
        'boule_complementaire',
        'numero_dream',
        'multiplicateur',
        'lettre',
        'numero_joker',
        'numero_jokerplus',
        'numero_7',
        'numero_jackpot',
        'montant_du_jackpot_du_tirage',
        'numero_My_Million',
        'numero_Tirage_Exceptionnel_Euro_Million',
        'numero_Tirage_Exceptionnel_Euro_Millions',
    ];

    /**
     * @param array<string, string> $row
     *
     * @return array<string, mixed>
     */
    public function map(array $row, string $game): array
    {
        $isAmigo = $game === 'amigo';
        if ($isAmigo) {
            // "N°1" until 2021, "N1" since.
            $row = array_combine(str_replace('°', '', array_keys($row)), $row);
        }

        $number = $row[$isAmigo ? 'N_du_tirage' : 'annee_numero_de_tirage'];
        $date = $this->parseDate($row[$isAmigo ? 'Date' : 'date_de_tirage']);
        $balls = $isAmigo
            ? $this->numbers($row, '/^N\d+$/')
            : $this->numbers($row, '/^boule_?\d+$/');
        $luckyBall = $this->parseInt($row['numero_chance'] ?? '');

        $draw = [
            'country' => Country::France->value,
            'game' => $game,
            'nb_draw' => $number.'_'.$game,
            'day' => self::DAYS[(int) $date->format('N')],
            'date' => $date->format('Y-m-d'),
            'period' => $date->format('Y-m-d'),
            // Amigo times are unreliable (several draws share one), its numbers are not.
            'slot' => $isAmigo ? $number : ($row['1er_ou_2eme_tirage'] ?? $row['heure_de_tirage'] ?? ''),
            'balls' => $balls,
            'extras' => $this->extras($row) ?: null,
            'lucky_ball' => $luckyBall,
            'win_combo_asc' => $this->combination($balls, $luckyBall ?? ($row['lettre'] ?? null)),
        ];

        return $draw + $this->firstBalls($balls) + $this->prizes($row);
    }

    private function parseDate(string $value): \DateTimeImmutable
    {
        // Amigo switched from Ymd to dmY in 2022. Never ambiguous for years 20xx: read as Ymd, dmY gives month 20.
        $formats = match (true) {
            (bool) preg_match('#^\d{2}/\d{2}/\d{4}$#', $value) => ['d/m/Y'],
            (bool) preg_match('#^\d{2}/\d{2}/\d{2}$#', $value) => ['d/m/y'],
            (bool) preg_match('#^\d{8}$#', $value) => ['Ymd', 'dmY'],
            default => [],
        };
        foreach ($formats as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date && $date->format($format) === $value) {
                return $date;
            }
        }

        throw new \UnexpectedValueException(sprintf('Unreadable draw date "%s"', $value));
    }

    /**
     * @return array<string, string|list<int>>
     */
    private function extras(array $row): array
    {
        $extras = [
            'etoiles' => $this->numbers($row, '/^etoile_\d$/'),
            'heure' => $row['Heure'] ?? '',
            'numeros_jaunes' => $this->numbers($row, '/^N(BONUS|JAUNES) \d$/'),
            'second_tirage' => $this->numbers($row, '/^boule_\d_second_tirage$/'),
        ];
        foreach (self::EXTRA_COLUMNS as $name) {
            $extras[$name] = $row[$name] ?? '';
        }

        return array_filter($extras, static fn ($value) => $value !== '' && $value !== []);
    }

    /**
     * Computed rather than read: the file can contradict its own balls (Grand Loto of 2020-12-25).
     *
     * @param list<int> $balls
     */
    private function combination(array $balls, int|string|null $bonus): string
    {
        sort($balls);

        return implode('-', $balls).($bonus === null || $bonus === '' ? '' : '+'.$bonus);
    }
}
