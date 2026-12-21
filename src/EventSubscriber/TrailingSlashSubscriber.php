<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Permanently redirects paths with a trailing slash to their non-trailing counterpart
 * (the behaviour of the Slim version's middleware).
 */
class TrailingSlashSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 64]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();

        if ('/' !== $path && str_ends_with($path, '/')) {
            $query = $request->getQueryString();
            $url = $request->getSchemeAndHttpHost().$request->getBaseUrl().rtrim($path, '/').(null !== $query ? '?'.$query : '');
            $event->setResponse(new RedirectResponse($url, 301));
        }
    }
}
