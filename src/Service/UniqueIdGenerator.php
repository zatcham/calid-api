<?php

namespace App\Service;

class UniqueIdGenerator
{
    public function generate(string $prefix): string
    {
        return uniqid($prefix . '_', true);
    }
}