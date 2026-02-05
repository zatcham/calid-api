<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class Auditable
{
    public function __construct(public readonly ?string $label = null)
    {
    }
}
