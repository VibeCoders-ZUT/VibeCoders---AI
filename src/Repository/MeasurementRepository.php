<?php

namespace App\Repository;

use Doctrine\DBAL\Types\Types;
use App\Entity\Measurement;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Measurement>
 */
class MeasurementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Measurement::class);
    }

    /**
     * Zwraca chronologiczną listę pomiarów użytkownika (od najnowszego) z opcjonalnym filtrem dat (POM-8).
     *
     * @return list<Measurement>
     */
    public function findByUser(
        User $user,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): array {
        $qb = $this->createQueryBuilder('m')
            ->andWhere('m.user = :user')
            ->setParameter('user', $user)
            ->orderBy('m.date', 'DESC')
            ->addOrderBy('m.id', 'DESC');

        if ($from !== null) {
            $qb->andWhere('m.date >= :from')
                ->setParameter('from', $from, Types::DATE_IMMUTABLE);
        }

        if ($to !== null) {
            $qb->andWhere('m.date <= :to')
                ->setParameter('to', $to, Types::DATE_IMMUTABLE);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Znajduje poprzedni zapisany pomiar masy ciała dla użytkownika względem podanej daty (BUŻ-2).
     */
    public function findPreviousWeightMeasurement(
        User $user,
        DateTimeImmutable $date,
        ?int $excludeId = null
    ): ?Measurement {
        $qb = $this->createQueryBuilder('m')
            ->andWhere('m.user = :user')
            ->andWhere('m.weight IS NOT NULL')
            ->setParameter('user', $user)
            ->orderBy('m.date', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setMaxResults(1);

        if ($excludeId !== null) {
            $qb->andWhere('m.id != :excludeId')
                ->andWhere('(m.date < :date OR (m.date = :date AND m.id < :excludeId))')
                ->setParameter('excludeId', $excludeId)
                ->setParameter('date', $date);
        } else {
            $qb->andWhere('m.date <= :date')
                ->setParameter('date', $date);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * Zwraca ostatni zapisany pomiar masy ciała użytkownika (do ostrzeżeń w formularzu).
     */
    public function findLatestWeightMeasurement(User $user, ?int $excludeId = null): ?Measurement
    {
        $qb = $this->createQueryBuilder('m')
            ->andWhere('m.user = :user')
            ->andWhere('m.weight IS NOT NULL')
            ->setParameter('user', $user)
            ->orderBy('m.date', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setMaxResults(1);

        if ($excludeId !== null) {
            $qb->andWhere('m.id != :excludeId')
                ->setParameter('excludeId', $excludeId);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }
}
