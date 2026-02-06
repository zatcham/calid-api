<?php

declare(strict_types=1);

namespace App\Shared\RateLimit;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
class RateLimit
{
    public function __construct(
        public readonly int $requests = 100,
        public readonly string $window = '1 minute',
        public readonly ?string $key = null, // custom key part
    ) {
    }
}
