<?php

namespace App\Tests\Utils;

use App\Entity\Draw;
use App\Enum\Country;
use App\Repository\DrawRepository;
use App\Utils\ImportLotoFile;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Filesystem\Filesystem;

class ImportLotoFileTest extends KernelTestCase
{
    private const LOTO_HEADER = 'annee_numero_de_tirage;1er_ou_2eme_tirage;date_de_tirage;boule_1;boule_2;boule_3;boule_4;boule_5;boule_6;';

    private DrawRepository $repository;
    private ImportLotoFile $importer;
    private string $directory;

    protected function setUp(): void
    {
        $this->repository = static::getContainer()->get(DrawRepository::class);
        $this->importer = static::getContainer()->get(ImportLotoFile::class);
        $this->repository->createQueryBuilder('d')->delete()->getQuery()->execute();
        $this->directory = sys_get_temp_dir().'/loto_'.uniqid();
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
        parent::tearDown();
    }

    public function testBothDrawsOfADaySharingANumberAreKept(): void
    {
        $result = $this->import('loto_197605.csv', [
            self::LOTO_HEADER,
            '2008080;2;20081004;33;32;42;16;15;49;',
            '2008080;1;20081004;36;9;16;27;25;12;',
        ]);

        self::assertSame(['read' => 2, 'inserted' => 2], $result);
        self::assertCount(2, $this->repository->findBy(['game' => 'loto']));
    }

    public function testImportingAgainAddsNothing(): void
    {
        $lines = [self::LOTO_HEADER, '2008080;2;20081004;33;32;42;16;15;49;'];
        $this->import('loto_197605.csv', $lines);

        self::assertSame(['read' => 1, 'inserted' => 0], $this->import('loto_197605.csv', $lines));
        self::assertSame(1, $this->repository->count([]));
    }

    public function testRenumberedDrawIsNotDuplicatedButMissingOneIsAdded(): void
    {
        $header = 'annee_numero_de_tirage;date_de_tirage;boule_1;boule_2;boule_3;boule_4;boule_5;numero_chance;';
        $this->import('loto_201911.csv', [$header, '22152;19/12/2022;43;35;6;31;36;4;']);
        $result = $this->import('loto_201911.csv', [
            $header,
            '20222152;19/12/2022;43;35;6;31;36;4;',
            '20199132;04/11/2019;16;9;42;1;39;7;',
            ';;;;;;;;',
        ]);

        self::assertSame(['read' => 2, 'inserted' => 1], $result);
        self::assertSame('22152_loto', $this->repository->findOneBy(['date' => new \DateTime('2022-12-19')])->getNbDraw());
        self::assertSame('1-9-16-39-42+7', $this->repository->findOneBy(['date' => new \DateTime('2019-11-04')])->getWinComboAsc());
    }

    public function testWindows1252FileWithExtraTrailingColumnIsRead(): void
    {
        $lines = [
            'N°_du_tirage;Date;Heure;Date_de_forclusion;N°1;N°2;N°3;N°4;N°5;N°6;N°7;N°BONUS 1',
            '2019057250;20190226;23:55;20190428;14;8;2;22;9;20;11;15;',
        ];
        $this->import('amigo_201112.csv', array_map(fn ($l) => mb_convert_encoding($l, 'Windows-1252', 'UTF-8'), $lines));

        $draw = $this->repository->findOneBy(['game' => 'amigo']);
        self::assertInstanceOf(Draw::class, $draw);
        self::assertSame([14, 8, 2, 22, 9, 20, 11], $draw->getBalls());
        self::assertSame([15], $draw->getExtras()['numeros_jaunes']);
    }

    public function testUnknownGameIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->import('inconnu_2020.csv', [self::LOTO_HEADER]);
    }

    public function testForeignFileBelongsToTheCountryOfItsFolder(): void
    {
        $header = 'annee_numero_de_tirage;jour_de_tirage;date_de_tirage;boule_1;boule_2;';
        $this->import('belgique/mega_keno_199505.csv', [$header, ';LUNDI;14/12/2026;1;2;']);
        $result = $this->import('finlande/mega_keno_2002.csv', [$header, ';LUNDI;14/12/2026;3;4;']);

        self::assertSame(['read' => 1, 'inserted' => 1], $result);
        $draw = $this->repository->findOneBy(['country' => Country::Belgium]);
        self::assertSame('mega_keno', $draw->getGame());
        self::assertSame([1, 2], $draw->getBalls());
        self::assertSame('2026-12-14', $draw->getPeriod());
    }

    public function testForeignDrawsSharingTheirDateAndTimeAreAllKeptAndImportedOnce(): void
    {
        $lines = [
            'annee_numero_de_tirage;date_de_tirage;heure_de_tirage;boule_1;',
            ';21/09/2013;00:00;10;',
            ';21/09/2013;00:00;3;',
            ';21/09/2013;20:00;5;',
            ';20/09/2013;00:00;2;',
        ];

        self::assertSame(['read' => 4, 'inserted' => 4], $this->import('finlande/keno_200204.csv', $lines));
        self::assertSame(['read' => 4, 'inserted' => 0], $this->import('finlande/keno_200204.csv', $lines));
        $slots = array_map(static fn (Draw $draw) => $draw->getSlot(), $this->repository->findBy([], ['id' => 'ASC']));
        self::assertSame(['00:00', '00:00 #2', '20:00', '00:00'], $slots);
    }

    public function testImportRefreshesTheStatistics(): void
    {
        $header = 'annee_numero_de_tirage;date_de_tirage;boule_1;';
        $this->import('belgique/keno_1995.csv', [$header, ';14/12/2026;7;']);
        self::assertSame(1, $this->repository->ballStatistics(Country::Belgium, 'keno')[7]['count']);

        $this->import('belgique/keno_1995.csv', [$header, ';15/12/2026;7;', ';14/12/2026;7;']);
        self::assertSame(2, $this->repository->ballStatistics(Country::Belgium, 'keno')[7]['count']);
    }

    public function testUndatedDrawsAreImportedOnceAndListedAfterTheDatedOnes(): void
    {
        $lines = [
            'annee_numero_de_tirage;date_de_tirage;boule_1;',
            '199613;27/03/1996;9;',
            '199612;;1;',
            '199612;;6;',
            '199552;;7;',
        ];

        self::assertSame(['read' => 4, 'inserted' => 4], $this->import('hongrie/keno_1996.csv', $lines));
        self::assertSame(['read' => 4, 'inserted' => 0], $this->import('hongrie/keno_1996.csv', $lines));
        $listed = $this->repository->getAllQuery(null, Country::Hungary, 'keno')->getResult();
        self::assertSame(['1996-03-27', '1996 S12', '1996 S12', '1995 S52'], array_map(static fn (Draw $draw) => $draw->getPeriod(), $listed));
    }

    private function import(string $name, array $lines): array
    {
        (new Filesystem())->mkdir(dirname($this->directory.'/'.$name));
        file_put_contents($this->directory.'/'.$name, implode("\r\n", $lines)."\r\n");

        return $this->importer->importLotoFile(new NullOutput(), $this->directory.'/'.$name);
    }
}
