<?php

declare(strict_types=1);

namespace App\Shared\EventBus\Middleware;

use App\Shared\EventBus\Attribute\RetryPolicy;
use App\Shared\EventBus\Event;
use App\Shared\EventBus\EventStoreInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

class RetryMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ?EventStoreInterface $eventStore = null,
    ) {}

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $message = $envelope->getMessage();

        if (!$message instanceof Event) {
            return $stack->next()->handle($envelope, $stack);
        }

        $retryPolicy = $this->getRetryPolicy($message);
        $retryCount = $this->getRetryCount($envelope);

        try {
            return $stack->next()->handle($envelope, $stack);
        } catch (HandlerFailedException $exception) {
            $actualException = $exception->getPrevious() ?? $exception;

            if ($this->shouldRetry($actualException, $retryPolicy, $retryCount)) {
                $delay = $this->calculateDelay($retryPolicy, $retryCount);

                $this->logger->warning('Event handling failed, scheduling retry', [
                    'event_id' => $message->eventId,
                    'event_name' => $message->getEventName(),
                    'retry_count' => $retryCount + 1,
                    'delay_ms' => $delay,
                    'exception' => $actualException->getMessage(),
                ]);

                $this->eventStore?->markFailed($message->eventId, $actualException->getMessage());

                throw $exception;
            }

            $this->logger->error('Event handling failed permanently', [
                'event_id' => $message->eventId,
                'event_name' => $message->getEventName(),
                'retry_count' => $retryCount,
                'exception' => $actualException->getMessage(),
            ]);

            $this->eventStore?->markFailed($message->eventId, $actualException->getMessage());

            throw $exception;
        }
    }

    private function getRetryPolicy(Event $event): RetryPolicy
    {
        $reflection = new \ReflectionClass($event);
        $attributes = $reflection->getAttributes(RetryPolicy::class);

        if (count($attributes) > 0) {
            return $attributes[0]->newInstance();
        }

        return new RetryPolicy();
    }

    private function getRetryCount(Envelope $envelope): int
    {
        $redeliveryStamps = $envelope->all(RedeliveryStamp::class);

        return count($redeliveryStamps);
    }

    private function shouldRetry(\Throwable $exception, RetryPolicy $policy, int $retryCount): bool
    {
        if ($retryCount >= $policy->maxRetries) {
            return false;
        }

        foreach ($policy->retryableExceptions as $retryableException) {
            if ($exception instanceof $retryableException) {
                return true;
            }
        }

        return false;
    }

    private function calculateDelay(RetryPolicy $policy, int $retryCount): int
    {
        $delay = (int) ($policy->initialDelay * ($policy->multiplier ** $retryCount));

        return min($delay, $policy->maxDelay);
    }
}
