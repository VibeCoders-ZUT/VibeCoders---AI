<?php

namespace App\Service;

use App\Entity\ExerciseSet;
use App\Entity\Goal;
use App\Entity\User;
use App\Entity\Workout;
use App\Repository\MeasurementRepository;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

class StatisticsDataService
{
    public const MEASUREMENTS = [
        'weight' => ['label' => 'Masa ciała', 'unit' => 'kg'],
        'arm' => ['label' => 'Obwód ramienia', 'unit' => 'cm'],
        'chest' => ['label' => 'Obwód klatki piersiowej', 'unit' => 'cm'],
        'waist' => ['label' => 'Obwód talii', 'unit' => 'cm'],
        'thigh' => ['label' => 'Obwód uda', 'unit' => 'cm'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MeasurementRepository $measurementRepository
    ) {
    }

    /**
     * Pobiera wartości wybranego pomiaru ciała.
     */
    public function getMeasurementPoints(
        User $user,
        string $measurement,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): array {
        if (!isset(self::MEASUREMENTS[$measurement])) {
            throw new InvalidArgumentException(
                'Nieprawidłowy rodzaj pomiaru.'
            );
        }

        $measurements = $this->measurementRepository
            ->findByUser($user, $from, $to);

        $points = [];

        foreach ($measurements as $item) {
            $value = match ($measurement) {
                'weight' => $item->getWeight(),
                'arm' => $item->getArm(),
                'chest' => $item->getChest(),
                'waist' => $item->getWaist(),
                'thigh' => $item->getThigh(),
            };

            if ($value === null || $item->getDate() === null) {
                continue;
            }

            $points[] = [
                'date' => $item->getDate()->format('Y-m-d'),
                'value' => $value,
            ];
        }

        usort(
            $points,
            static fn (array $a, array $b): int =>
                $a['date'] <=> $b['date']
        );

        return $points;
    }

    /**
     * @return array<string, list<array{date: string, value: float}>>
     */
    public function getMeasurementSeries(User $user, ?DateTimeImmutable $from, ?DateTimeImmutable $to): array
    {
        $series = array_fill_keys(array_keys(self::MEASUREMENTS), []);
        $measurements = array_reverse($this->measurementRepository->findByUser($user, $from, $to));

        foreach ($measurements as $measurement) {
            $date = $measurement->getDate()?->format('Y-m-d');
            if ($date === null) {
                continue;
            }

            $values = [
                'weight' => $measurement->getWeight(),
                'arm' => $measurement->getArm(),
                'chest' => $measurement->getChest(),
                'waist' => $measurement->getWaist(),
                'thigh' => $measurement->getThigh(),
            ];

            foreach ($values as $key => $value) {
                if ($value !== null) {
                    $series[$key][] = ['date' => $date, 'value' => $value];
                }
            }
        }

        return $series;
    }

    /**
     * Pobiera maksymalne obciążenie ćwiczeń
     * w poszczególnych dniach.
     */
    public function getExerciseSeries(
        User $user,
        ?int $exerciseId = null,
        ?string $muscleGroup = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): array {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select(
                'e.id AS exercise_id',
                'e.name AS exercise_name',
                'w.date AS workout_date',
                'MAX(s.weight) AS maximum_weight'
            )
            ->from(ExerciseSet::class, 's')
            ->innerJoin('s.workoutExercise', 'we')
            ->innerJoin('we.workout', 'w')
            ->innerJoin('we.exercise', 'e')
            ->andWhere('w.user = :user')
            ->andWhere('(e.user IS NULL OR e.user = :user)')
            ->setParameter('user', $user);

        if ($exerciseId !== null) {
            $qb->andWhere('e.id = :exerciseId')
                ->setParameter('exerciseId', $exerciseId);
        }

        if ($muscleGroup !== null) {
            $qb->andWhere('e.muscleGroup = :muscleGroup')
                ->setParameter('muscleGroup', $muscleGroup);
        }

        if ($from !== null) {
            $qb->andWhere('w.date >= :from')
                ->setParameter('from', $from, Types::DATE_IMMUTABLE);
        }

        if ($to !== null) {
            $qb->andWhere('w.date <= :to')
                ->setParameter('to', $to, Types::DATE_IMMUTABLE);
        }

        $results = $qb
            ->groupBy('e.id, e.name, w.date')
            ->orderBy('e.name', 'ASC')
            ->addOrderBy('w.date', 'ASC')
            ->getQuery()
            ->getArrayResult();

        $series = [];

        foreach ($results as $row) {
            $id = (int) $row['exercise_id'];
            $date = $row['workout_date'];

            if ($date instanceof DateTimeInterface) {
                $date = $date->format('Y-m-d');
            }

            if (!isset($series[$id])) {
                $series[$id] = [
                    'id' => $id,
                    'label' => $row['exercise_name'],
                    'unit' => 'kg',
                    'points' => [],
                ];
            }

            $series[$id]['points'][] = [
                'date' => (string) $date,
                'value' => (float) $row['maximum_weight'],
            ];
        }

        return array_values($series);
    }

    /**
     * Pobiera cele należące do kategorii użytkownika.
     *
     * @return list<Goal>
     */
    public function getGoals(User $user): array
    {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('g', 'c')
            ->from(Goal::class, 'g')
            ->innerJoin('g.category', 'c')
            ->andWhere('c.user = :user')
            ->setParameter('user', $user)
            ->orderBy('g.deadline', 'ASC')
            ->addOrderBy('g.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Zwraca liczbę treningów użytkownika w wybranym okresie.
     */
    public function countWorkouts(
        User $user,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): int {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select('COUNT(w.id)')
            ->from(Workout::class, 'w')
            ->andWhere('w.user = :user')
            ->setParameter('user', $user);

        if ($from !== null) {
            $qb->andWhere('w.date >= :from')
                ->setParameter('from', $from, Types::DATE_IMMUTABLE);
        }

        if ($to !== null) {
            $qb->andWhere('w.date <= :to')
                ->setParameter('to', $to, Types::DATE_IMMUTABLE);
        }

        return (int) $qb
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Pobiera wyniki wybranego ćwiczenia
     * z poszczególnych treningów.
     */
    public function getExerciseWorkoutResults(
        User $user,
        int $exerciseId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): array {
        $qb = $this->entityManager
            ->createQueryBuilder()
            ->select(
                'w.id AS workout_id',
                'w.name AS workout_name',
                'w.date AS workout_date',
                's.weight AS weight',
                'MAX(s.repetitions) AS best_repetitions',
                'COUNT(s.id) AS set_count',
                'SUM(s.repetitions) AS repetitions',
                'SUM(s.weight * s.repetitions) AS volume'
            )
            ->from(ExerciseSet::class, 's')
            ->innerJoin('s.workoutExercise', 'we')
            ->innerJoin('we.workout', 'w')
            ->innerJoin('we.exercise', 'e')
            ->andWhere('w.user = :user')
            ->andWhere('(e.user IS NULL OR e.user = :user)')
            ->andWhere('e.id = :exerciseId')
            ->setParameter('user', $user)
            ->setParameter('exerciseId', $exerciseId);

        if ($from !== null) {
            $qb->andWhere('w.date >= :from')
                ->setParameter('from', $from, Types::DATE_IMMUTABLE);
        }

        if ($to !== null) {
            $qb->andWhere('w.date <= :to')
                ->setParameter('to', $to, Types::DATE_IMMUTABLE);
        }

        $results = $qb
            ->groupBy('w.id, w.name, w.date, s.weight')
            ->orderBy('w.date', 'ASC')
            ->addOrderBy('w.id', 'ASC')
            ->addOrderBy('s.weight', 'DESC')
            ->getQuery()
            ->getArrayResult();

        $workouts = [];

        foreach ($results as $row) {
            $id = (int) $row['workout_id'];
            $date = $row['workout_date'];

            if ($date instanceof DateTimeInterface) {
                $date = $date->format('Y-m-d');
            }

            // Pierwszy rekord treningu zawiera największy ciężar.
            if (!isset($workouts[$id])) {
                $workouts[$id] = [
                    'workout_id' => $id,
                    'workout_name' => $row['workout_name'],
                    'date' => (string) $date,
                    'maximum_weight' => (float) $row['weight'],
                    'best_set_repetitions' =>
                        (int) $row['best_repetitions'],
                    'set_count' => 0,
                    'repetitions' => 0,
                    'volume' => 0.0,
                ];
            }

            // Sumowanie wyników wszystkich serii treningu.
            $workouts[$id]['set_count'] +=
                (int) $row['set_count'];

            $workouts[$id]['repetitions'] +=
                (int) $row['repetitions'];

            $workouts[$id]['volume'] +=
                (float) $row['volume'];
        }

        return array_values($workouts);
    }

    /**
     * Zwraca liczbę treningów w ostatnich 12 tygodniach
     * z uwzględnieniem wybranego okresu.
     */
    public function getWeeklyWorkoutCounts(
        User $user,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): array {
        $end = $to ?? new DateTimeImmutable(
            'today',
            new DateTimeZone('Europe/Warsaw')
        );

        $lastMonday = $end->modify('monday this week');
        $firstMonday = $lastMonday->modify('-11 weeks');

        $weeks = [];

        for ($i = 0; $i < 12; $i++) {
            $monday = $firstMonday->modify('+' . $i . ' weeks');

            $weeks[$monday->format('Y-m-d')] = 0;
        }

        $start = $from !== null && $from > $firstMonday
            ? $from
            : $firstMonday;

        if ($start <= $end) {
            $results = $this->entityManager
                ->createQueryBuilder()
                ->select(
                    'w.date AS workout_date',
                    'COUNT(w.id) AS workout_count'
                )
                ->from(Workout::class, 'w')
                ->andWhere('w.user = :user')
                ->andWhere('w.date >= :from')
                ->andWhere('w.date <= :to')
                ->setParameter('user', $user)
                ->setParameter('from', $start, Types::DATE_IMMUTABLE)
                ->setParameter('to', $end, Types::DATE_IMMUTABLE)
                ->groupBy('w.date')
                ->getQuery()
                ->getArrayResult();

            foreach ($results as $row) {
                $date = $row['workout_date'];

                if ($date instanceof DateTimeInterface) {
                    $date = DateTimeImmutable::createFromInterface($date);
                } else {
                    $date = new DateTimeImmutable((string) $date);
                }

                $key = $date
                    ->modify('monday this week')
                    ->format('Y-m-d');

                if (isset($weeks[$key])) {
                    $weeks[$key] += (int) $row['workout_count'];
                }
            }
        }

        $points = [];

        foreach ($weeks as $date => $count) {
            $monday = new DateTimeImmutable($date);
            $sunday = $monday->modify('+6 days');

            if ($from !== null && $sunday < $from) {
                continue;
            }

            $points[] = [
                'date' => $date,
                'value' => $count,
            ];
        }

        return $points;
    }
}
