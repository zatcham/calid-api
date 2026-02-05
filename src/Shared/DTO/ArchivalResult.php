<?php

declare(strict_types=1);

namespace App\Shared\DTO;

class ArchivalResult
{
    /**
     * @param array<string> $errors
     */
    public function __construct(
        public readonly int $archived,
        public readonly int $failed,
        public readonly ?string $archivePath = null,
        public readonly array $errors = [],
    ) {}

    public function isSuccessful(): bool
    {
        return $this->failed === 0;
    }

    public function hasErrors(): bool
    {
        return count($this->errors) > 0;
    }

    public function getTotalProcessed(): int
    {
        return $this->archived + $this->failed;
    }
}
