<?php

namespace App\Tests\Command;

use App\Command\UpdateFdjCommand;
use App\Manager\ForecastManager;
use App\Repository\DrawRepository;
use App\Utils\CsvReader;
use App\Utils\FdjArchive;
use App\Utils\FdjRowMapper;
use App\Utils\ImportLotoFile;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class UpdateFdjCommandTest extends KernelTestCase
{
    private const PAGE = '<a download="loto_201911" href="https://www.sto.api.fdj.fr/anonymous/service-draw-info/v3/documentations/current"></a>
        <a download="loto_201902" href="https://www.sto.api.fdj.fr/anonymous/service-draw-info/v3/documentations/old"></a>
        <a download="loto_209901" href="https://example.com/archive.zip"></a>';
    private const CSV = "annee_numero_de_tirage;date_de_tirage;boule_1;boule_2;boule_3;boule_4;boule_5;numero_chance;\n26150;16/12/2026;33;22;3;35;37;6;\n";

    private string $directory;
    private DrawRepository $draws;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/fdj-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->draws = static::getContainer()->get(DrawRepository::class);
        $this->draws->createQueryBuilder('d')->delete()->getQuery()->execute();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
        parent::tearDown();
    }

    public function testFullUpdateRecoversMissingRowsAndSkipsExistingOnes(): void
    {
        $test = $this->command($this->zip(self::CSV), 1);
        $test->execute(['--game' => ['loto'], '--download-only' => true]);
        $test->assertCommandIsSuccessful();
        self::assertSame(self::CSV, file_get_contents($this->directory.'/loto_201911.csv'));
        self::assertSame(0, $this->draws->count([]));
        foreach ([1, 0] as $expected) {
            $test->execute(['--game' => ['loto']]);
            $test->assertCommandIsSuccessful();
            self::assertStringContainsString("1 lus, $expected ajoutés", $test->getDisplay());
            self::assertSame(1, $this->draws->count([]));
        }
    }

    public function testInvalidArchiveDoesNotReplaceLastGoodFileOrInsertDraws(): void
    {
        $path = $this->directory.'/loto_201911.csv';
        file_put_contents($path, self::CSV);
        foreach (['not a zip', $this->zip(''), $this->zip(self::CSV, '../escape.csv'), $this->zip(str_replace('33;22;', '22;22;', self::CSV))] as $content) {
            try {
                $this->command($content, 0)->execute(['--game' => ['loto']]);
                self::fail('Invalid archive accepted');
            } catch (\RuntimeException $error) {
                self::assertNotEmpty($error->getMessage());
            }
            self::assertSame(self::CSV, file_get_contents($path));
            self::assertSame(0, $this->draws->count([]));
            self::assertSame([], glob($this->directory.'/.tmp-*'));
        }
    }

    public function testUnknownGameIsRejectedBeforeDownload(): void
    {
        self::assertSame(Command::INVALID, $this->command('', 0)->execute(['--game' => ['unknown']]));
    }

    private function command(string $zip, int $calls): CommandTester
    {
        $client = new MockHttpClient(static function (string $method, string $url) use ($zip): MockResponse {
            self::assertSame('GET', $method);

            return new MockResponse(match ($url) {
                'https://www.fdj.fr/jeux-de-tirage/loto/historique' => self::PAGE,
                'https://www.sto.api.fdj.fr/anonymous/service-draw-info/v3/documentations/current' => $zip,
            });
        });
        $manager = $this->createMock(ForecastManager::class);
        $manager->expects(self::exactly($calls))->method('computeAll');

        return new CommandTester(new UpdateFdjCommand(
            new FdjArchive($client, new CsvReader(), new FdjRowMapper()),
            static::getContainer()->get(ImportLotoFile::class),
            static::getContainer()->get(Connection::class),
            $manager, $this->directory,
        ));
    }

    private function zip(string $csv, string $name = 'loto.csv'): string
    {
        $zip = new \ZipArchive();
        $path = $this->directory.'/fixture.zip';
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString($name, $csv);
        $zip->close();

        return file_get_contents($path);
    }
}
