<?php

declare(strict_types=1);

namespace App\Shared\Repository;

use App\Shared\Entity\FeatureFlag;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FeatureFlag>
 */
class FeatureFlagRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FeatureFlag::class);
    }

    public function findByKey(string $key): ?FeatureFlag
    {
        return $this->findOneBy(['key' => $key]);
    }
}
