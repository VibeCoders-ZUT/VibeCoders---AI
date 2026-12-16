<?php

namespace App\Controller;

use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;
use App\Entity\User;
use App\Service\BodyStatisticsService;
use App\Service\DateRangeService;
use App\Service\ExerciseService;
use App\Service\StatisticsDataService;
use App\Service\WorkoutStatisticsService;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class StatisticsController extends AbstractController
{
    #[Route(
        '/dashboard/statistics',
        name: 'app_statistics',
        methods: ['GET']
    )]
    public function index(
        #[CurrentUser] User $user,
        Request $request,
        ExerciseService $exerciseService,
        DateRangeService $dateRangeService,
        WorkoutStatisticsService $statisticsService,
        StatisticsDataService $dataService,
        ChartBuilderInterface $chartBuilder,
        BodyStatisticsService $bodyStatisticsService
    ): Response {
        $exercises = $exerciseService->getAvailableExercises($user);

        $exerciseId = $request->query->getInt(
            'exercise',
            ($exercises[0] ?? null)?->getId() ?? 0
        );

        $from = $request->query->getString('from');
        $to = $request->query->getString('to');

        $selectedExercise = null;
        $statistics = null;
        $workoutCount = null;
        $weeklyPoints = [];
        $bodyStatistics = [];
        $weeklyChart = null;
        $comparison = [];
        $selectedIds = [];
        $comparisonError = null;
        $error = null;

        try {
            $range = $dateRangeService->parse($from, $to);

            $bodyStatistics = $bodyStatisticsService->getStatistics(
                $user,
                $range['from'],
                $range['to']
            );

            $workoutCount = $dataService->countWorkouts(
                $user,
                $range['from'],
                $range['to']
            );
            $weeklyPoints = $dataService->getWeeklyWorkoutCounts(
                $user,
                $range['from'],
                $range['to']
            );

            $weeklyChart = $chartBuilder->createChart(
                Chart::TYPE_BAR
            );

            $weeklyChart->setData([
            'labels' => array_map(
                static fn (array $point): string =>
                (new \DateTimeImmutable($point['date']))
                ->format('d.m'),
                $weeklyPoints
            ),
            'datasets' => [
            [
            'label' => 'Liczba treningów',
            'data' => array_column($weeklyPoints, 'value'),
            'backgroundColor' => '#111113',
            'borderRadius' => 6,
            'maxBarThickness' => 48,
            ],
            ],
            ]);

            $weeklyChart->setOptions([
            'responsive' => true,
            'maintainAspectRatio' => false,
            'animation' => false,
            'plugins' => [
            'legend' => [
            'display' => false,
            ],
            ],
            'scales' => [
            'y' => [
            'beginAtZero' => true,
            'ticks' => [
                'precision' => 0,
            ],
            ],
            'x' => [
            'grid' => [
                'display' => false,
            ],
            ],
            ],
            ]);
            foreach ($exercises as $exercise) {
                if ($exercise->getId() === $exerciseId) {
                    $selectedExercise = $exercise;
                    break;
                }
            }

            if ($selectedExercise === null && $exerciseId !== 0) {
                throw new InvalidArgumentException(
                    'Wybrane ćwiczenie jest niedostępne.'
                );
            }

            if ($selectedExercise !== null) {
                $statistics = $statisticsService->getStatistics(
                    $user,
                    $exerciseId,
                    $range['from'],
                    $range['to']
                );

                // Pobranie identyfikatorów treningów do porównania.
                $query = $request->query->all();

                $rawIds = $query['compare'] ?? array_column(
                    array_slice($statistics['workouts'], 0, 2),
                    'workout_id'
                );

                if (!is_array($rawIds)) {
                    $rawIds = [];
                }

                foreach ($rawIds as $rawId) {
                    if (
                        (is_string($rawId) || is_int($rawId))
                        && ctype_digit((string) $rawId)
                        && (int) $rawId > 0
                    ) {
                        $selectedIds[] = (int) $rawId;
                    }
                }

                $selectedIds = array_values(
                    array_unique($selectedIds)
                );

                // Porównujemy wyłącznie treningi użytkownika.
                foreach ($statistics['workouts'] as $workout) {
                    if (
                        in_array(
                            $workout['workout_id'],
                            $selectedIds,
                            true
                        )
                    ) {
                        $comparison[] = $workout;
                    }
                }

                if (
                    isset($query['compare'])
                    && (
                        count($selectedIds) !== 2
                        || count($comparison) !== 2
                    )
                ) {
                    $comparisonError =
                        'Wybierz dokładnie dwa dostępne treningi.';

                    $comparison = [];
                }
            }
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }

        return $this->render('statistics/index.html.twig', [
            'exercises' => $exercises,
            'selected_exercise' => $selectedExercise,
            'statistics' => $statistics,
            'workout_count' => $workoutCount,
            'comparison' => $comparison,
            'selected_ids' => $selectedIds,
            'comparison_error' => $comparisonError,
            'filter_from' => $from,
            'filter_to' => $to,
            'error' => $error,
        'weekly_points' => $weeklyPoints,
            'body_statistics' => $bodyStatistics,
        'weekly_chart' => $weeklyChart,
        ]);
    }
}
