<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\Workout;
use App\Repository\WorkoutRepository;
use App\Security\Voter\OwnerVoter;
use App\Service\ExerciseService;
use App\Service\FormValidationException;
use App\Service\WorkoutExerciseService;
use App\Service\WorkoutService;
use App\Service\WorkoutValidationException;
use Collator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

class WorkoutController extends AbstractController
{
    #[Route('/dashboard/workouts/new', name: 'app_workout_new', methods: ['GET', 'POST'])]
    public function new(
        #[CurrentUser] User $user,
        Request $request,
        WorkoutService $workoutService,
        WorkoutExerciseService $workoutExerciseService,
        ExerciseService $exerciseService
    ): Response {
        $name = '';
        $date = $workoutService->todayDateString();
        $exercisesData = [];
        $error = null;
        $fieldErrors = [];
        $summaryItems = [];
        $unusualWarnings = [];
        $needsUnusualConfirmation = false;

        if ($request->isMethod('POST')) {
            $name = $request->request->getString('name');
            $date = $request->request->getString('date');
            $rawExercises = $request->request->all('exercises');
            $exercisesData = $workoutExerciseService->normalizeSubmittedExercises($rawExercises, $user);
            $confirmUnusual = $request->request->getString('confirm_unusual') === '1';

            if (!$this->isCsrfTokenValid('workout_new', $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                $unusualWarnings = $workoutExerciseService->detectUnusualValues($rawExercises);

                if ($unusualWarnings !== [] && !$confirmUnusual) {
                    try {
                        $workoutService->validateSubmission($user, $name, $date, $rawExercises);
                        $needsUnusualConfirmation = true;
                    } catch (WorkoutValidationException $exception) {
                        $fieldErrors = $exception->fieldErrors;
                        $summaryItems = $exception->summaryItems;
                    }
                } else {
                    try {
                        $workout = $workoutService->createWorkout($user, $name, $date, $rawExercises);
                        $this->addFlash('workout_success', 'workout.created');

                        return $this->redirectToRoute(
                            'app_workout_edit',
                            ['id' => $workout->getId()],
                            Response::HTTP_SEE_OTHER
                        );
                    } catch (WorkoutValidationException $exception) {
                        $fieldErrors = $exception->fieldErrors;
                        $summaryItems = $exception->summaryItems;
                    }
                }
            }
        }

        return $this->renderWorkoutForm(
            $user,
            $exerciseService,
            false,
            null,
            $this->generateUrl('app_workout_new'),
            'workout_new',
            $name,
            $date,
            $exercisesData,
            $error,
            $fieldErrors,
            $summaryItems,
            $unusualWarnings,
            $needsUnusualConfirmation
        );
    }

    #[Route(
        '/dashboard/workouts/{id}/edit',
        name: 'app_workout_edit',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function edit(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        WorkoutRepository $workoutRepository,
        WorkoutService $workoutService,
        WorkoutExerciseService $workoutExerciseService,
        ExerciseService $exerciseService
    ): Response {
        $workout = $workoutRepository->find($id);
        if (!$workout instanceof Workout) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::EDIT, $workout);

        $name = (string) $workout->getName();
        $date = $workout->getDate()?->format('Y-m-d') ?? $workoutService->todayDateString();
        $exercisesData = $workoutExerciseService->extractFormExercises($workout);
        $error = null;
        $fieldErrors = [];
        $summaryItems = [];
        $unusualWarnings = [];
        $needsUnusualConfirmation = false;
        $csrfId = 'workout_edit_' . $workout->getId();

        if ($request->isMethod('POST')) {
            $name = $request->request->getString('name');
            $date = $request->request->getString('date');
            $rawExercises = $request->request->all('exercises');
            $exercisesData = $workoutExerciseService->normalizeSubmittedExercises($rawExercises, $user);
            $confirmUnusual = $request->request->getString('confirm_unusual') === '1';

            if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                $unusualWarnings = $workoutExerciseService->detectUnusualValues($rawExercises);

                if ($unusualWarnings !== [] && !$confirmUnusual) {
                    try {
                        $workoutService->validateSubmission($user, $name, $date, $rawExercises);
                        $needsUnusualConfirmation = true;
                    } catch (WorkoutValidationException $exception) {
                        $fieldErrors = $exception->fieldErrors;
                        $summaryItems = $exception->summaryItems;
                    }
                } else {
                    try {
                        $workoutService->updateWorkout($workout, $user, $name, $date, $rawExercises);
                        $this->addFlash('workout_success', 'workout.updated');

                        return $this->redirectToRoute(
                            'app_workout_edit',
                            ['id' => $workout->getId()],
                            Response::HTTP_SEE_OTHER
                        );
                    } catch (WorkoutValidationException $exception) {
                        $fieldErrors = $exception->fieldErrors;
                        $summaryItems = $exception->summaryItems;
                    }
                }
            }
        }

        return $this->renderWorkoutForm(
            $user,
            $exerciseService,
            true,
            $workout,
            $this->generateUrl('app_workout_edit', ['id' => $workout->getId()]),
            $csrfId,
            $name,
            $date,
            $exercisesData,
            $error,
            $fieldErrors,
            $summaryItems,
            $unusualWarnings,
            $needsUnusualConfirmation
        );
    }

    #[Route('/dashboard/workouts/exercises/quick-create', name: 'app_workout_quick_exercise', methods: ['POST'])]
    public function quickCreateExercise(
        #[CurrentUser] User $user,
        Request $request,
        ExerciseService $exerciseService,
        TranslatorInterface $translator
    ): JsonResponse {
        if (!$this->isCsrfTokenValid('quick_create_exercise', $request->request->getString('_csrf_token'))) {
            return new JsonResponse(
                ['error' => $translator->trans('form.expired')],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        try {
            $exercise = $exerciseService->createCustomExercise(
                $user,
                $request->request->getString('name'),
                $request->request->getString('muscle_group')
            );
        } catch (FormValidationException $exception) {
            $translatedErrors = [];
            foreach ($exception->errors as $field => $messageKey) {
                $translatedErrors[$field] = $translator->trans($messageKey);
            }

            return new JsonResponse(
                ['errors' => $translatedErrors],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        return new JsonResponse([
            'id' => $exercise->getId(),
            'name' => $exercise->getName(),
            'muscle_group' => $exercise->getMuscleGroup(),
        ], Response::HTTP_CREATED);
    }

    /**
     * @param list<array{
     *     exercise_id: int,
     *     exercise_name: string,
     *     muscle_group: ?string,
     *     sets: list<array{repetitions: string, weight: string}>
     * }> $exercisesData
     * @param array<string, string> $fieldErrors
     * @param list<array{
     *     target: string,
     *     label_key: string,
     *     label_params: array<string, mixed>,
     *     message_key: string
     * }> $summaryItems
     * @param array<string, array{
     *     type: 'weight'|'repetitions',
     *     value: string,
     *     suggested: ?string
     * }> $unusualWarnings
     */
    private function renderWorkoutForm(
        User $user,
        ExerciseService $exerciseService,
        bool $isEdit,
        ?Workout $workout,
        string $actionUrl,
        string $csrfId,
        string $name,
        string $date,
        array $exercisesData,
        ?string $error,
        array $fieldErrors,
        array $summaryItems,
        array $unusualWarnings = [],
        bool $needsUnusualConfirmation = false
    ): Response {
        $catalog = $exerciseService->getAvailableExercises($user);
        $groups = [];
        foreach ($catalog as $exercise) {
            if ($exercise->getMuscleGroup() !== null) {
                $groups[] = $exercise->getMuscleGroup();
            }
        }
        $groups = array_values(array_unique($groups));
        (new Collator('pl_PL'))->sort($groups);

        $hasErrors = $error !== null || $fieldErrors !== [];

        return $this->render('workout/form.html.twig', [
            'is_edit' => $isEdit,
            'workout' => $workout,
            'action_url' => $actionUrl,
            'csrf_id' => $csrfId,
            'name' => $name,
            'date' => $date,
            'exercises_data' => $exercisesData,
            'catalog' => $catalog,
            'muscle_groups' => $groups,
            'error' => $error,
            'field_errors' => $fieldErrors,
            'summary_items' => $summaryItems,
            'unusual_warnings' => $unusualWarnings,
            'needs_unusual_confirmation' => $needsUnusualConfirmation,
        ], $hasErrors ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }
}
