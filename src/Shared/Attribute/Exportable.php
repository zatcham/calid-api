<?php

declare(strict_types=1);

namespace App\Shared\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class Exportable
{
    public function __construct(
        public readonly string $name = '',
        public readonly array $defaultFields = [],
        public readonly int $maxRows = 100000,
    ) {}
}
