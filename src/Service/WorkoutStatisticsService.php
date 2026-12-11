<?php

namespace App\Service;

use App\Entity\User;
use DateTimeImmutable;
use InvalidArgumentException;

class WorkoutStatisticsService
{
    public function __construct(
        private readonly StatisticsDataService $statisticsDataService,
        private readonly TimeSeriesChartBuilder $chartBuilder
    ) {
    }

    public function getStatistics(
        User $user,
        int $exerciseId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null
    ): array {
        if ($from !== null && $to !== null && $from > $to) {
            throw new InvalidArgumentException(
                'Nieprawidłowy zakres dat.'
            );
        }

        $workouts = $this->statisticsDataService
            ->getExerciseWorkoutResults(
                $user,
                $exerciseId,
                $from,
                $to
            );

        $points = [];
        $weights = [];
        $previousWeight = null;

        // Przygotowanie wykresu i porównania kolejnych treningów.
        foreach ($workouts as &$workout) {
            $weight = $workout['maximum_weight'];

            $points[] = [
                'date' => $workout['date'],
                'value' => $weight,
            ];

            $weights[] = $weight;

            $workout['difference'] = $previousWeight !== null
                ? round($weight - $previousWeight, 2)
                : null;

            $previousWeight = $weight;
        }

        unset($workout);

        $count = count($weights);

        $firstWeight = $weights[0] ?? null;

        $latestWeight = $count > 0
            ? $weights[$count - 1]
            : null;

        $bestWeight = $count > 0
            ? max($weights)
            : null;

        $previousWeight = $count > 1
            ? $weights[$count - 2]
            : null;

        $totalProgress = $count > 1
            ? round($latestWeight - $firstWeight, 2)
            : null;

        $lastProgress = $previousWeight !== null
            ? round($latestWeight - $previousWeight, 2)
            : null;

        return [
            'workouts' => array_reverse($workouts),
            'points' => $points,
            'chart' => $this->chartBuilder->build($points),
            'best_weight' => $bestWeight,
            'latest_weight' => $latestWeight,
            'first_weight' => $firstWeight,
            'previous_weight' => $previousWeight,
            'total_progress' => $totalProgress,
            'last_progress' => $lastProgress,
            'exercise_workout_count' => $count,
            'workout_count' => $this->statisticsDataService
                ->countWorkouts($user, $from, $to),
            'has_data' => $count > 0,
        ];
    }
}
