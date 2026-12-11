<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Observation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
     * Zwraca obserwacje w kategorii w kolejności chronologicznej (od najnowszej).
     *
     * @return list<Observation>
     */
    public function findChronologicalByCategory(Category $category): array
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.category = :category')
            ->setParameter('category', $category)
            ->orderBy('o.date', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
