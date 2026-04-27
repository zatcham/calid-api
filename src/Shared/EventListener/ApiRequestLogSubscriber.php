<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use App\Shared\Entity\ApiRequestLog;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Logs API requests for analytics and debugging.
 */
class ApiRequestLogSubscriber implements EventSubscriberInterface
{
    private ?float $startTime = null;

    /**
     * Endpoints to exclude from logging (health checks, static assets, etc.)
     */
    private const EXCLUDED_PATHS = [
        '/api/v1/health',
        '/api/v1/ping',
        '/_profiler',
        '/_wdt',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', 1000],
            KernelEvents::TERMINATE => ['onTerminate', -1000],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $this->startTime = microtime(true);
    }

    public function onTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();

        // Only log API requests
        $path = $request->getPathInfo();
        if (!str_starts_with($path, '/api/')) {
            return;
        }

        // Skip excluded paths
        foreach (self::EXCLUDED_PATHS as $excluded) {
            if (str_starts_with($path, $excluded)) {
                return;
            }
        }

        // Calculate response time
        $responseTimeMs = $this->startTime
            ? (int) ((microtime(true) - $this->startTime) * 1000)
            : 0;

        // Get user if authenticated
        $user = $this->security->getUser();

        // Create log entry
        $log = new ApiRequestLog();
        $log->setMethod($request->getMethod());
        $log->setEndpoint($path);
        $log->setStatusCode($response->getStatusCode());
        $log->setIpAddress($request->getClientIp());
        $log->setUserAgent($request->headers->get('User-Agent'));
        $log->setResponseTimeMs($responseTimeMs);
        $log->setRequestSize((int) $request->headers->get('Content-Length', '0'));
        $log->setResponseSize(strlen((string) $response->getContent()));
        $log->setRequestId($request->attributes->get('_request_id'));

        if ($user instanceof User) {
            $log->setUser($user);
        }

        // Add metadata for slow requests or errors
        $metadata = [];
        if ($responseTimeMs > 1000) {
            $metadata['slow_request'] = true;
        }
        if ($response->getStatusCode() >= 400) {
            $metadata['error_response'] = true;
        }
        if (!empty($metadata)) {
            $log->setMetadata($metadata);
        }

        try {
            $this->entityManager->persist($log);
            $this->entityManager->flush();
        } catch (\Exception $e) {
            // Don't let logging failures affect the response
            // Log to error_log instead
            error_log('Failed to log API request: ' . $e->getMessage());
        }
    }
}
