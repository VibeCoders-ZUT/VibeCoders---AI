<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\WorkoutRepository;
use App\Service\BodyStatisticsService;
use App\Service\DateRangeService;
use App\Service\ExerciseService;
use App\Service\FormValidationException;
use App\Service\StatisticsDataService;
use App\Service\WorkoutHistoryService;
use App\Service\WorkoutStatisticsService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

class StatisticsController extends AbstractController
{
    #[Route(
        '/dashboard/statistics',
        name: 'app_statistics',
        methods: ['GET']
    )]
    #[Route(
        '/dashboard/statistics/report',
        name: 'app_statistics_report',
        defaults: ['report' => true],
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
        BodyStatisticsService $bodyStatisticsService,
        WorkoutRepository $workouts,
        bool $report = false
    ): Response {
        $exercises = $exerciseService->getAvailableExercises($user);

        $exerciseId = $request->query->getInt(
            'exercise',
            ($exercises[0] ?? null)?->getId() ?? 0
        );

        $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Warsaw'));
        $from = $request->query->getString(
            'from',
            $report ? $today->modify('first day of this month')->format('Y-m-d') : ''
        );
        $to = $request->query->getString('to', $report ? $today->format('Y-m-d') : '');

        $selectedExercise = null;
        $statistics = null;
        $workoutCount = null;
        $weeklyPoints = [];
        $weeklyChart = null;
        $comparison = [];
        $selectedIds = [];
        $comparisonError = null;
        $error = null;
        $fieldErrors = [];
        $measurementSeries = [];
        $history = [];
        $pagination = null;

        try {
            $range = $dateRangeService->parse($from, $to);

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

            $workoutThrough = $range['to'] === null || $range['to'] > $today ? $today : $range['to'];
            $workoutCount = $dataService->countWorkouts($user, $range['from'], $workoutThrough);

            $measurementSeries = $bodyStatisticsService->getStatistics($user, $range['from'], $range['to']);

            if ($report) {
                $limit = WorkoutHistoryService::PER_PAGE;
                $pages = max(1, (int) ceil($workoutCount / $limit));
                $requestedPage = filter_var($request->query->all()['page'] ?? null, FILTER_VALIDATE_INT);
                $page = min($pages, max(1, $requestedPage ?: 1));
                $offset = ($page - 1) * $limit;
                $history = $workouts->findReportHistory($user, $range['from'], $workoutThrough, $offset, $limit);
                $pagination = [
                    'page' => $page,
                    'pages' => $pages,
                    'total' => $workoutCount,
                    'per_page' => $limit,
                    'first' => $history === [] ? 0 : $offset + 1,
                    'last' => $offset + count($history),
                ];
            } else {
                $weeklyPoints = $dataService->getWeeklyWorkoutCounts($user, $range['from'], $workoutThrough);
                if (array_sum(array_column($weeklyPoints, 'value')) > 0) {
                    $weeklyChart = $this->buildWeeklyChart($chartBuilder, $weeklyPoints);
                }
            }

            if ($selectedExercise !== null && ($range['from'] === null || $range['from'] <= $workoutThrough)) {
                $statistics = $statisticsService->getStatistics($user, $exerciseId, $range['from'], $workoutThrough);
            }

            if (!$report && $statistics !== null) {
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
        } catch (FormValidationException $exception) {
            $fieldErrors = $exception->errors;
            $error = $exception->getMessage();
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }

        $datePresets = [
            '30d' => [
                'label' => 'statistics.preset.30d',
                'from' => $today->modify('-29 days')->format('Y-m-d'),
                'to' => $today->format('Y-m-d'),
            ],
            '90d' => [
                'label' => 'statistics.preset.90d',
                'from' => $today->modify('-89 days')->format('Y-m-d'),
                'to' => $today->format('Y-m-d'),
            ],
            '180d' => [
                'label' => 'statistics.preset.180d',
                'from' => $today->modify('-179 days')->format('Y-m-d'),
                'to' => $today->format('Y-m-d'),
            ],
            'all' => [
                'label' => 'statistics.preset.all',
                'from' => '',
                'to' => '',
            ],
        ];

        $activePreset = 'custom';
        foreach ($datePresets as $key => $preset) {
            if ($from === $preset['from'] && $to === $preset['to']) {
                $activePreset = $key;
                break;
            }
        }

        return $this->render($report ? 'statistics/report.html.twig' : 'statistics/index.html.twig', [
            'exercises' => $exercises,
            'selected_exercise' => $selectedExercise,
            'statistics' => $statistics,
            'workout_count' => $workoutCount,
            'comparison' => $comparison,
            'selected_ids' => $selectedIds,
            'comparison_error' => $comparisonError,
            'filter_from' => $from,
            'filter_to' => $to,
            'today' => $today,
            'date_presets' => $datePresets,
            'active_preset' => $activePreset,
            'error' => $error,
            'field_errors' => $fieldErrors,
            'weekly_points' => $weeklyPoints,
            'weekly_chart' => $weeklyChart,
            'measurement_series' => $measurementSeries,
            'history' => $history,
            'pagination' => $pagination,
            'report_results' => $report
                ? array_column($statistics['workouts'] ?? [], 'maximum_weight', 'workout_id')
                : [],
            'is_report' => $report,
        ]);
    }

    private function buildWeeklyChart(ChartBuilderInterface $chartBuilder, array $points): Chart
    {
        $chart = $chartBuilder->createChart(Chart::TYPE_BAR);
        $chart->setData([
            'labels' => array_map(
                static fn (array $point): string => (new DateTimeImmutable($point['date']))->format('d.m'),
                $points
            ),
            'datasets' => [[
                'label' => 'Liczba treningów',
                'data' => array_column($points, 'value'),
                'backgroundColor' => '#111113',
                'borderRadius' => 6,
                'maxBarThickness' => 48,
            ]],
        ]);
        $chart->setOptions([
            'responsive' => true,
            'maintainAspectRatio' => false,
            'animation' => false,
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]],
                'x' => ['grid' => ['display' => false]],
            ],
        ]);

        return $chart;
    }
}
