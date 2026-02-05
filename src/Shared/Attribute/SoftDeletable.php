<?php

declare(strict_types=1);

namespace App\Shared\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class SoftDeletable
{
    public function __construct(
        public readonly string $fieldName = 'deletedAt',
        public readonly int $archiveAfterDays = 0,  // 0 = never auto-archive
        public readonly bool $cascade = true,  // Soft delete related entities
    ) {}
}
