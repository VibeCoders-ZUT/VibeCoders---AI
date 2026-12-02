<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\UserDeletionService;
use App\Service\UserProfileService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class DashboardController extends AbstractController
{
    #[Route('/dashboard', name: 'app_dashboard', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('dashboard/index.html.twig');
    }

    #[Route('/dashboard/profile', name: 'app_profile_edit', methods: ['GET', 'POST'])]
    public function editProfile(
        #[CurrentUser] User $user,
        Request $request,
        UserProfileService $profileService
    ): Response {
        $email = $user->getUserIdentifier();
        $error = null;

        if ($request->isMethod('POST')) {
            $email = $request->request->getString('email');
            $csrfToken = $request->request->getString('_csrf_token');

            if (!$this->isCsrfTokenValid('edit_profile', $csrfToken)) {
                $error = 'form.expired';
            } else {
                try {
                    $profileService->updateProfile(
                        $user,
                        $email,
                        $request->request->getString('current_password'),
                        $request->request->getString('new_password')
                    );

                    $this->addFlash('profile_success', 'profile.saved');

                    return $this->redirectToRoute('app_profile_edit', status: Response::HTTP_SEE_OTHER);
                } catch (\InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                }
            }
        }

        return $this->render('dashboard/profile.html.twig', [
            'email' => $email,
            'error' => $error,
        ]);
    }

    #[Route('/dashboard/profile/delete', name: 'app_profile_delete', methods: ['GET', 'POST'])]
    public function deleteProfile(
        #[CurrentUser] User $user,
        Request $request,
        UserDeletionService $deletionService,
        TokenStorageInterface $tokenStorage
    ): Response {
        $error = null;
        $confirmed = false;

        if ($request->isMethod('POST')) {
            $confirmed = $request->request->getString('confirmed') === '1';

            if (!$this->isCsrfTokenValid('delete_account', $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    $deletionService->deleteAccount($user, $request->request->getString('password'), $confirmed);
                } catch (\InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                }

                if ($error === null) {
                    $tokenStorage->setToken(null);
                    $request->getSession()->invalidate();
                    $this->addFlash('account_deleted', 'deletion.success');

                    return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
                }
            }
        }

        return $this->render('dashboard/delete_profile.html.twig', [
            'email' => $user->getUserIdentifier(),
            'confirmed' => $confirmed,
            'delete_error' => $error,
        ]);
    }
}
