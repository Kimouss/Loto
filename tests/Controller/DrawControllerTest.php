<?php

namespace App\Tests\Controller;

use App\Entity\Draw;
use App\Enum\Country;
use App\Manager\ForecastManager;
use App\Repository\DrawRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DrawControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private DrawRepository $repository;
    private string $path = '/draw/';

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->repository = static::getContainer()->get(DrawRepository::class);

        foreach ($this->repository->findAll() as $draw) {
            $this->repository->remove($draw, true);
        }
    }

    public function testIndex(): void
    {
        $this->client->request('GET', $this->path);

        self::assertResponseIsSuccessful();
        self::assertPageTitleContains('Draw index');
    }

    public function testIndexShowsOnlyTheRequestedGame(): void
    {
        $this->createDraw('draw-keno', 'keno');
        $this->createDraw('draw-loto', 'loto');

        $this->client->request('GET', $this->path.'?game=keno');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'draw-keno');
        self::assertSelectorTextNotContains('body', 'draw-loto');
    }

    public function testDashboardShowsStatisticsOfTheRequestedGame(): void
    {
        $this->createDraw('draw-keno', 'keno');

        $this->client->request('GET', '/?game=keno');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('#collapseTwo', 'no records found');

        $this->client->request('GET', '/?game=loto');
        self::assertSelectorTextContains('#collapseTwo', 'no records found');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unknownSelections')]
    public function testUnknownSelectionIsNotFound(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(404);
    }

    public static function unknownSelections(): iterable
    {
        yield 'game' => ['/?game=inconnu'];
        yield 'country' => ['/?country=inconnu'];
        yield 'game of another country' => ['/draw/?country=belgique&game=loto'];
    }

    public function testCountriesSharingAGameNameAreKeptApart(): void
    {
        $this->createDraw('draw-france', 'keno');
        $this->createDraw('draw-belgique', 'keno', Country::Belgium);
        $this->createDraw('draw-pick3', 'pick3', Country::Belgium);

        $this->client->request('GET', $this->path.'?country=belgique&game=keno');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'draw-belgique');
        self::assertSelectorTextNotContains('table', 'draw-france');
        self::assertSelectorTextNotContains('table', 'draw-pick3');

        $this->client->request('GET', $this->path.'?country=belgique');
        self::assertSelectorTextContains('table', 'draw-pick3');
        self::assertSelectorTextNotContains('table', 'draw-france');

        $this->client->request('GET', '/?country=belgique&game=pick3');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.nav-pills .nav-link.active', 'Belgique');
        self::assertSelectorTextNotContains('#collapseTwo', 'no records found');
    }

    public function testDashboardEstimatesTheNextFrenchDraws(): void
    {
        $this->createDraw('draw-loto', 'loto');
        $this->repository->save((new Draw())->setGame('loto')->setDate(new \DateTime('2026-09-16'))->setBalls([1, 2, 3, 4, 49])->setLuckyBall(7), true);
        static::getContainer()->get(ForecastManager::class)->computeAll();

        $this->client->request('GET', '/');
        self::assertSelectorTextContains('#forecast', 'Loto');
        self::assertSelectorTextContains('#forecast', '19 068 840');
        self::assertSelectorCount(10, '#grids-loto li');
        self::assertSelectorCount(10, '#grids-loto .bonus');
        self::assertSelectorExists('#panel-loto.active');
        $this->client->request('GET', '/grilles/loto.csv');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'text/csv; charset=utf-8');
        self::assertCount(11, explode("\r\n", trim($this->client->getResponse()->getContent())));
        $csv = $this->client->getResponse()->getContent();
        $this->client->request('GET', '/grilles.csv');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(substr($csv, strpos($csv, "\r\n") + 2), $this->client->getResponse()->getContent());
        self::assertSame(10, substr_count($this->client->getResponse()->getContent(), "\r\ngeneral;"));
        $this->client->request('GET', '/grilles/inconnu.csv');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/?country=belgique');
        self::assertSelectorNotExists('#forecast');
    }

    public function testGeneralTabForecastsAClassicLotoFromTheWholeWorld(): void
    {
        $this->createDraw('draw-loto', 'loto');
        $this->repository->save((new Draw())->setGame('loto')->setDate(new \DateTime('2026-09-16'))->setBalls([1, 2, 3, 4, 49])->setLuckyBall(7), true);
        static::getContainer()->get(ForecastManager::class)->computeAll();

        $this->client->request('GET', '/');
        self::assertSelectorCount(10, '#general-grids li');
        self::assertSelectorCount(10, '#general-grids .bonus');
        self::assertSelectorCount(49, '#general-probabilities tbody tr');
        self::assertSelectorTextContains('#general', '19 068 840');

        $this->client->request('GET', '/?country=france');
        self::assertSelectorNotExists('#general');
    }

    public function testGeneralStatisticsAreLimitedToTheNumbersOfAFrenchGame(): void
    {
        $this->repository->save((new Draw())->setCountry(Country::Italy)->setGame('lotto')->setDate(new \DateTime('2026-09-16'))->setBalls([7, 45, 50, 80, 88]), true);

        $numbers = fn (string $url) => $this->client->request('GET', $url)->filter('#collapseTwo tbody tr')->each(static fn ($row) => (int) $row->filter('td')->first()->text());

        self::assertSame([7, 45], $numbers('/'));
        self::assertSame([7, 45, 50], $numbers('/?reference=euromillions'));
        $this->client->request('GET', '/?reference=inconnu');
        self::assertResponseStatusCodeSame(404);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function testGeneralTabIsTheDefaultAndCoversTheWholeWorld(string $url): void
    {
        $this->createDraw('draw-france', 'keno');
        $this->createDraw('draw-belgique', 'pick3', Country::Belgium);

        $this->repository->save((new Draw())->setGame('loto')->setDate(new \DateTime('2026-09-16'))->setBalls([1, 2, 3, 4, 49]), true);

        $crawler = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.nav-pills .nav-link.active', 'Général');
        if ($url === $this->path) {
            self::assertSelectorTextContains('table', 'draw-france');
            self::assertSelectorTextContains('table', 'draw-belgique');
            self::assertSelectorTextContains('table', 'Belgique');
            self::assertCount(90, $crawler->filter('.btn-check'));
        } else {
            self::assertSelectorTextNotContains('#collapseTwo', 'no records found');
        }
    }

    public static function pages(): iterable
    {
        yield 'statistics' => ['/'];
        yield 'search' => ['/draw/'];
    }

    public function testEditingAForeignDrawKeepsItsCountryAndGame(): void
    {
        $id = $this->createDraw('draw-be', 'pick3', Country::Belgium)->getId();

        $this->client->request('GET', sprintf('%s%s/edit', $this->path, $id));
        $this->client->submitForm('Update', $this->formData('draw-be-updated'));

        self::assertResponseRedirects($this->path);
        $draw = $this->repository->find($id);
        self::assertSame('draw-be-updated', $draw->getNbDraw());
        self::assertSame('pick3', $draw->getGame());
        self::assertSame(Country::Belgium, $draw->getCountry());
        self::assertSame('2026-09-15', $draw->getPeriod());
    }

    public function testNew(): void
    {
        $this->client->request('GET', sprintf('%snew', $this->path));

        self::assertResponseIsSuccessful();

        $this->client->submitForm('Save', $this->formData('draw-001'));

        self::assertResponseRedirects($this->path);
        self::assertNotNull($this->repository->findOneBy(['nbDraw' => 'draw-001']));
    }

    public function testShow(): void
    {
        $draw = $this->createDraw('draw-002');

        $this->client->request('GET', sprintf('%s%s', $this->path, $draw->getId()));

        self::assertResponseIsSuccessful();
        self::assertPageTitleContains('Draw');
        self::assertSelectorTextContains('body', 'draw-002');
    }

    public function testEdit(): void
    {
        $draw = $this->createDraw('draw-003');

        $this->client->request('GET', sprintf('%s%s/edit', $this->path, $draw->getId()));

        self::assertResponseIsSuccessful();

        $this->client->submitForm('Update', $this->formData('draw-003-updated'));

        self::assertResponseRedirects($this->path);
        self::assertSame('draw-003-updated', $this->repository->find($draw->getId())?->getNbDraw());
        self::assertSame([1, 2, 3, 4, 5], $this->repository->find($draw->getId())?->getBalls());
    }

    public function testRemove(): void
    {
        $draw = $this->createDraw('draw-004');

        $this->client->request('GET', sprintf('%s%s', $this->path, $draw->getId()));
        $this->client->submitForm('Delete');

        self::assertResponseRedirects($this->path);
        self::assertNull($this->repository->find($draw->getId()));
    }

    /**
     * @return array<string, int|string>
     */
    private function formData(string $drawNumber): array
    {
        return [
            'draw[nbDraw]' => $drawNumber,
            'draw[day]' => 'Monday',
            'draw[date]' => '2026-09-15',
            'draw[ball1]' => 1,
            'draw[ball2]' => 2,
            'draw[ball3]' => 3,
            'draw[ball4]' => 4,
            'draw[ball5]' => 5,
            'draw[luckyBall]' => 6,
            'draw[winComboAsc]' => '1-2-3-4-5',
            'draw[nbWinRank1]' => 1,
            'draw[amountRank1]' => '1000.50',
        ];
    }

    private function createDraw(string $drawNumber, ?string $game = null, Country $country = Country::France): Draw
    {
        $draw = (new Draw())
            ->setNbDraw($drawNumber)
            ->setCountry($country)
            ->setGame($game)
            ->setDay('Monday')
            ->setDate(new \DateTime('2026-09-15'))
            ->setBall1(1)
            ->setBall2(2)
            ->setBall3(3)
            ->setBall4(4)
            ->setBall5(5)
            ->setLuckyBall(6)
            ->setWinComboAsc('1-2-3-4-5')
            ->setNbWinRank1(1)
            ->setAmountRank1(1000.50);

        $this->repository->save($draw, true);

        return $draw;
    }
}
