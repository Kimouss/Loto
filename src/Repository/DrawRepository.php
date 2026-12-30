<?php

namespace App\Repository;

use App\Entity\Draw;
use App\Enum\Country;
use App\Enum\Game;
use App\Utils\BallStatistics;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;

/**
 * @extends ServiceEntityRepository<Draw>
 *
 * @method Draw|null find($id, $lockMode = null, $lockVersion = null)
 * @method Draw|null findOneBy(array $criteria, array $orderBy = null)
 * @method Draw[]    findAll()
 * @method Draw[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class DrawRepository extends ServiceEntityRepository
{
    /** Same draw in several countries. Games sharing only a name, like the Australian Powerball, have other balls. */
    private const SHARED_GAMES = ['eurodreams', 'eurojackpot', 'euromillions', 'mega_millions', 'millionaire_for_life', 'powerball', 'vikinglotto'];

    public function __construct(
        ManagerRegistry $registry,
        #[Target('draw_statistics.cache')]
        private readonly CacheItemPoolInterface $statisticsCache,
        private readonly BallStatistics $statistics,
    )
    {
        parent::__construct($registry, Draw::class);
    }

    public function getAllQuery($query = null, ?Country $country = null, ?string $game = null): Query
    {
        $qb = $this->createQueryBuilder('draw');
        if ($country) {
            $qb->andWhere('draw.country = :country')->setParameter('country', $country);
        }
        if ($game) {
            $qb->andWhere('draw.game = :game')->setParameter('game', $game);
        }
        // Whole numbers only: 7 must not find 17 or 70. "+" introduces the bonus numbers.
        foreach (array_filter(explode('-', (string) $query), static fn (string $number) => $number !== '') as $key => $number) {
            $matches = $qb->expr()->orX();
            foreach (['-%s-', '-%s+', '+%s-', '+%s+'] as $index => $pattern) {
                $matches->add("CONCAT('-', draw.winComboAsc, '-') LIKE :query_{$key}_{$index}");
                $qb->setParameter("query_{$key}_{$index}", '%'.sprintf($pattern, $number).'%');
            }
            $qb->andWhere($matches);
        }

        return $qb->orderBy('draw.period', 'DESC')->addOrderBy('draw.slot', 'DESC')->getQuery();
    }

    /**
     * @param int $limit highest number kept, to bring the world back to the numbers of a French game
     *
     * @return array<int, array{count: int, expected: float, deviation: float, score: float}> by ball, for the whole world by default
     */
    public function ballStatistics(?Country $country = null, ?string $game = null, int $limit = PHP_INT_MAX): array
    {
        $item = $this->statisticsCache->getItem($this->statisticsKey($country, $game, $limit));
        if (!$item->isHit()) {
            $this->statisticsCache->save($item->set($this->withMemory(fn () => $this->statistics->compute(
                $country ? $this->countByMonth($country, $game) : $this->countWorldByMonth(),
                $country !== null,
                $limit
            ))));
        }

        return $item->get();
    }

    /**
     * Reads the world once for every limit, and keeps the statistics of each in cache.
     *
     * @param list<int> $limits
     *
     * @return array{draws: int, signals: array, limits: array<int, array<string, array<int, array{int, float, float}>>>} see BallStatistics::monthly()
     */
    public function worldByMonth(array $limits): array
    {
        $world = $this->withMemory(fn () => $this->statistics->monthly($this->countWorldByMonth(), false, $limits, true));
        foreach ($world['limits'] as $limit => $months) {
            $item = $this->statisticsCache->getItem($this->statisticsKey(null, null, $limit));
            $this->statisticsCache->save($item->set($this->statistics->summarize($months)));
        }

        return $world;
    }

    /** Main, optional bonus and second draw must be predicted at the same instant. */
    public function iterateFrenchDraws(Game $game, string $since, ?string $afterSlot = null): iterable
    {
        $columns = match ($game) {
            Game::EuroMillions => "extras->'etoiles' AS bonus",
            Game::EuroDreams => "extras->>'numero_dream' AS single",
            Game::Loto, Game::SuperLoto, Game::GrandLoto, Game::LotoNoel => "lucky_ball AS single, extras->'second_tirage' AS second",
            default => 'NULL AS single',
        };
        $parameters = ['country' => Country::France->value, 'game' => $game->value, 'since' => $since];
        $condition = 'period >= :since';
        $limit = '';
        if ($afterSlot !== null) {
            $condition = '(period, slot) > (:since, :slot)';
            $parameters['slot'] = $afterSlot;
            $limit = 'LIMIT 1';
        }
        $rows = $this->getEntityManager()->getConnection()->iterateAssociative(
            "SELECT period, slot, balls, $columns FROM draw
             WHERE country = :country AND game = :game AND $condition
             ORDER BY period, slot $limit",
            $parameters
        );
        foreach ($rows as $row) {
            yield [
                'date' => $row['period'],
                'slot' => $row['slot'],
                'balls' => json_decode($row['balls'], true, flags: JSON_THROW_ON_ERROR),
                'bonus' => isset($row['single']) ? [(int) $row['single']] : json_decode($row['bonus'] ?? '[]', true, flags: JSON_THROW_ON_ERROR),
                'second' => json_decode($row['second'] ?? '[]', true, flags: JSON_THROW_ON_ERROR),
            ];
        }
    }

    /**
     * @return list<string> last days with a draw of a French game, most recent first
     */
    /** Numbers drawn from a drum of their own, whatever the game calls them. Bonus numbers drawn from the main drum are left out. */
    private const OWN_DRUM_BONUSES = ['numero_dream', 'numero_powerball', 'numero_mega_ball', 'numero_millionaire_ball', 'numero_cash_ball', 'numero_viking', 'superzahl'];

    /**
     * Every draw of the world in chronological order, second draws included. A draw shared by several countries
     * comes once, digit games are left out.
     *
     * @return iterable<array{date: string, slot: string, source: string, balls: list<int>, top: int, bonus: list<int>, bonus_top: ?int}>
     *         top: highest number of the game that year, bonus: numbers of a drum of their own (lucky number, stars...)
     */
    public function iterateWorldDraws(): iterable
    {
        $connection = $this->getEntityManager()->getConnection();
        $shared = implode(', ', array_map($connection->quote(...), self::SHARED_GAMES));
        $bonuses = implode(', ', array_map($connection->quote(...), self::OWN_DRUM_BONUSES));
        $sql = <<<SQL
            WITH every_draw AS MATERIALIZED (
                SELECT country, game, period, slot, 1 AS rank, balls,
                    CASE WHEN lucky_ball IS NOT NULL THEN jsonb_build_array(lucky_ball)
                         WHEN extras::jsonb->'etoiles' IS NOT NULL THEN extras::jsonb->'etoiles'
                         ELSE (SELECT jsonb_agg(v::int) FROM jsonb_each_text(extras::jsonb) e(k, v) WHERE k IN ($bonuses) AND v ~ '^[0-9]+$')
                    END AS bonus
                FROM draw WHERE game IS NOT NULL
                UNION ALL
                SELECT country, game, period, slot, 2, (extras->'second_tirage')::jsonb, NULL
                FROM draw WHERE game IS NOT NULL AND extras->'second_tirage' IS NOT NULL
            ), once AS MATERIALIZED (
                SELECT * FROM every_draw WHERE game NOT IN ($shared)
                UNION ALL
                SELECT country, game, period, slot, rank, balls, bonus FROM (
                    SELECT DISTINCT ON (game, period, rank, sorted.balls) e.*
                    FROM every_draw e CROSS JOIN LATERAL (SELECT jsonb_agg(value ORDER BY value) AS balls FROM jsonb_array_elements(e.balls)) sorted
                    WHERE game IN ($shared)
                    ORDER BY game, period, rank, sorted.balls, country
                ) AS shared
            ), tops AS (
                SELECT country, game, substr(period, 1, 4) AS year, max(value::int) AS top
                FROM once, jsonb_array_elements_text(balls) GROUP BY 1, 2, 3
            ), bonus_tops AS (
                SELECT country, game, substr(period, 1, 4) AS year, max(value::int) AS top
                FROM once, jsonb_array_elements_text(bonus) GROUP BY 1, 2, 3
            )
            SELECT o.period, o.slot, o.country || '/' || o.game AS source, o.balls, o.bonus, t.top, b.top AS bonus_top
            FROM once o
            JOIN tops t ON t.country = o.country AND t.game = o.game AND t.year = substr(o.period, 1, 4)
            LEFT JOIN bonus_tops b ON b.country = o.country AND b.game = o.game AND b.year = substr(o.period, 1, 4)
            WHERE t.top > 9
            ORDER BY o.period, o.slot, o.rank, source
            SQL;

        // A cursor: the 3.5 million draws are read by batches instead of being held in memory.
        $connection->beginTransaction();
        try {
            $connection->executeStatement("SET LOCAL work_mem = '256MB'");
            $connection->executeStatement('SET LOCAL jit = off');
            $connection->executeStatement('DECLARE world_draws NO SCROLL CURSOR FOR '.$sql);
            do {
                $rows = $connection->fetchAllAssociative('FETCH 20000 FROM world_draws');
                foreach ($rows as $row) {
                    yield [
                        'date' => $row['period'],
                        'slot' => $row['slot'],
                        'source' => $row['source'],
                        'balls' => json_decode($row['balls'], true, flags: JSON_THROW_ON_ERROR),
                        'top' => (int) $row['top'],
                        'bonus' => json_decode($row['bonus'] ?? '[]', true, flags: JSON_THROW_ON_ERROR),
                        'bonus_top' => $row['bonus_top'] === null ? null : (int) $row['bonus_top'],
                    ];
                }
            } while ($rows);
            $connection->executeStatement('CLOSE world_draws');
            $connection->commit();
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
        }
    }

    public function findLastDays(Game $game, int $limit): array
    {
        return $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT period FROM draw WHERE country = :country AND game = :game ORDER BY period DESC LIMIT '.$limit,
            ['country' => Country::France->value, 'game' => $game->value]
        );
    }

    public function clearStatistics(): void
    {
        $this->statisticsCache->clear();
    }

    private function statisticsKey(?Country $country, ?string $game, int $limit): string
    {
        return hash('xxh128', implode('|', [$country?->value, $game, $limit]));
    }

    private function withMemory(callable $compute): array
    {
        $connection = $this->getEntityManager()->getConnection();

        return $connection->transactional(static function () use ($connection, $compute): array {
            // For this transaction only: with the default 4 MB, sorting on disk takes minutes.
            $connection->executeStatement("SET LOCAL work_mem = '256MB'");
            $connection->executeStatement('SET LOCAL jit = off');

            return $compute();
        });
    }

    private function countByMonth(Country $country, ?string $game): iterable
    {
        return $this->countDrawnByMonth(
            'SELECT country, game, period, balls FROM draw WHERE country = :country'.($game === null ? '' : ' AND game = :game'),
            array_filter(['country' => $country->value, 'game' => $game], static fn (?string $value) => $value !== null)
        );
    }

    /**
     * Second draws count as draws. Countries publish the draws they share: each is counted once.
     */
    private function countWorldByMonth(): iterable
    {
        return $this->countDrawnByMonth(
            <<<'SQL'
                WITH every_draw AS NOT MATERIALIZED (
                    SELECT country, game, period, balls FROM draw
                    UNION ALL
                    SELECT country, game, period, (extras->'second_tirage')::jsonb FROM draw WHERE extras->'second_tirage' IS NOT NULL
                )
                SELECT country, game, period, balls FROM every_draw WHERE game NOT IN (:shared)
                UNION ALL
                SELECT country, game, period, balls FROM (
                    SELECT DISTINCT ON (game, period, sorted.balls) country, game, period, every_draw.balls
                    FROM every_draw CROSS JOIN LATERAL (SELECT jsonb_agg(value ORDER BY value) AS balls FROM jsonb_array_elements(every_draw.balls)) sorted
                    WHERE game IN (:shared)
                    ORDER BY game, period, sorted.balls, country
                ) AS once
                SQL,
            ['shared' => self::SHARED_GAMES],
            ['shared' => ArrayParameterType::STRING]
        );
    }

    /**
     * @param string $draws query giving the country, game, period and balls of each draw
     */
    private function countDrawnByMonth(string $draws, array $parameters, array $types = []): iterable
    {
        return $this->getEntityManager()->getConnection()->iterateAssociative(
            <<<SQL
                SELECT country || '/' || game AS source, month, ball, COUNT(*) AS count, SUM(share) AS draws
                FROM (
                    SELECT country, game, substr(period, 1, 7) AS month, drawn.value::int AS ball, 1.0::float8 / jsonb_array_length(balls) AS share
                    FROM ($draws) AS draws CROSS JOIN LATERAL jsonb_array_elements_text(balls) drawn
                    WHERE game IS NOT NULL
                    OFFSET 0 -- keeps the balls themselves out of the grouping: three times faster
                ) AS drawn
                GROUP BY country, game, month, ball
                ORDER BY country, game, month
                SQL,
            $parameters,
            $types
        );
    }

    /**
     * @return list<string>
     */
    public function findGames(Country $country): array
    {
        return $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT game FROM draw WHERE country = :country AND game IS NOT NULL ORDER BY game',
            ['country' => $country->value]
        );
    }

    /**
     * The current Amigo file contains hundreds of thousands of existing draws.
     * Filter exact identities in batches before allocating new sequence values.
     */
    public function withoutKnownFrenchDraws(array $draws): array
    {
        if (!$draws) {
            return [];
        }
        $rows = $this->getEntityManager()->getConnection()->iterateAssociative(
            'SELECT period, slot FROM draw WHERE country = :country AND game = :game AND period IN (:periods)',
            [
                'country' => Country::France->value, 'game' => $draws[0]['game'],
                'periods' => array_values(array_unique(array_column($draws, 'period'))),
            ],
            ['periods' => ArrayParameterType::STRING]
        );
        $known = [];
        foreach ($rows as $row) {
            $known[$row['period']][$row['slot']] = true;
        }

        return array_values(array_filter($draws, static fn ($row) => !isset($known[$row['period']][$row['slot']])));
    }

    /**
     * Leaves draws already stored untouched.
     *
     * @param list<array<string, mixed>> $draws columns of the draw table, the same for each draw
     *
     * @return int number of draws inserted
     */
    public function insertMissing(array $draws): int
    {
        if ($draws === []) {
            return 0;
        }

        $values = [];
        foreach ($draws as $draw) {
            foreach ($draw as $value) {
                $values[] = is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : $value;
            }
        }
        $placeholders = '('.implode(', ', array_fill(0, count($draws[0]), '?')).')';

        return (int) $this->getEntityManager()->getConnection()->executeStatement(
            sprintf(
                'INSERT INTO draw (%s) VALUES %s ON CONFLICT (country, game, period, slot) DO NOTHING',
                implode(', ', array_keys($draws[0])),
                implode(', ', array_fill(0, count($draws), $placeholders))
            ),
            $values
        );
    }

    public function save(Draw $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
            $this->clearStatistics();
        }
    }

    public function remove(Draw $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
            $this->clearStatistics();
        }
    }

//    /**
//     * @return Draw[] Returns an array of Draw objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('d')
//            ->andWhere('d.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('d.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Draw
//    {
//        return $this->createQueryBuilder('d')
//            ->andWhere('d.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
