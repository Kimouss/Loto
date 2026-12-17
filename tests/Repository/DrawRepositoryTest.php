<?php

namespace App\Tests\Repository;

use App\Entity\Draw;
use App\Enum\Country;
use App\Repository\DrawRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class DrawRepositoryTest extends KernelTestCase
{
    private DrawRepository $repository;

    protected function setUp(): void
    {
        $this->repository = static::getContainer()->get(DrawRepository::class);
        $this->repository->createQueryBuilder('d')->delete()->getQuery()->execute();
        foreach (['7-12-30', '12-17-70', '1-12+7', '7-12+3-9'] as $index => $combination) {
            $this->repository->save((new Draw())
                ->setCountry($index % 2 ? Country::Belgium : Country::France)
                ->setGame('loto')
                ->setDate(new \DateTime('2026-12-1'.$index))
                ->setWinComboAsc($combination), true);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('searches')]
    public function testSearchFindsWholeNumbersInEveryCountry(?string $search, array $expected): void
    {
        $found = array_map(static fn (Draw $draw) => $draw->getWinComboAsc(), $this->repository->getAllQuery($search)->getResult());

        self::assertSame($expected, $found);
    }

    public static function searches(): iterable
    {
        yield 'neither 17 nor 70 is a 7' => ['7', ['7-12+3-9', '1-12+7', '7-12-30']];
        yield 'every number is required' => ['7-30', ['7-12-30']];
        yield 'number in the middle of the bonuses' => ['3-9', ['7-12+3-9']];
        yield 'nothing searched' => ['', ['7-12+3-9', '1-12+7', '12-17-70', '7-12-30']];
    }
}
