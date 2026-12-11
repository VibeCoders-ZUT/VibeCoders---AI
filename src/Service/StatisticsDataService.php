<?php

namespace App\Service;

use App\Entity\Goal;
use App\Entity\ExerciseSet;
use App\Entity\User;
use App\Repository\MeasurementRepository;
use DateTimeImmutable;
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

            if ($date instanceof \DateTimeInterface) {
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
}
