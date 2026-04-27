<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Rewrites URLs with trailing slashes to their non-trailing-slash equivalents.
 * Uses internal rewrite instead of redirect to preserve Authorization headers.
 */
class TrailingSlashRedirectListener implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 35],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $pathInfo = $request->getPathInfo();

        // Skip root path and paths without trailing slash
        if ($pathInfo === '/' || !str_ends_with($pathInfo, '/')) {
            return;
        }

        // Rewrite the path internally (no redirect, preserves headers)
        $newPath = rtrim($pathInfo, '/');
        $request->server->set('REQUEST_URI', $newPath . ($request->getQueryString() ? '?' . $request->getQueryString() : ''));
        $request->initialize(
            $request->query->all(),
            $request->request->all(),
            $request->attributes->all(),
            $request->cookies->all(),
            $request->files->all(),
            $request->server->all(),
            $request->getContent()
        );
    }
}
