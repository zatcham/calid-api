<?php

declare(strict_types=1);

namespace App\Shared\Repository;

use App\Shared\Entity\RetentionPolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RetentionPolicy>
 */
class RetentionPolicyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RetentionPolicy::class);
    }

    public function findByDataType(string $dataType): ?RetentionPolicy
    {
        return $this->findOneBy(['dataType' => $dataType]);
    }
}
