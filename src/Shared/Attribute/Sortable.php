<?php

declare(strict_types=1);

namespace App\Shared\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY)]
class Sortable
{
    public function __construct(
        public readonly ?string $alias = null,
        public readonly bool $default = false,
        public readonly string $defaultDirection = 'ASC',
    ) {}
}
