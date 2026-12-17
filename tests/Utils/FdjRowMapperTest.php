<?php

namespace App\Tests\Utils;

use App\Utils\FdjRowMapper;
use PHPUnit\Framework\TestCase;

class FdjRowMapperTest extends TestCase
{
    public function testLotoDrawKeepsItsOrderWithinTheDayAndItsComplementaryBall(): void
    {
        $draw = $this->map('loto', [
            'annee_numero_de_tirage' => '2008080', '1er_ou_2eme_tirage' => '2', 'jour_de_tirage' => 'SA',
            'date_de_tirage' => '20081004', 'boule_1' => '33', 'boule_2' => '32', 'boule_3' => '42',
            'boule_4' => '16', 'boule_5' => '15', 'boule_6' => '49', 'boule_complementaire' => '37',
            'nombre_de_gagnant_au_rang1' => '2', 'rapport_du_rang2' => '10953,9', 'numero_jokerplus' => '7 523 262',
        ]);

        self::assertSame('2008080_loto', $draw['nb_draw']);
        self::assertSame('2008-10-04', $draw['date']);
        self::assertSame('SAMEDI', $draw['day']);
        self::assertSame('2', $draw['slot']);
        self::assertSame([33, 32, 42, 16, 15, 49], $draw['balls']);
        self::assertSame(33, $draw['ball1']);
        self::assertSame(15, $draw['ball5']);
        self::assertSame('15-16-32-33-42-49', $draw['win_combo_asc']);
        self::assertSame(['boule_complementaire' => '37', 'numero_jokerplus' => '7 523 262'], $draw['extras']);
        self::assertSame(2, $draw['nb_win_rank1']);
        self::assertSame(10953.9, $draw['amount_rank2']);
    }

    public function testCombinationComesFromTheBallsWhenTheFileContradictsItself(): void
    {
        $draw = $this->map('grandloto', [
            'annee_numero_de_tirage' => '20200001', 'date_de_tirage' => '25/12/2020',
            'boule_1' => '15', 'boule_2' => '48', 'boule_3' => '33', 'boule_4' => '30', 'boule_5' => '35',
            'numero_chance' => '5', 'combinaison_gagnante_en_ordre_croissant' => '8-10-17-26-47+10',
        ]);

        self::assertSame('15-30-33-35-48+5', $draw['win_combo_asc']);
        self::assertSame(5, $draw['lucky_ball']);
    }

    public function testEuroMillionsReadsTwoDigitYearsStarsAndEuropeanWinners(): void
    {
        $draw = $this->map('euromillions', [
            'annee_numero_de_tirage' => '2016077', 'date_de_tirage' => '23/09/16',
            'boule_1' => '14', 'boule_2' => '3', 'boule_3' => '20', 'boule_4' => '41', 'boule_5' => '8',
            'etoile_1' => '9', 'etoile_2' => '2',
            'nombre_de_gagnant_au_rang1_en_france' => '1', 'nombre_de_gagnant_au_rang1_en_europe' => '3',
            'rapport_du_rang1' => '17012,4',
            'nombre_de_gagnant_au_rang2_Euro_Millions_en_france' => '4',
            'nombre_de_gagnant_au_rang2_Euro_Millions_en_europe' => '9',
            'rapport_du_rang2_Euro_Millions' => '1558,50',
            'rapport_du_rang3_Etoile+' => '22,10',
        ]);

        self::assertSame('2016-09-23', $draw['date']);
        self::assertSame('VENDREDI', $draw['day']);
        self::assertSame(['etoiles' => [9, 2]], $draw['extras']);
        self::assertSame(3, $draw['nb_win_rank1']);
        self::assertSame(17012.4, $draw['amount_rank1']);
        self::assertSame(9, $draw['nb_win_rank2']);
        self::assertSame(1558.5, $draw['amount_rank2']);
        self::assertNull($draw['amount_rank3']);
    }

    public function testEuroDreamsKeepsItsSixthBallAndDreamNumber(): void
    {
        $draw = $this->map('eurodreams', [
            'annee_numero_de_tirage' => '26100', 'date_de_tirage' => '14/12/2026',
            'boule_1' => '30', 'boule_2' => '37', 'boule_3' => '12', 'boule_4' => '20', 'boule_5' => '6',
            'boule_6' => '16', 'numero_dream' => '1', 'rapport_du_rang1_Euro_Dreams' => '20000,00',
        ]);

        self::assertSame([30, 37, 12, 20, 6, 16], $draw['balls']);
        self::assertSame(['numero_dream' => '1'], $draw['extras']);
        self::assertSame(20000.0, $draw['amount_rank1']);
    }

    public function testKenoUsesUnseparatedBallColumnsAndMiddayOrEvening(): void
    {
        $draw = $this->map('keno', [
            'annee_numero_de_tirage' => '2013108', 'date_de_tirage' => '23/02/2013', 'heure_de_tirage' => 'soir',
            'boule1' => '1', 'boule2' => '70', 'boule3' => '8', 'boule10' => '4', 'emplacement1' => '17',
            'multiplicateur' => '1',
        ]);

        self::assertSame('soir', $draw['slot']);
        self::assertSame([1, 70, 8, 4], $draw['balls']);
        self::assertSame('1-4-8-70', $draw['win_combo_asc']);
        self::assertSame(['multiplicateur' => '1'], $draw['extras']);
    }

    public function testCrescendoKeepsItsLetterAndTenthRank(): void
    {
        $draw = $this->map('crescendo', [
            'annee_numero_de_tirage' => '26350', 'date_de_tirage' => '12/12/2026', 'heure_de_tirage' => '19:00:00',
            'boule1' => '23', 'boule2' => '6', 'lettre' => 'E',
            'nombre_de_gagnant_au_rang10' => '145845', 'rapport_du_rang10' => '1,70',
        ]);

        self::assertSame('19:00:00', $draw['slot']);
        self::assertSame('6-23+E', $draw['win_combo_asc']);
        self::assertSame(['lettre' => 'E'], $draw['extras']);
        self::assertSame(145845, $draw['nb_win_rank10']);
        self::assertSame(1.7, $draw['amount_rank10']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('amigoRows')]
    public function testAmigoIsIdentifiedByItsDrawNumber(array $row, string $date, string $number): void
    {
        $draw = $this->map('amigo', $row);

        self::assertSame($date, $draw['date']);
        self::assertSame($number, $draw['slot']);
        self::assertSame($number.'_amigo', $draw['nb_draw']);
        self::assertSame([14, 8, 2, 22, 9, 20, 11], $draw['balls']);
        self::assertSame(['heure' => '23:55', 'numeros_jaunes' => [15, 27]], $draw['extras']);
    }

    public static function amigoRows(): iterable
    {
        yield 'format 2011-2021' => [[
            'N°_du_tirage' => '2019057250', 'Date' => '20190226', 'Heure' => '23:55',
            'N°1' => '14', 'N°2' => '8', 'N°3' => '2', 'N°4' => '22', 'N°5' => '9', 'N°6' => '20', 'N°7' => '11',
            'N°BONUS 1' => '15', 'N°BONUS 2' => '27', 'N°BONUS 6' => '',
        ], '2019-02-26', '2019057250'];
        yield 'format depuis 2022' => [[
            'N_du_tirage' => '2022002001', 'Date' => '02012022', 'Heure' => '23:55',
            'N1' => '14', 'N2' => '8', 'N3' => '2', 'N4' => '22', 'N5' => '9', 'N6' => '20', 'N7' => '11',
            'NJAUNES 1' => '15', 'NJAUNES 2' => '27', 'NJAUNES 6' => '',
        ], '2022-01-02', '2022002001'];
    }

    public function testEmptyPrizeIsUnknownRatherThanZeroAndThousandsAreRead(): void
    {
        $draw = $this->map('loto', [
            'annee_numero_de_tirage' => '1976001', 'date_de_tirage' => '19760519', 'boule_1' => '1',
            'nombre_de_gagnant_au_rang1' => '', 'rapport_du_rang1' => '',
            'nombre_de_gagnant_au_rang2' => '4 763 619', 'rapport_du_rang2' => '1 044 020,5',
        ]);

        self::assertNull($draw['nb_win_rank1']);
        self::assertNull($draw['amount_rank1']);
        self::assertSame(4763619, $draw['nb_win_rank2']);
        self::assertSame(1044020.5, $draw['amount_rank2']);
    }

    public function testUnreadableDateIsRejected(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        $this->map('loto', ['annee_numero_de_tirage' => '1', 'date_de_tirage' => '32/13/2020', 'boule_1' => '1']);
    }

    private function map(string $game, array $row): array
    {
        return (new FdjRowMapper())->map($row, $game);
    }
}
