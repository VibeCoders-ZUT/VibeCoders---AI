<?php

namespace App\Controller;

use App\Service\UserRegistrationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(
        AuthenticationUtils $authenticationUtils
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_dashboard');
        }

        return $this->render('security/login.html.twig', [
            'last_email' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserRegistrationService $registrationService
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_dashboard');
        }

        $email = '';
        $acceptedTerms = false;
        $error = null;

        if ($request->isMethod('POST')) {
            $email = $request->request->getString('email');
            $acceptedTerms = $request->request->getString('accepted_terms') === '1';

            if (!$this->isCsrfTokenValid('register', $request->request->getString('_csrf_token'))) {
                $error = 'Formularz wygasł. Spróbuj ponownie.';
            } else {
                try {
                    $registrationService->register(
                        $email,
                        $request->request->getString('password'),
                        $acceptedTerms
                    );

                    return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
                } catch (\InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                }
            }
        }

        return $this->render('security/register.html.twig', [
            'email' => $email,
            'accepted_terms' => $acceptedTerms,
            'error' => $error,
        ]);
    }

    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException(
            'Wylogowanie jest obsługiwane przez firewall.'
        );
    }
}
