<?php

declare(strict_types=1);

namespace App\Shared\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY)]
class Filterable
{
    public function __construct(
        public readonly ?string $alias = null,
        public readonly array $operators = ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'like', 'in', 'null'],
        public readonly bool $exact = false,
    ) {}
}
