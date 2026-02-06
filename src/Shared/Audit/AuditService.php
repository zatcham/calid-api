<?php

declare(strict_types=1);

namespace App\Shared\Audit;

class AuditService
{
    public function __construct(private readonly AuditLogRepository $repository)
    {
    }

    /**
     * @return AuditLog[]
     */
    public function history(string $entityClass, string $entityId, int $limit = 50, int $offset = 0): array
    {
        return $this->repository->findByEntity($entityClass, $entityId, $limit, $offset);
    }
}
