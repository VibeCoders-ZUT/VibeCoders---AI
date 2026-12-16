<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class SessionTimeoutSubscriber implements EventSubscriberInterface
{
    private const MAX_IDLE_TIME = 3600;

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 16],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if (!$request->hasPreviousSession()) {
            return;
        }

        $session = $request->getSession();

        if (!$session->has('_security_main')) {
            return;
        }

        $lastActivity = $session->get('last_activity');
        $currentTime = time();

        if (
            $lastActivity !== null
            && $currentTime - $lastActivity >= self::MAX_IDLE_TIME
        ) {
            $session->invalidate();
            $event->setResponse(new RedirectResponse(
                $this->urlGenerator->generate('app_login', ['expired' => 1])
            ));

            return;
        }

        $session->set('last_activity', $currentTime);
    }
}
