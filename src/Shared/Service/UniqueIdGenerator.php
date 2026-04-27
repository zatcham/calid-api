<?php

declare(strict_types=1);

namespace App\Shared\Service;

class UniqueIdGenerator
{
    public function generate(string $prefix): string
    {
        return uniqid($prefix . '_', true);
    }
}