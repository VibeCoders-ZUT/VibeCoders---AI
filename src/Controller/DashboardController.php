<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\MeasurementRepository;
use App\Repository\WorkoutRepository;
use App\Service\FormValidationException;
use App\Service\GoalService;
use App\Service\StatisticsDataService;
use App\Service\UserDeletionService;
use App\Service\UserProfileService;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class DashboardController extends AbstractController
{
    #[Route('/dashboard', name: 'app_dashboard', methods: ['GET'])]
    public function index(
        #[CurrentUser] User $user,
        WorkoutRepository $workouts,
        MeasurementRepository $measurements,
        StatisticsDataService $statistics,
        GoalService $goalService
    ): Response {
        $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Warsaw'));
        $latestWorkout = $workouts->findPageByUser($user, 0, 1, through: $today)[0] ?? null;

        $recentEntities = $workouts->findPageByUser($user, 0, 5, through: $today);
        $recentIds = array_map(static fn ($workout): int => (int) $workout->getId(), $recentEntities);
        $summaries = $workouts->summarizeByIds($recentIds);
        $emptySummary = ['exercise_count' => 0, 'set_count' => 0, 'volume' => 0.0];
        $recentWorkouts = [];
        foreach ($recentEntities as $workout) {
            $recentWorkouts[] = ['workout' => $workout] + ($summaries[(int) $workout->getId()] ?? $emptySummary);
        }

        $goalsList = $goalService->listForUser($user);

        return $this->render('dashboard/index.html.twig', [
            'today' => $today,
            'latest_workout' => $latestWorkout,
            'monthly_workout_count' => $statistics->countWorkouts(
                $user,
                $today->modify('first day of this month'),
                $today
            ),
            'latest_weight' => $measurements->findLatestWeightMeasurement($user),
            'recent_workouts' => $recentWorkouts,
            'active_goals' => array_slice($goalsList['active'], 0, 4),
        ]);
    }

    #[Route('/dashboard/profile', name: 'app_profile_edit', methods: ['GET', 'POST'])]
    public function editProfile(
        #[CurrentUser] User $user,
        Request $request,
        UserProfileService $profileService
    ): Response {
        $email = $user->getUserIdentifier();
        $error = null;
        $fieldErrors = [];

        if ($request->isMethod('POST')) {
            $email = $request->request->getString('email');
            $csrfToken = $request->request->getString('_csrf_token');

            if (!$this->isCsrfTokenValid('edit_profile', $csrfToken)) {
                $error = 'form.expired';
            } else {
                try {
                    $newPassword = $request->request->getString('new_password');
                    $newPasswordConfirmation = $request->request->has('new_password_confirmation')
                        ? $request->request->getString('new_password_confirmation')
                        : null;
                    $profileService->updateProfile(
                        $user,
                        $email,
                        $request->request->getString('current_password'),
                        $newPassword,
                        $newPasswordConfirmation
                    );

                    $this->addFlash('profile_success', 'profile.saved');

                    return $this->redirectToRoute('app_profile_edit', status: Response::HTTP_SEE_OTHER);
                } catch (FormValidationException $exception) {
                    $fieldErrors = $exception->errors;
                }
            }
        }

        return $this->render('dashboard/profile.html.twig', [
            'email' => $email,
            'error' => $error,
            // Przekazuje do Twiga błędy przypisane do konkretnych pól formularza.
            'field_errors' => $fieldErrors,
        ], $error || $fieldErrors ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }
//dodanie funckji delete profile
    // GET otwiera okno usuwania konta, a POST obsługuje wysłany formularz.
    #[Route('/dashboard/profile/delete', name: 'app_profile_delete', methods: ['GET', 'POST'])]
    public function deleteProfile(
        #[CurrentUser] User $user,
        Request $request,
        UserDeletionService $deletionService,
        TokenStorageInterface $tokenStorage
    ): Response {
        $error = null;
        $fieldErrors = [];
        $confirmed = false;
        if ($request->isMethod('POST')) {
            $confirmed = $request->request->getString('confirmed') === '1';
            // Sprawdzamy token CSRF przed zmianą danych profilu.
            if (!$this->isCsrfTokenValid('delete_account', $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    // Serwis sprawdza hasło i potwierdzenie, a potem usuwa konto i powiązane dane.
                    $deletionService->deleteAccount($user, $request->request->getString('password'), $confirmed);
                } catch (FormValidationException $exception) {
                    $fieldErrors = $exception->errors;
                } catch (\InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                }
                // Po udanym usunięciu kończy sesję i przekierowuje do logowania z potwierdzeniem.
                if ($error === null && $fieldErrors === []) {
                    $tokenStorage->setToken(null);
                    $request->getSession()->invalidate();
                    $this->addFlash('account_success', 'deletion.success');

                    return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
                }
            }
        }
    // Przekazuje do okna stan checkboxa i błędy do wyświetlenia przy polach.
        return $this->render('dashboard/delete_profile.html.twig', [
            'email' => $user->getUserIdentifier(),
            'confirmed' => $confirmed,
            'delete_error' => $error,
            'delete_field_errors' => $fieldErrors,
        ], $error || $fieldErrors ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }
}
