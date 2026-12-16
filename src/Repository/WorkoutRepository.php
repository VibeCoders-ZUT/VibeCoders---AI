<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Workout>
 */
class WorkoutRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Workout::class);
    }

    /**
     * Wczytuje trening razem z ćwiczeniami i seriami jednym zapytaniem, żeby podgląd nie wykonywał zapytań w pętli.
     */
    public function findDetailed(int $id): ?Workout
    {
        return $this->createQueryBuilder('w')
            ->addSelect('we', 'ex', 'es')
            ->leftJoin('w.workoutExercises', 'we')
            ->leftJoin('we.exercise', 'ex')
            ->leftJoin('we.exerciseSets', 'es')
            ->andWhere('w.id = :id')
            ->setParameter('id', $id)
            ->orderBy('we.id', 'ASC')
            ->addOrderBy('es.setNumber', 'ASC')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countByUser(
        User $user,
        ?string $search = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): int {
        $query = $this->createQueryBuilder('w')
            ->select('COUNT(w.id)')
            ->andWhere('w.user = :user')
            ->setParameter('user', $user);

        $this->applyHistoryFilters($query, $search, $from, $to);

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    /**
     * @return list<array{id: int, date: DateTimeImmutable, name: string}>
     */
    public function findReportHistory(
        User $user,
        ?DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $offset,
        int $limit
    ): array {
        $query = $this->createQueryBuilder('w')
            ->select('w.id', 'w.date', 'w.name')
            ->andWhere('w.user = :user')
            ->andWhere('w.date <= :to')
            ->setParameter('user', $user)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->orderBy('w.date', 'ASC')
            ->addOrderBy('w.id', 'ASC');

        if ($from !== null) {
            $query->andWhere('w.date >= :from')->setParameter('from', $from, Types::DATE_IMMUTABLE);
        }

        return $query->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getArrayResult();
    }

    /**
     * Zwraca jedną stronę treningów użytkownika od najnowszego (data, a przy tej samej dacie id).
     *
     * @return list<Workout>
     */
    public function findPageByUser(
        User $user,
        int $offset,
        int $limit,
        ?DateTimeImmutable $through = null,
        ?string $search = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): array {
        $query = $this->createQueryBuilder('w')
            ->andWhere('w.user = :user')
            ->setParameter('user', $user)
            ->orderBy('w.date', 'DESC')
            ->addOrderBy('w.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($through !== null) {
            $query->andWhere('w.date <= :through')->setParameter('through', $through, Types::DATE_IMMUTABLE);
        }

        $this->applyHistoryFilters($query, $search, $from, $to);

        return $query->getQuery()->getResult();
    }

    private function applyHistoryFilters(
        \Doctrine\ORM\QueryBuilder $query,
        ?string $search,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to
    ): void {
        if ($search !== null && trim($search) !== '') {
            $query
                ->andWhere('LOWER(w.name) LIKE :search')
                ->setParameter('search', '%' . mb_strtolower(trim($search)) . '%');
        }

        if ($from !== null) {
            $query->andWhere('w.date >= :filter_from')->setParameter('filter_from', $from, Types::DATE_IMMUTABLE);
        }

        if ($to !== null) {
            $query->andWhere('w.date <= :filter_to')->setParameter('filter_to', $to, Types::DATE_IMMUTABLE);
        }
    }

    /**
     * Liczy ćwiczenia, serie i objętość dla podanych treningów jednym zapytaniem, bez ładowania wszystkich serii.
     *
     * @param list<int> $workoutIds
     * @return array<int, array{exercise_count: int, set_count: int, volume: float}>
     */
    public function summarizeByIds(array $workoutIds): array
    {
        if ($workoutIds === []) {
            return [];
        }

        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select(
                'IDENTITY(we.workout) AS workout_id',
                'COUNT(DISTINCT we.id) AS exercise_count',
                'COUNT(es.id) AS set_count',
                'COALESCE(SUM(es.repetitions * es.weight), 0) AS volume'
            )
            ->from(WorkoutExercise::class, 'we')
            ->leftJoin('we.exerciseSets', 'es')
            ->andWhere('we.workout IN (:ids)')
            ->setParameter('ids', $workoutIds)
            ->groupBy('we.workout')
            ->getQuery()
            ->getArrayResult();

        $summaries = [];
        foreach ($rows as $row) {
            $summaries[(int) $row['workout_id']] = [
                'exercise_count' => (int) $row['exercise_count'],
                'set_count' => (int) $row['set_count'],
                'volume' => (float) $row['volume'],
            ];
        }

        return $summaries;
    }

//    /**
//     * @return Workout[] Returns an array of Workout objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('w')
//            ->andWhere('w.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('w.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Workout
//    {
//        return $this->createQueryBuilder('w')
//            ->andWhere('w.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
