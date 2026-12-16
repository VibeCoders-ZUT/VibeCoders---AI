<?php

namespace App\Controller;

use App\EventSubscriber\LoginLockoutSubscriber;
use App\Service\FormValidationException;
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
        Request $request,
        AuthenticationUtils $authenticationUtils,
        LoginLockoutSubscriber $lockout
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_dashboard');
        }

        $email = $authenticationUtils->getLastUsername();
        $error = $authenticationUtils->getLastAuthenticationError();
        // Po błędnej próbie przekazuje do widoku czas pozostały do końca blokady.
        return $this->render('security/login.html.twig', [
            'last_email' => $email,
            'error' => $error,
            'retry_after' => $error ? $lockout->secondsUntilRetry($email) : 0,
            'session_expired' => $request->query->getString('expired') === '1',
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
        $acceptedPrivacy = false;
        $consentedToMeasurements = false;
        $error = null;
        $fieldErrors = [];

        if ($request->isMethod('POST')) {
            $email = $request->request->getString('email');
            // Odczytuje dwa osobne checkboxy. Zaznaczone pole przesyła wartość '1'.
            $acceptedPrivacy = $request->request->getString('accepted_privacy') === '1';
            $consentedToMeasurements = $request->request->getString('consented_to_measurements') === '1';

            if (!$this->isCsrfTokenValid('register', $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    // Przekazuje do walidacji na serwerze także powtórzenie hasła i obie zgody.
                    $registrationService->register(
                        $email,
                        $request->request->getString('password'),
                        $request->request->getString('password_confirmation'),
                        $acceptedPrivacy,
                        $consentedToMeasurements
                    );

                    $this->addFlash('account_success', 'registration.created');

                    return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
                } catch (FormValidationException $exception) {
                    $fieldErrors = $exception->errors;
                    $error = 'form.invalid_fields';
                }
            }
        }

        return $this->render('security/register.html.twig', [
            'email' => $email,
            'accepted_privacy' => $acceptedPrivacy,
            'consented_to_measurements' => $consentedToMeasurements,
            'error' => $error,
            'field_errors' => $fieldErrors,
        ], $error ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException(
            'Wylogowanie jest obsługiwane przez firewall.'
        );
    }
}
