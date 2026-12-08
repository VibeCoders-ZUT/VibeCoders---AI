<?php

namespace App\Controller;

use App\Service\CookieConsentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class PrivacyController extends AbstractController
{
    #[Route('/polityka-prywatnosci', name: 'app_privacy_policy', methods: ['GET'])]
    public function policy(Request $request, CookieConsentService $cookieConsentService): Response
    {
        return $this->render('privacy/policy.html.twig', [
            'consent' => $cookieConsentService->getConsent($request),
        ]);
    }

    #[Route('/cookies/consent', name: 'app_cookie_consent', methods: ['POST'])]
    public function saveConsent(
        Request $request,
        CookieConsentService $cookieConsentService,
        TranslatorInterface $translator
    ): Response {
        $csrfToken = $request->request->getString('_csrf_token');
        $expectsJson = $request->isXmlHttpRequest()
            || in_array('application/json', $request->getAcceptableContentTypes(), true);

        if (!$this->isCsrfTokenValid('cookie_consent', $csrfToken)) {
            if ($expectsJson) {
                return new JsonResponse(
                    ['error' => $translator->trans('form.expired')],
                    Response::HTTP_UNPROCESSABLE_ENTITY
                );
            }

            $this->addFlash('cookie_consent_error', 'form.expired');

            return new RedirectResponse(
                $this->resolveReturnUrl($request),
                Response::HTTP_SEE_OTHER
            );
        }

        $action = $request->request->getString('action', CookieConsentService::ACTION_SAVE);
        $analyticsInput = $request->request->getString('analytics') === '1';
        $functionalInput = $request->request->getString('functional') === '1';

        $preferences = $cookieConsentService->resolvePreferences(
            $action,
            $analyticsInput,
            $functionalInput
        );

        if ($expectsJson) {
            $response = new JsonResponse();
            $saved = $cookieConsentService->applyConsent(
                $response,
                $preferences['analytics'],
                $preferences['functional'],
                $request->isSecure()
            );

            $response->setData([
                'saved' => true,
                'consent' => $saved,
                'message' => $translator->trans('cookies.saved'),
            ]);

            return $response;
        }

        $this->addFlash('cookie_consent_saved', 'cookies.saved');
        $response = new RedirectResponse(
            $this->resolveReturnUrl($request),
            Response::HTTP_SEE_OTHER
        );

        $cookieConsentService->applyConsent(
            $response,
            $preferences['analytics'],
            $preferences['functional'],
            $request->isSecure()
        );

        return $response;
    }

    private function resolveReturnUrl(Request $request): string
    {
        $returnTo = trim($request->request->getString('return_to'));

        if ($returnTo !== '' && str_starts_with($returnTo, '/') && !str_starts_with($returnTo, '//')) {
            return $returnTo;
        }

        return $this->generateUrl('app_privacy_policy') . '#cookie-settings';
    }
}
