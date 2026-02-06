<?php

declare(strict_types=1);

namespace App\Shared\Pagination;

/**
 * Represents a paginated result set.
 *
 * @template T
 */
final readonly class PaginationResult
{
    /**
     * @param T[] $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $limit,
    ) {}

    public function getPages(): int
    {
        return $this->limit > 0 ? (int) ceil($this->total / $this->limit) : 0;
    }

    public function hasNextPage(): bool
    {
        return $this->page < $this->getPages();
    }

    public function hasPreviousPage(): bool
    {
        return $this->page > 1;
    }

    public function toMeta(): array
    {
        return [
            'pagination' => [
                'page' => $this->page,
                'limit' => $this->limit,
                'total' => $this->total,
                'pages' => $this->getPages(),
                'has_next' => $this->hasNextPage(),
                'has_previous' => $this->hasPreviousPage(),
            ],
        ];
    }

    /**
     * @return array{items: T[], meta: array}
     */
    public function toArray(): array
    {
        return [
            'items' => $this->items,
            'meta' => $this->toMeta(),
        ];
    }
}
