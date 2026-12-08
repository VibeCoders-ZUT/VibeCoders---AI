<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\WorkoutHistoryService;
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
        WorkoutHistoryService $historyService
    ): Response {
        return $this->render('workout/history.html.twig', [
            'history' => $historyService->getPage($user, $this->requestedPage($request)),
        ]);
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
