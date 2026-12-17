<?php

namespace App\Tests\Utils;

use App\Utils\WorldRowMapper;
use PHPUnit\Framework\TestCase;

class WorldRowMapperTest extends TestCase
{
    public function testDrawWithoutNumberKeepsItsStarsCurrencyAndRanksBeyondTheTenth(): void
    {
        $draw = $this->map('allemagne', 'eurojackpot', [
            'annee_numero_de_tirage' => '', 'jour_de_tirage' => 'VENDREDI', 'date_de_tirage' => '14/01/2022',
            'date_de_forclusion' => '', 'boule_1' => '15', 'boule_2' => '41', 'boule_3' => '9', 'boule_4' => '44', 'boule_5' => '27',
            'etoile_1' => '4', 'etoile_2' => '2', 'combinaison_gagnante_en_ordre_croissant' => '9-15-27-41-44+4-2',
            'nombre_de_gagnant_au_rang2' => '2', 'rapport_du_rang2' => '1057442,10', 'rapport_du_rang3' => '',
            'nombre_de_gagnant_au_rang12' => '615063', 'rapport_du_rang12' => '7,70', 'devise' => 'EUR',
        ]);

        self::assertNull($draw['nb_draw']);
        self::assertSame('allemagne', $draw['country']);
        self::assertSame('eurojackpot', $draw['game']);
        self::assertSame('2022-01-14', $draw['date']);
        self::assertSame('2022-01-14', $draw['period']);
        self::assertSame('VENDREDI', $draw['day']);
        self::assertSame('', $draw['slot']);
        self::assertSame([15, 41, 9, 44, 27], $draw['balls']);
        self::assertSame(15, $draw['ball1']);
        self::assertSame('9-15-27-41-44+4-2', $draw['win_combo_asc']);
        self::assertSame(2, $draw['nb_win_rank2']);
        self::assertSame(1057442.1, $draw['amount_rank2']);
        self::assertNull($draw['amount_rank3']);
        self::assertSame([
            'etoiles' => [4, 2],
            'nombre_de_gagnant_au_rang12' => '615063', 'rapport_du_rang12' => '7,70', 'devise' => 'EUR',
        ], $draw['extras']);
    }

    public function testDigitGameKeepsTheDrawingOrderOfItsCombination(): void
    {
        $draw = $this->map('belgique', 'pick3', [
            'annee_numero_de_tirage' => '', 'jour_de_tirage' => 'LUNDI', 'date_de_tirage' => '14/12/2026',
            'boule_1' => '7', 'boule_2' => '0', 'boule_3' => '3', 'combinaison_gagnante' => '7-0-3', 'devise' => '',
        ]);

        self::assertSame([7, 0, 3], $draw['balls']);
        self::assertSame('7-0-3', $draw['win_combo_asc']);
        self::assertNull($draw['ball4']);
        self::assertNull($draw['extras']);
    }

    public function testDrawWithoutDateIsIdentifiedByItsWeek(): void
    {
        $draw = $this->map('hongrie', 'otoslotto', [
            'annee_numero_de_tirage' => '195711', 'jour_de_tirage' => '', 'date_de_tirage' => '',
            'boule_1' => '1', 'boule_2' => '49', 'combinaison_gagnante_en_ordre_croissant' => '1-49',
        ]);

        self::assertNull($draw['date']);
        self::assertNull($draw['day']);
        self::assertSame('1957 S11', $draw['period']);
        self::assertSame('195711_otoslotto', $draw['nb_draw']);
    }

    public function testDrawWithNeitherDateNorNumberIsRejected(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        $this->map('hongrie', 'otoslotto', ['annee_numero_de_tirage' => '', 'date_de_tirage' => '', 'boule_1' => '1']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('slots')]
    public function testSlotTellsApartTheDrawsOfADay(string $column, string $value): void
    {
        $draw = $this->map('italie', 'lotto', ['annee_numero_de_tirage' => '', 'date_de_tirage' => '15/12/2026', 'boule_1' => '1', $column => $value]);

        self::assertSame($value, $draw['slot']);
        self::assertNull($draw['extras']);
    }

    public static function slots(): iterable
    {
        yield 'time' => ['heure_de_tirage', '22:49'];
        yield 'wheel' => ['roue', 'BA'];
        yield 'German draw A or B' => ['tirage_a_ou_b', 'A'];
    }

    public function testSecondDrawAndUnknownColumnsAreKeptAsExtras(): void
    {
        $draw = $this->map('tchequie', 'sportka', [
            'annee_numero_de_tirage' => '', 'date_de_tirage' => '16/12/2026', 'boule_1' => '22', 'boule_2' => '1', 'numero_complementaire' => '16',
            'combinaison_gagnante_en_ordre_croissant' => '1-22+16',
            'boule_1_second_tirage' => '16', 'boule_2_second_tirage' => '43', 'numero_complementaire_second_tirage' => '38',
            'combinaison_gagnante_second_tirage_en_ordre_croissant' => '16-43+38',
        ]);

        self::assertSame([22, 1], $draw['balls']);
        self::assertSame([
            'second_tirage' => [16, 43],
            'numero_complementaire' => '16', 'numero_complementaire_second_tirage' => '38',
        ], $draw['extras']);
    }

    public function testPrizeWrittenInWordsIsKeptAsTextRatherThanReadAsAnAmount(): void
    {
        $draw = $this->map('autriche', 'eurodreams', [
            'annee_numero_de_tirage' => '', 'date_de_tirage' => '10/12/2026', 'boule_1' => '1',
            'rapport_du_rang1' => '20000 mtl. für 30 Jahre', 'rapport_du_rang3' => '104,50',
        ]);

        self::assertNull($draw['amount_rank1']);
        self::assertSame(104.5, $draw['amount_rank3']);
        self::assertSame(['rapport_du_rang1' => '20000 mtl. für 30 Jahre'], $draw['extras']);
    }

    private function map(string $country, string $game, array $row): array
    {
        return (new WorldRowMapper())->map($row, $game, $country);
    }
}
