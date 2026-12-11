<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Service\DateRangeService;
use App\Service\ExerciseService;
use App\Service\ObservationVisualizationService;
use App\Service\StatisticsDataService;
use App\Service\TimeSeriesChartBuilder;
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
        TimeSeriesChartBuilder $chartBuilder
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

        $series = [];
        $error = null;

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

                    $category = $selectedGoal->getCategory();

                    $data = $visualizationService->getVisualization(
                        $user,
                        $category,
                        $start,
                        $end
                    );

                    $series[] = [
                        'label' => $category->getName(),
                        'unit' => '',
                        'points' => $data['points'],
                        'target' => $selectedGoal->getTargetValue(),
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

        // Przygotowanie wykresu dla każdej serii danych.
        foreach ($series as &$item) {
            $item['chart'] = $chartBuilder->build($item['points']);
        }

        unset($item);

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
            'series' => $series,
            'error' => $error,
        ]);
    }
}
