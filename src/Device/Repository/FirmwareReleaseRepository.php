<?php

declare(strict_types=1);

namespace App\Device\Repository;

use App\Device\Entity\FirmwareRelease;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FirmwareRelease>
 */
class FirmwareReleaseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FirmwareRelease::class);
    }

    public function findStable(): ?FirmwareRelease
    {
        return $this->createQueryBuilder('f')
            ->andWhere('f.isStable = :stable')
            ->setParameter('stable', true)
            ->orderBy('f.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
