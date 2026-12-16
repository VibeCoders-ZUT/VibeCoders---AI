<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Service\DateRangeService;
use App\Service\ExerciseService;
use App\Service\GoalService;
use App\Service\ObservationVisualizationService;
use App\Service\StatisticsDataService;
use App\Service\TimeSeriesChartBuilder;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class ObservationOverviewController extends AbstractController
{
    #[Route(
        '/dashboard/observations',
        name: 'app_observation_overview',
        methods: ['GET']
    )]
    public function index(
        #[CurrentUser] User $user,
        Request $request,
        DateRangeService $dateRangeService,
        StatisticsDataService $statistics,
        CategoryRepository $categoryRepository,
        ExerciseService $exerciseService,
        ObservationVisualizationService $visualizationService,
        TimeSeriesChartBuilder $chartBuilder,
        GoalService $goalService
    ): Response {
        // Pobranie dostępnych filtrów użytkownika.
        $categories = $categoryRepository->findByUserOrdered($user);
        $exercises = $exerciseService->getAvailableExercises($user);
        $goals = $statistics->getGoals($user);

        $muscleGroups = [];

        foreach ($exercises as $exercise) {
            if ($exercise->getMuscleGroup() !== null) {
                $muscleGroups[] = $exercise->getMuscleGroup();
            }
        }

        $muscleGroups = array_values(array_unique($muscleGroups));
        (new \Collator('pl_PL'))->sort($muscleGroups);

        // Pobranie wartości formularza.
        $source = $request->query->getString('source', 'measurement');
        $measurement = $request->query->getString('measurement', 'weight');
        $exerciseId = $request->query->getInt('exercise');
        $categoryId = $request->query->getInt('category');
        $goalId = $request->query->getInt('goal');
        $muscleGroup = $request->query->getString('muscle_group');
        $from = $request->query->getString('from');
        $to = $request->query->getString('to');

        $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Warsaw'));
        $datePresets = [
            '30d' => [
                'label' => '30 dni',
                'from' => $today->modify('-29 days')->format('Y-m-d'),
                'to' => $today->format('Y-m-d'),
            ],
            '90d' => [
                'label' => '90 dni',
                'from' => $today->modify('-89 days')->format('Y-m-d'),
                'to' => $today->format('Y-m-d'),
            ],
            'year' => [
                'label' => 'Ten rok',
                'from' => $today->format('Y-01-01'),
                'to' => $today->format('Y-m-d'),
            ],
            'all' => [
                'label' => 'Cały okres',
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

        $series = [];
        $error = null;
        $emptyState = null;

        try {
            $range = $dateRangeService->parse($from, $to);

            $start = $range['from'];
            $end = $range['to'];

            switch ($source) {
                case 'measurement':
                    $points = $statistics->getMeasurementPoints(
                        $user,
                        $measurement,
                        $start,
                        $end
                    );

                    $series[] = [
                        'label' => StatisticsDataService::MEASUREMENTS[$measurement]['label'],
                        'unit' => StatisticsDataService::MEASUREMENTS[$measurement]['unit'],
                        'points' => $points,
                    ];
                    break;

                case 'exercise':
                    if ($exerciseId > 0) {
                        $availableIds = [];

                        foreach ($exercises as $exercise) {
                            $availableIds[] = $exercise->getId();
                        }

                        if (!in_array($exerciseId, $availableIds, true)) {
                            throw new InvalidArgumentException(
                                'Wybrane ćwiczenie jest niedostępne.'
                            );
                        }
                    }

                    $series = $statistics->getExerciseSeries(
                        $user,
                        $exerciseId > 0 ? $exerciseId : null,
                        null,
                        $start,
                        $end
                    );
                    break;

                case 'muscle_group':
                    if ($muscleGroup === '') {
                        if ($muscleGroups === []) {
                            $emptyState = 'muscle_group';
                            break;
                        }

                        $muscleGroup = $muscleGroups[0];
                    }

                    if (!in_array($muscleGroup, $muscleGroups, true)) {
                        throw new InvalidArgumentException(
                            'Wybierz prawidłową partię mięśniową.'
                        );
                    }

                    $series = $statistics->getExerciseSeries(
                        $user,
                        null,
                        $muscleGroup,
                        $start,
                        $end
                    );
                    break;

                case 'category':
                    if ($categoryId === 0) {
                        if ($categories === []) {
                            $emptyState = 'category';
                            break;
                        }

                        $selectedCategory = $categories[0];
                        $categoryId = (int) $selectedCategory->getId();
                    } else {
                        $selectedCategory = null;

                        foreach ($categories as $category) {
                            if ($category->getId() === $categoryId) {
                                $selectedCategory = $category;
                                break;
                            }
                        }

                        if ($selectedCategory === null) {
                            throw new InvalidArgumentException(
                                'Wybierz dostępną kategorię.'
                            );
                        }
                    }

                    $data = $visualizationService->getVisualization(
                        $user,
                        $selectedCategory,
                        $start,
                        $end
                    );

                    $series[] = [
                        'label' => $selectedCategory->getName(),
                        'unit' => '',
                        'points' => $data['points'],
                    ];
                    break;

                case 'goal':
                    if ($goalId === 0) {
                        if ($goals === []) {
                            $emptyState = 'goal';
                            break;
                        }

                        $selectedGoal = $goals[0];
                        $goalId = (int) $selectedGoal->getId();
                    } else {
                        $selectedGoal = null;

                        foreach ($goals as $goal) {
                            if ($goal->getId() === $goalId) {
                                $selectedGoal = $goal;
                                break;
                            }
                        }

                        if (
                            $selectedGoal === null
                            || $selectedGoal->getCategory() === null
                        ) {
                            throw new InvalidArgumentException(
                                'Wybierz dostępny cel.'
                            );
                        }
                    }

                    $category = $selectedGoal->getCategory();
                    if ($category === null) {
                        throw new InvalidArgumentException(
                            'Wybierz dostępny cel.'
                        );
                    }

                    $data = $visualizationService->getVisualization(
                        $user,
                        $category,
                        $start,
                        $end
                    );

                    $progressList = $goalService->buildProgress([$selectedGoal]);

                    $series[] = [
                        'label' => $category->getName(),
                        'unit' => '',
                        'points' => $data['points'],
                        'target' => $selectedGoal->getTargetValue(),
                        'goal_progress' => $progressList[0] ?? null,
                    ];
                    break;

                default:
                    throw new InvalidArgumentException(
                        'Nieprawidłowe źródło danych.'
                    );
            }
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
            $series = [];
        }

        // Przygotowanie wykresu oraz metryk podsumowujących dla każdej serii danych.
        foreach ($series as &$item) {
            $target = isset($item['target']) ? (float) $item['target'] : null;
            $item['chart'] = $chartBuilder->build($item['points'], $target);
            $item['summary'] = $this->summarizePoints($item['points']);
        }

        unset($item);

        $dateQuery = array_filter([
            'from' => $from,
            'to' => $to,
        ], static fn (string $value): bool => $value !== '');

        return $this->render('observation/overview.html.twig', [
            'categories' => $categories,
            'exercises' => $exercises,
            'goals' => $goals,
            'muscle_groups' => $muscleGroups,
            'measurements' => StatisticsDataService::MEASUREMENTS,
            'source' => $source,
            'selected_measurement' => $measurement,
            'selected_exercise' => $exerciseId,
            'selected_category' => $categoryId,
            'selected_goal' => $goalId,
            'selected_muscle_group' => $muscleGroup,
            'filter_from' => $from,
            'filter_to' => $to,
            'date_query' => $dateQuery,
            'date_presets' => $datePresets,
            'active_preset' => $activePreset,
            'empty_state' => $emptyState,
            'series' => $series,
            'error' => $error,
        ]);
    }

    /**
     * @param list<array{date: string, value: int|float}> $points
     *
     * @return array{
     *     count: int,
     *     first_date: string,
     *     latest_date: string,
     *     latest_value: float,
     *     delta: float|null,
     *     min: float,
     *     max: float
     * }|null
     */
    private function summarizePoints(array $points): ?array
    {
        if ($points === []) {
            return null;
        }

        usort($points, static fn (array $left, array $right): int => $left['date'] <=> $right['date']);

        $values = array_map(static fn (array $point): float => (float) $point['value'], $points);
        $first = $points[0];
        $latest = $points[count($points) - 1];

        return [
            'count' => count($points),
            'first_date' => $first['date'],
            'latest_date' => $latest['date'],
            'latest_value' => (float) $latest['value'],
            'delta' => count($points) >= 2 ? round((float) $latest['value'] - (float) $first['value'], 2) : null,
            'min' => min($values),
            'max' => max($values),
        ];
    }
}
