<?php

declare(strict_types=1);

namespace App\Shared\Request;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
class ValidateRequest
{
    public function __construct(public readonly string $dtoClass)
    {
    }
}
