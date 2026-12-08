<?php

namespace App\Tests\Controller;

use App\Service\CookieConsentService;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class PrivacyControllerTest extends WebTestCase
{
    public function testLandingPageLinksToPrivacyPolicyAndShowsCookieBannerOnFirstVisit(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertGreaterThanOrEqual(1, $crawler->filter('a[href="/polityka-prywatnosci"]')->count());
        self::assertSame(1, $crawler->filter('[data-cookie-banner]')->count());
        self::assertSame(1, $crawler->filter('[data-cookie-modal]')->count());
    }

    public function testPrivacyPolicyPageIsPubliclyAccessibleAndDisplaysSectionsAndCookieTable(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/polityka-prywatnosci');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Polityka prywatności');
        self::assertStringContainsString('PHPSESSID', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('cookie_consent', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('wx_analytics', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('wx_filters', (string) $client->getResponse()->getContent());
        self::assertSame(1, $crawler->filter('#cookie-settings form')->count());
    }

    public function testConsentEndpointRejectsInvalidCsrfToken(): void
    {
        $client = static::createClient();
        $client->request(
            'POST',
            '/cookies/consent',
            [
                '_csrf_token' => 'invalid-token',
                'action' => CookieConsentService::ACTION_ACCEPT_ALL,
            ],
            [],
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testSavingConsentSetsCookieAndHidesBannerOnNextVisit(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/polityka-prywatnosci');

        $form = $crawler->filter('#cookie-settings')->selectButton('Zapisz ustawienia')->form();
        $form['analytics']->tick();
        $form['functional']->untick();

        $client->submit($form);

        self::assertResponseRedirects('/polityka-prywatnosci#cookie-settings', Response::HTTP_SEE_OTHER);

        $cookie = $client->getCookieJar()->get(CookieConsentService::CONSENT_COOKIE_NAME);
        self::assertNotNull($cookie);
        $decoded = json_decode($cookie->getValue(), true, 8, JSON_THROW_ON_ERROR);
        self::assertTrue($decoded['necessary']);
        self::assertTrue($decoded['analytics']);
        self::assertFalse($decoded['functional']);

        $afterCrawler = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSame(0, $afterCrawler->filter('[data-cookie-banner]')->count());
    }

    public function testRejectOptionalConsentViaAjaxReturnsJsonAndDisablesOptionalCategories(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');
        $csrfToken = (string) $crawler->filter('[data-cookie-banner] input[name="_csrf_token"]')->attr('value');

        $client->request(
            'POST',
            '/cookies/consent',
            [
                '_csrf_token' => $csrfToken,
                'action' => CookieConsentService::ACTION_REJECT_OPTIONAL,
                'analytics' => '1',
                'functional' => '1',
            ],
            [],
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );

        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertTrue($payload['saved']);
        self::assertFalse($payload['consent']['analytics']);
        self::assertFalse($payload['consent']['functional']);
    }

    public function testConsentEndpointPreventsExternalRedirect(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/polityka-prywatnosci');
        $csrfToken = (string) $crawler->filter('#cookie-settings input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/cookies/consent', [
            '_csrf_token' => $csrfToken,
            'action' => CookieConsentService::ACTION_ACCEPT_ALL,
            'return_to' => '//evil.example/phish',
        ]);

        self::assertResponseRedirects('/polityka-prywatnosci#cookie-settings', Response::HTTP_SEE_OTHER);
    }
}
