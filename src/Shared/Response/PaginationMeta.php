<?php

declare(strict_types=1);

namespace App\Shared\Response;

class PaginationMeta
{
    public function __construct(
        public readonly int $page,
        public readonly int $perPage,
        public readonly int $total,
        public readonly int $pageCount,
    ) {
    }

    public function toArray(): array
    {
        return [
            'page' => $this->page,
            'per_page' => $this->perPage,
            'total' => $this->total,
            'page_count' => $this->pageCount,
        ];
    }
}
