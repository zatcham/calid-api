<?php

declare(strict_types=1);

namespace App\Shared\RateLimit;

use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponse;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\RateLimiterConfig;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Component\Clock\ClockInterface;

class RateLimitSubscriber implements EventSubscriberInterface
{
    public function __construct(
        #[Autowire(service: 'cache.rate_limiter')] private readonly CacheInterface $rateLimiterCache,
        private readonly Security $security,
        #[Autowire(service: 'clock')] private readonly ClockInterface $clock,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => ['onController', 50],
        ];
    }

    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();

        $rateLimitAttr = $this->getRateLimitAttribute($request);
        if (!$rateLimitAttr) {
            return;
        }

        $key = $this->buildKey($request, $rateLimitAttr);
        $factory = $this->buildFactory($key, $rateLimitAttr);
        $limit = $factory->create($key);
        $result = $limit->consume();
        if (!$result->isAccepted()) {
            $retryAfter = $result->getRetryAfter()?->getTimestamp();
            $response = ApiResponse::error(
                ApiErrorCode::RATE_LIMITED,
                'Too many requests',
                null,
                meta: [
                    'rate_limit' => [
                        'retry_after' => $retryAfter,
                        'remaining' => $result->getRemainingTokens(),
                        'limit' => $result->getLimit(),
                        'window' => $rateLimitAttr->window,
                    ],
                ]
            )->toJsonResponse(ApiErrorCode::RATE_LIMITED->getDefaultHttpStatus());

            $event->setController(fn () => $response);
        }
    }

    private function getRateLimitAttribute(Request $request): ?RateLimit
    {
        $controller = $request->attributes->get('_controller');
        if (!is_array($controller) || !isset($controller[0], $controller[1])) {
            return null;
        }

        [$object, $method] = $controller;
        $reflection = new \ReflectionMethod($object, $method);
        $attributes = $reflection->getAttributes(RateLimit::class);
        return $attributes ? $attributes[0]->newInstance() : null;
    }

    private function buildKey(Request $request, RateLimit $attr): string
    {
        $user = $this->security->getUser();
        $userPart = $user ? 'user:' . $user->getUserIdentifier() : 'ip:' . $request->getClientIp();
        $endpoint = $attr->key ?? $request->getPathInfo();
        return sprintf('%s|%s', $userPart, $endpoint);
    }

    private function buildFactory(string $id, RateLimit $attr): RateLimiterFactory
    {
        $config = new RateLimiterConfig($id, $attr->requests, $attr->window);
        $config->setPolicy(RateLimiterConfig::POLICY_SLIDING_WINDOW);

        return new RateLimiterFactory(
            $config,
            new CacheStorage($this->rateLimiterCache),
            $this->clock
        );
    }
}
