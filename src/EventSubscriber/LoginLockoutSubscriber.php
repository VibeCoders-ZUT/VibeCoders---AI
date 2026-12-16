<?php

// Po pięciu nieudanych próbach blokuje logowanie na dany adres przez pięć minut.
// Udane logowanie zeruje licznik prób.
namespace App\EventSubscriber;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

class LoginLockoutSubscriber
{
    private const MAX_FAILURES = 5;
    private const LOCK_SECONDS = 300;
    private const ATTEMPT = '_app_login_attempt';

    public function __construct(
        private readonly RequestStack $requests,
        #[Autowire(service: 'cache.app')] private readonly CacheItemPoolInterface $cache,
        private readonly ClockInterface $clock,
        #[Autowire('%kernel.cache_dir%')] private readonly string $cacheDir,
    ) {
    }

    // Run after CSRF validation and before Symfony looks up the user.
    #[AsEventListener(dispatcher: 'security.event_dispatcher.main', priority: 384)]
    public function checkPassport(CheckPassportEvent $event): void
    {
        $request = $this->requests->getCurrentRequest();
        if ($request?->attributes->get('_route') !== 'app_login') {
            return;
        }

        $key = $this->accountKey($event->getPassport()->getBadge(UserBadge::class)->getUserIdentifier());
        // Keep the check and result of each attempt ordered across PHP workers.
        $bucket = substr($key, -2);
        $lock = fopen($this->cacheDir . '/login-' . $bucket . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException('Unable to lock the login attempt.');
        }

        $request->attributes->set(self::ATTEMPT, [$key, $lock]);

        if ($this->readState($key)['locked_until'] > $this->clock->now()->getTimestamp()) {
            throw new TooManyLoginAttemptsAuthenticationException();
        }
    }

    #[AsEventListener(dispatcher: 'security.event_dispatcher.main')]
    public function onFailure(LoginFailureEvent $event): void
    {
        $request = $event->getRequest();
        $attempt = $request->attributes->get(self::ATTEMPT);
        if ($attempt === null) {
            return;
        }

        [$key, $lock] = $attempt;
        try {
            $exception = $event->getException();
            if ($exception instanceof BadCredentialsException || $exception instanceof UserNotFoundException) {
                $failures = $this->readState($key)['failures'] + 1;
                $item = $this->cache->getItem($key);

                if ($failures === self::MAX_FAILURES) {
                    $item->set([
                        'failures' => $failures,
                        'locked_until' => $this->clock->now()->getTimestamp() + self::LOCK_SECONDS,
                    ])->expiresAfter(self::LOCK_SECONDS);
                } else {
                    $item->set(['failures' => $failures, 'locked_until' => 0])->expiresAt(null);
                }

                $this->cache->save($item);
            }
        } finally {
            $this->release($request, $lock);
        }
    }

    #[AsEventListener(dispatcher: 'security.event_dispatcher.main')]
    public function onSuccess(LoginSuccessEvent $event): void
    {
        $request = $event->getRequest();
        $attempt = $request->attributes->get(self::ATTEMPT);
        if ($attempt === null) {
            return;
        }

        [$key, $lock] = $attempt;
        try {
            $this->cache->deleteItem($key);
        } finally {
            $this->release($request, $lock);
        }
    }

    public function secondsUntilRetry(string $email): int
    {
        $lockedUntil = $this->readState($this->accountKey($email))['locked_until'];

        return max(0, $lockedUntil - $this->clock->now()->getTimestamp());
    }

    private function accountKey(string $email): string
    {
        return 'login.' . hash('sha256', strtolower(trim($email)));
    }

    /** @return array{failures: int, locked_until: int} */
    private function readState(string $key): array
    {
        $state = $this->cache->getItem($key)->get();
        $now = $this->clock->now()->getTimestamp();
        if ($state === null || ($state['locked_until'] > 0 && $state['locked_until'] <= $now)) {
            return ['failures' => 0, 'locked_until' => 0];
        }

        return $state;
    }

    /** @param resource $lock */
    private function release(Request $request, $lock): void
    {
        $request->attributes->remove(self::ATTEMPT);
        fclose($lock);
    }
}
