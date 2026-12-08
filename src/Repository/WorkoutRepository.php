<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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

    public function countByUser(User $user): int
    {
        return (int) $this->createQueryBuilder('w')
            ->select('COUNT(w.id)')
            ->andWhere('w.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Zwraca jedną stronę treningów użytkownika od najnowszego (data, a przy tej samej dacie id).
     *
     * @return list<Workout>
     */
    public function findPageByUser(User $user, int $offset, int $limit): array
    {
        /** @var list<Workout> $workouts */
        $workouts = $this->createQueryBuilder('w')
            ->andWhere('w.user = :user')
            ->setParameter('user', $user)
            ->orderBy('w.date', 'DESC')
            ->addOrderBy('w.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $workouts;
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
