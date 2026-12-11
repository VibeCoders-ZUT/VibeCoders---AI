<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Observation;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
}
