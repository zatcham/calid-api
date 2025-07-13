<?php

namespace App\Shared\EventListener;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\RateLimiter\RateLimiterFactory;

class RateLimitMiddleware
{
    private RateLimiterFactory $defaultLimiter;

    public function __construct(RateLimiterFactory $defaultLimiter)
    {
        $this->defaultLimiter = $defaultLimiter;
    }

    public function onKernelRequest(RequestEvent $event) : void
    {
        $request = $event->getRequest();

        // Skip local requests
        if ($this->isLocalIp($request->getClientIp())) {
            return;
        }

        if (str_starts_with($request->getPathInfo(), '/api/v1')) {
            $limiter = $this->defaultLimiter->create($request->getClientIp());
            if (!$limiter->consume()->isAccepted()) {
                $event->setResponse(new JsonResponse(['error' => 'Too many requests'], 429));
            }
        }
    }

    protected function isLocalIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

}