<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponse;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Applies rate limiting to login endpoint BEFORE Lexik JWT authentication.
 * This is necessary because /api/auth/token is handled by json_login authenticator,
 * not a controller method that could use the #[RateLimit] attribute.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 100)]
final class LoginRateLimitListener
{
    private const LOGIN_PATH = '/api/auth/token';

    public function __construct(
        #[Autowire(service: 'limiter.login')]
        private readonly RateLimiterFactory $loginLimiter,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if ($request->getPathInfo() !== self::LOGIN_PATH) {
            return;
        }

        if ($request->getMethod() !== 'POST') {
            return;
        }

        $clientIp = $request->getClientIp() ?? 'unknown';
        $limiter = $this->loginLimiter->create($clientIp);
        $result = $limiter->consume();

        if (!$result->isAccepted()) {
            $retryAfter = $result->getRetryAfter();
            $response = ApiResponse::error(
                ApiErrorCode::RATE_LIMITED,
                'Too many login attempts. Please try again later.',
                null,
                meta: [
                    'rate_limit' => [
                        'retry_after' => $retryAfter?->getTimestamp(),
                        'remaining' => $result->getRemainingTokens(),
                        'limit' => $result->getLimit(),
                    ],
                ]
            )->toJsonResponse(ApiErrorCode::RATE_LIMITED->getDefaultHttpStatus());

            $response->headers->set('Retry-After', (string) ($retryAfter?->getTimestamp() ?? 300));

            $event->setResponse($response);
        }
    }
}
