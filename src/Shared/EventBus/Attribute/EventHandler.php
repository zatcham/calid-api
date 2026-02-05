<?php

declare(strict_types=1);

namespace App\Shared\EventBus\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class EventHandler
{
    public function __construct(
        public readonly ?string $event = null,
        public readonly int $priority = 0,
        public readonly bool $async = true,
        public readonly int $retries = 3,
        public readonly int $retryDelay = 1000,
    ) {}
}
