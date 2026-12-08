<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\Workout;
use App\Repository\WorkoutRepository;
use App\Security\Voter\OwnerVoter;
use App\Service\WorkoutService;
use App\Service\WorkoutValidationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class WorkoutController extends AbstractController
{
    #[Route('/dashboard/workouts/new', name: 'app_workout_new', methods: ['GET', 'POST'])]
    public function new(
        #[CurrentUser] User $user,
        Request $request,
        WorkoutService $workoutService
    ): Response {
        $name = '';
        $date = $workoutService->todayDateString();
        $error = null;
        $fieldErrors = [];
        $summaryItems = [];

        if ($request->isMethod('POST')) {
            $name = $request->request->getString('name');
            $date = $request->request->getString('date');

            if (!$this->isCsrfTokenValid('workout_new', $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    $workout = $workoutService->createWorkout($user, $name, $date);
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

        $hasErrors = $error !== null || $fieldErrors !== [];

        return $this->render('workout/form.html.twig', [
            'is_edit' => false,
            'workout' => null,
            'action_url' => $this->generateUrl('app_workout_new'),
            'csrf_id' => 'workout_new',
            'name' => $name,
            'date' => $date,
            'error' => $error,
            'field_errors' => $fieldErrors,
            'summary_items' => $summaryItems,
        ], $hasErrors ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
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
        WorkoutService $workoutService
    ): Response {
        $workout = $workoutRepository->find($id);
        if (!$workout instanceof Workout) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::EDIT, $workout);

        $name = (string) $workout->getName();
        $date = $workout->getDate()?->format('Y-m-d') ?? $workoutService->todayDateString();
        $error = null;
        $fieldErrors = [];
        $summaryItems = [];
        $csrfId = 'workout_edit_' . $workout->getId();

        if ($request->isMethod('POST')) {
            $name = $request->request->getString('name');
            $date = $request->request->getString('date');

            if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    $workoutService->updateWorkout($workout, $user, $name, $date);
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

        $hasErrors = $error !== null || $fieldErrors !== [];

        return $this->render('workout/form.html.twig', [
            'is_edit' => true,
            'workout' => $workout,
            'action_url' => $this->generateUrl('app_workout_edit', ['id' => $workout->getId()]),
            'csrf_id' => $csrfId,
            'name' => $name,
            'date' => $date,
            'error' => $error,
            'field_errors' => $fieldErrors,
            'summary_items' => $summaryItems,
        ], $hasErrors ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }
}
