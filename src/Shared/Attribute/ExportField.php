<?php

declare(strict_types=1);

namespace App\Shared\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
class ExportField
{
    public function __construct(
        public readonly ?string $label = null,
        public readonly ?string $format = null,
        public readonly bool $exclude = false,
        public readonly int $order = 100,
    ) {}
}
