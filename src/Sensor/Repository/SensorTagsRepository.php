<?php

declare(strict_types=1);

namespace App\Sensor\Repository;

use App\Sensor\Entity\SensorTags;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SensorTags>
 */
class SensorTagsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SensorTags::class);
    }

}
