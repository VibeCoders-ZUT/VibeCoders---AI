<?php

namespace App\Service;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class CookieConsentService
{
    public const CONSENT_COOKIE_NAME = 'cookie_consent';
    public const ANALYTICS_COOKIE_NAME = 'wx_analytics';
    public const FUNCTIONAL_COOKIE_NAME = 'wx_filters';

    public const CATEGORY_ANALYTICS = 'analytics';
    public const CATEGORY_FUNCTIONAL = 'functional';

    public const ACTION_ACCEPT_ALL = 'accept_all';
    public const ACTION_REJECT_OPTIONAL = 'reject_optional';
    public const ACTION_SAVE = 'save';

    /**
     * @return array{
     *     has_decision: bool,
     *     necessary: bool,
     *     analytics: bool,
     *     functional: bool,
     *     updated_at: ?string
     * }
     */
    public function getConsent(Request $request): array
    {
        $raw = $request->cookies->get(self::CONSENT_COOKIE_NAME);

        if (!is_string($raw) || trim($raw) === '') {
            return $this->defaultState();
        }

        try {
            $decoded = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->defaultState();
        }

        if (
            !is_array($decoded)
            || !array_key_exists('analytics', $decoded)
            || !array_key_exists('functional', $decoded)
            || !is_bool($decoded['analytics'])
            || !is_bool($decoded['functional'])
        ) {
            return $this->defaultState();
        }

        $updatedAt = isset($decoded['updated_at']) && is_string($decoded['updated_at'])
            ? $decoded['updated_at']
            : null;

        return [
            'has_decision' => true,
            'necessary' => true,
            'analytics' => $decoded['analytics'],
            'functional' => $decoded['functional'],
            'updated_at' => $updatedAt,
        ];
    }

    public function hasOptionalConsent(Request $request, string $category): bool
    {
        $consent = $this->getConsent($request);

        if (!$consent['has_decision']) {
            return false;
        }

        return match ($category) {
            self::CATEGORY_ANALYTICS => $consent['analytics'],
            self::CATEGORY_FUNCTIONAL => $consent['functional'],
            default => false,
        };
    }

    /**
     * @return array{analytics: bool, functional: bool}
     */
    public function resolvePreferences(string $action, bool $analyticsInput, bool $functionalInput): array
    {
        return match ($action) {
            self::ACTION_ACCEPT_ALL => [
                'analytics' => true,
                'functional' => true,
            ],
            self::ACTION_REJECT_OPTIONAL => [
                'analytics' => false,
                'functional' => false,
            ],
            default => [
                'analytics' => $analyticsInput,
                'functional' => $functionalInput,
            ],
        };
    }

    /**
     * @return array{
     *     has_decision: bool,
     *     necessary: bool,
     *     analytics: bool,
     *     functional: bool,
     *     updated_at: string
     * }
     */
    public function applyConsent(
        Response $response,
        bool $analytics,
        bool $functional,
        bool $secure = false
    ): array {
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Warsaw'));
        $updatedAt = $now->format(DateTimeInterface::ATOM);

        $payload = [
            'necessary' => true,
            'analytics' => $analytics,
            'functional' => $functional,
            'updated_at' => $updatedAt,
        ];

        $cookie = Cookie::create(self::CONSENT_COOKIE_NAME)
            ->withValue(json_encode($payload, JSON_THROW_ON_ERROR))
            ->withExpires($now->modify('+12 months'))
            ->withPath('/')
            ->withSecure($secure)
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_LAX);

        $response->headers->setCookie($cookie);

        if (!$analytics) {
            $response->headers->clearCookie(
                self::ANALYTICS_COOKIE_NAME,
                '/',
                null,
                $secure,
                true,
                Cookie::SAMESITE_LAX
            );
        }

        if (!$functional) {
            $response->headers->clearCookie(
                self::FUNCTIONAL_COOKIE_NAME,
                '/',
                null,
                $secure,
                true,
                Cookie::SAMESITE_LAX
            );
        }

        return [
            'has_decision' => true,
            'necessary' => true,
            'analytics' => $analytics,
            'functional' => $functional,
            'updated_at' => $updatedAt,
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
    private function defaultState(): array
    {
        return [
            'has_decision' => false,
            'necessary' => true,
            'analytics' => false,
            'functional' => false,
            'updated_at' => null,
        ];
    }
}
