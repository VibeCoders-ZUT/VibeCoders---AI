<?php

namespace App\Twig;

use App\Service\CookieConsentService;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class CookieConsentExtension extends AbstractExtension
{
    public function __construct(
        private readonly CookieConsentService $cookieConsentService,
        private readonly RequestStack $requestStack
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('cookie_consent', $this->getCookieConsent(...)),
        ];
    }

    /**
     * @return array{
     *     has_decision: bool,
     *     necessary: bool,
     *     analytics: bool,
     *     functional: bool,
     *     updated_at: ?string
     * }
     */
    public function getCookieConsent(): array
    {
        $request = $this->requestStack->getCurrentRequest();

        if ($request === null) {
            return [
                'has_decision' => false,
                'necessary' => true,
                'analytics' => false,
                'functional' => false,
                'updated_at' => null,
            ];
        }

        return $this->cookieConsentService->getConsent($request);
    }
}
