<?php

declare(strict_types=1);

namespace App\Shared\Pagination;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Provides pagination capabilities for Doctrine repositories.
 */
trait PaginatedRepositoryTrait
{
    /**
     * Paginate a query builder result.
     *
     * @template T
     * @param QueryBuilder $qb
     * @param int $page
     * @param int $limit
     * @return PaginationResult<T>
     */
    protected function paginate(QueryBuilder $qb, int $page = 1, int $limit = 20): PaginationResult
    {
        $page = max(1, $page);
        $limit = min(100, max(1, $limit));

        $qb->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        $paginator = new Paginator($qb, fetchJoinCollection: true);
        $total = count($paginator);

        return new PaginationResult(
            items: iterator_to_array($paginator),
            total: $total,
            page: $page,
            limit: $limit,
        );
    }
}
