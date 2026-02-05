<?php

declare(strict_types=1);

namespace App\Shared\EventBus\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class RetryPolicy
{
    public function __construct(
        public readonly int $maxRetries = 3,
        public readonly int $initialDelay = 1000,
        public readonly float $multiplier = 2.0,
        public readonly int $maxDelay = 60000,
        public readonly array $retryableExceptions = [\Exception::class],
    ) {}
}
