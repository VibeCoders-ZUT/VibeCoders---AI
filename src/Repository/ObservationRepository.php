<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Observation;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Observation>
 */
class ObservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Observation::class);
    }

    /**
     * Zwraca obserwacje kategorii od najnowszej
     * z opcjonalnym filtrowaniem według zakresu dat.
     *
     * @return list<Observation>
     */
    public function findChronologicalByCategory(
        Category $category,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): array {
        $qb = $this->createQueryBuilder('o')
            ->andWhere('o.category = :category')
            ->setParameter('category', $category)
            ->orderBy('o.date', 'DESC')
            ->addOrderBy('o.id', 'DESC');

        if ($from !== null) {
            $qb->andWhere('o.date >= :from')
                ->setParameter('from', $from, Types::DATE_IMMUTABLE);
        }

        if ($to !== null) {
            $qb->andWhere('o.date <= :to')
                ->setParameter('to', $to, Types::DATE_IMMUTABLE);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Podsumowuje obserwacje wskazanych kategorii jednym zapytaniem: liczbę wpisów oraz pierwszą (najstarszą),
     * ostatnią (najnowszą), najmniejszą i największą wartość. Kategorie bez obserwacji nie występują w wyniku.
     * Przy tej samej dacie o kolejności decyduje id, tak samo jak na liście obserwacji.
     *
     * @param list<int> $categoryIds
     *
     * @return array<int, array{count: int, first: float, latest: float, min: float, max: float, latest_date: string}>
     */
    public function summarizeByCategoryIds(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }

        $sql = <<<'SQL'
            SELECT o.category_id AS category_id,
                   COUNT(*) AS observation_count,
                   MIN(o.value) AS min_value,
                   MAX(o.value) AS max_value,
                   MAX(o.date) AS latest_date,
                   (SELECT f.value FROM observation f WHERE f.category_id = o.category_id
                        ORDER BY f.date ASC, f.id ASC LIMIT 1) AS first_value,
                   (SELECT l.value FROM observation l WHERE l.category_id = o.category_id
                        ORDER BY l.date DESC, l.id DESC LIMIT 1) AS latest_value
            FROM observation o
            WHERE o.category_id IN (:ids)
            GROUP BY o.category_id
            SQL;

        $rows = $this->getEntityManager()->getConnection()->executeQuery(
            $sql,
            ['ids' => $categoryIds],
            ['ids' => ArrayParameterType::INTEGER]
        )->fetchAllAssociative();

        $summaries = [];
        foreach ($rows as $row) {
            $summaries[(int) $row['category_id']] = [
                'count' => (int) $row['observation_count'],
                'first' => (float) $row['first_value'],
                'latest' => (float) $row['latest_value'],
                'min' => (float) $row['min_value'],
                'max' => (float) $row['max_value'],
                'latest_date' => (string) $row['latest_date'],
            ];
        }

        return $summaries;
    }
}
