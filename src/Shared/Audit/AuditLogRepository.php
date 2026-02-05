<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AuditLog>
 */
class AuditLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    /**
     * @return AuditLog[]
     */
    public function findByEntity(string $entityClass, string $entityId, int $limit = 50, int $offset = 0): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.entityClass = :cls')
            ->andWhere('a.entityId = :id')
            ->setParameter('cls', $entityClass)
            ->setParameter('id', $entityId)
            ->orderBy('a.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }
}
