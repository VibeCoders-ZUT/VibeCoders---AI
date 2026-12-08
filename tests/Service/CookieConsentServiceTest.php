<?php

namespace App\Tests\Service;

use App\Service\CookieConsentService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class CookieConsentServiceTest extends TestCase
{
    private CookieConsentService $service;

    protected function setUp(): void
    {
        $this->service = new CookieConsentService();
    }

    public function testReturnsDefaultStateWhenCookieIsMissing(): void
    {
        $request = new Request();

        $consent = $this->service->getConsent($request);

        self::assertFalse($consent['has_decision']);
        self::assertTrue($consent['necessary']);
        self::assertFalse($consent['analytics']);
        self::assertFalse($consent['functional']);
        self::assertNull($consent['updated_at']);
        self::assertFalse($this->service->hasOptionalConsent($request, CookieConsentService::CATEGORY_ANALYTICS));
        self::assertFalse($this->service->hasOptionalConsent($request, CookieConsentService::CATEGORY_FUNCTIONAL));
    }

    public function testReturnsDefaultStateWhenCookiePayloadIsInvalid(): void
    {
        $malformed = new Request(cookies: [CookieConsentService::CONSENT_COOKIE_NAME => '{invalid']);
        self::assertFalse($this->service->getConsent($malformed)['has_decision']);

        $wrongTypes = new Request(cookies: [
            CookieConsentService::CONSENT_COOKIE_NAME => json_encode(['analytics' => 'yes', 'functional' => 1]),
        ]);
        self::assertFalse($this->service->getConsent($wrongTypes)['has_decision']);
    }

    public function testParsesValidConsentCookie(): void
    {
        $request = new Request(cookies: [
            CookieConsentService::CONSENT_COOKIE_NAME => json_encode([
                'necessary' => true,
                'analytics' => true,
                'functional' => false,
                'updated_at' => '2026-12-08T12:00:00+01:00',
            ]),
        ]);

        $consent = $this->service->getConsent($request);

        self::assertTrue($consent['has_decision']);
        self::assertTrue($consent['necessary']);
        self::assertTrue($consent['analytics']);
        self::assertFalse($consent['functional']);
        self::assertSame('2026-12-08T12:00:00+01:00', $consent['updated_at']);
        self::assertTrue($this->service->hasOptionalConsent($request, CookieConsentService::CATEGORY_ANALYTICS));
        self::assertFalse($this->service->hasOptionalConsent($request, CookieConsentService::CATEGORY_FUNCTIONAL));
    }

    public function testResolvesActionsForAcceptRejectAndSave(): void
    {
        self::assertSame(
            ['analytics' => true, 'functional' => true],
            $this->service->resolvePreferences(CookieConsentService::ACTION_ACCEPT_ALL, false, false)
        );
        self::assertSame(
            ['analytics' => false, 'functional' => false],
            $this->service->resolvePreferences(CookieConsentService::ACTION_REJECT_OPTIONAL, true, true)
        );
        self::assertSame(
            ['analytics' => true, 'functional' => false],
            $this->service->resolvePreferences(CookieConsentService::ACTION_SAVE, true, false)
        );
    }

    public function testApplyConsentSetsConsentCookieAndClearsRejectedOptionalCookies(): void
    {
        $response = new Response();

        $saved = $this->service->applyConsent($response, false, true, true);

        self::assertTrue($saved['has_decision']);
        self::assertFalse($saved['analytics']);
        self::assertTrue($saved['functional']);

        $cookiesByName = [];
        foreach ($response->headers->getCookies() as $cookie) {
            $cookiesByName[$cookie->getName()] = $cookie;
        }

        self::assertArrayHasKey(CookieConsentService::CONSENT_COOKIE_NAME, $cookiesByName);
        self::assertArrayHasKey(CookieConsentService::ANALYTICS_COOKIE_NAME, $cookiesByName);
        self::assertArrayNotHasKey(CookieConsentService::FUNCTIONAL_COOKIE_NAME, $cookiesByName);

        $consentCookie = $cookiesByName[CookieConsentService::CONSENT_COOKIE_NAME];
        self::assertTrue($consentCookie->isHttpOnly());
        self::assertTrue($consentCookie->isSecure());
        self::assertSame('lax', $consentCookie->getSameSite());

        $clearedAnalytics = $cookiesByName[CookieConsentService::ANALYTICS_COOKIE_NAME];
        self::assertTrue($clearedAnalytics->isCleared());
    }
}
