<?php

declare(strict_types=1);

namespace App\Shared\DTO;

class PaginatedResult implements \JsonSerializable
{
    public function __construct(
        public readonly array $data,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
        public readonly int $totalPages,
    ) {}

    public function jsonSerialize(): array
    {
        return [
            'data' => $this->data,
            'meta' => [
                'total' => $this->total,
                'page' => $this->page,
                'per_page' => $this->perPage,
                'total_pages' => $this->totalPages,
                'has_next' => $this->page < $this->totalPages,
                'has_prev' => $this->page > 1,
            ],
        ];
    }
}
