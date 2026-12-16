<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\Workout;
use App\Repository\WorkoutRepository;
use App\Security\Voter\OwnerVoter;
use App\Service\DateRangeService;
use App\Service\WorkoutHistoryService;
use App\Service\WorkoutService;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class WorkoutHistoryController extends AbstractController
{
    #[Route('/dashboard/workouts', name: 'app_workout_history', methods: ['GET'])]
    public function index(
        #[CurrentUser] User $user,
        Request $request,
        WorkoutHistoryService $historyService,
        DateRangeService $dateRangeService
    ): Response {
        $search = trim($request->query->getString('q'));
        $from = $request->query->getString('from');
        $to = $request->query->getString('to');
        $filterError = null;
        $range = ['from' => null, 'to' => null];

        try {
            $range = $dateRangeService->parse($from, $to);
        } catch (InvalidArgumentException $exception) {
            $filterError = $exception->getMessage();
        }

        $filterParams = array_filter([
            'q' => $search,
            'from' => $from,
            'to' => $to,
        ], static fn (string $value): bool => $value !== '');

        return $this->render('workout/history.html.twig', [
            'history' => $filterError === null
                ? $historyService->getPage(
                    $user,
                    $this->requestedPage($request),
                    $search !== '' ? $search : null,
                    $range['from'],
                    $range['to']
                )
                : [
                    'items' => [],
                    'page' => 1,
                    'pages' => 1,
                    'total' => 0,
                    'per_page' => WorkoutHistoryService::PER_PAGE,
                    'first' => 0,
                    'last' => 0,
                ],
            'filter_search' => $search,
            'filter_from' => $from,
            'filter_to' => $to,
            'filter_error' => $filterError,
            'filter_params' => $filterParams,
            'has_filters' => $filterParams !== [],
        ]);
    }

    #[Route('/dashboard/workouts/{id}', name: 'app_workout_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, WorkoutRepository $workoutRepository): Response
    {
        $workout = $workoutRepository->findDetailed($id);
        if (!$workout instanceof Workout) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::VIEW, $workout);

        return $this->render('workout/show.html.twig', ['workout' => $workout]);
    }

    /**
     * GET pokazuje okno potwierdzenia nad historią lub podglądem treningu, POST usuwa trening razem z jego
     * ćwiczeniami i seriami (TRE-6, DAN-4, UŻY-7).
     */
    #[Route(
        '/dashboard/workouts/{id}/delete',
        name: 'app_workout_delete',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function delete(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        WorkoutRepository $workoutRepository,
        WorkoutService $workoutService,
        WorkoutHistoryService $historyService
    ): Response {
        $workout = $workoutRepository->findDetailed($id);
        if (!$workout instanceof Workout) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::DELETE, $workout);

        $fromHistory = ($request->query->all()['from'] ?? null) === 'history';
        $page = $this->requestedPage($request);
        $csrfId = 'workout_delete_' . $workout->getId();
        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                $workoutService->deleteWorkout($workout);
                $this->addFlash('workout_success', 'workout.deleted');

                return $this->redirectToRoute(
                    'app_workout_history',
                    $fromHistory ? ['page' => $page] : [],
                    Response::HTTP_SEE_OTHER
                );
            }
        }

        $context = $fromHistory ? ['from' => 'history', 'page' => $page] : [];
        $parameters = [
            'workout' => $workout,
            'from_history' => $fromHistory,
            'csrf_id' => $csrfId,
            'delete_error' => $error,
            'action_url' => $this->generateUrl('app_workout_delete', ['id' => $workout->getId()] + $context),
            'cancel_url' => $fromHistory
                ? $this->generateUrl('app_workout_history', ['page' => $page])
                : $this->generateUrl('app_workout_show', ['id' => $workout->getId()]),
        ];
        if ($fromHistory) {
            $parameters['history'] = $historyService->getPage($user, $page);
        }

        return $this->render(
            'workout/delete.html.twig',
            $parameters,
            $error !== null ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null
        );
    }

    /**
     * Czyta numer strony z adresu. Wartość spoza liczb całkowitych (np. „abc” czy tablica) daje pierwszą stronę,
     * a nie błąd 400, bo użytkownik mógł po prostu ręcznie zmienić adres.
     */
    private function requestedPage(Request $request): int
    {
        $raw = $request->query->all()['page'] ?? null;
        if (!is_string($raw)) {
            return 1;
        }

        $page = filter_var($raw, FILTER_VALIDATE_INT);

        return $page === false ? 1 : $page;
    }
}
