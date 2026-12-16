<?php

namespace App\Repository;

use App\Entity\Goal;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Goal>
 */
class GoalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Goal::class);
    }

    /**
     * Zwraca cele użytkownika z kategoriami, od najbliższego terminu (przy tym samym terminie decyduje id).
     *
     * @return list<Goal>
     */
    public function findByUserOrdered(User $user): array
    {
        /** @var list<Goal> $goals */
        $goals = $this->createQueryBuilder('g')
            ->addSelect('c')
            ->innerJoin('g.category', 'c')
            ->andWhere('c.user = :user')
            ->setParameter('user', $user)
            ->orderBy('g.deadline', 'ASC')
            ->addOrderBy('g.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $goals;
    }

//    /**
//     * @return Goal[] Returns an array of Goal objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('g')
//            ->andWhere('g.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('g.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Goal
//    {
//        return $this->createQueryBuilder('g')
//            ->andWhere('g.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
