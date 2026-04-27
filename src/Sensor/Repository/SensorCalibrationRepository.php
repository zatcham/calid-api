<?php

declare(strict_types=1);

namespace App\Sensor\Repository;

use App\Sensor\Entity\Sensor;
use App\Sensor\Entity\SensorCalibration;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SensorCalibration>
 */
class SensorCalibrationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SensorCalibration::class);
    }

    /**
     * @return SensorCalibration[]
     */
    public function findLatestBySensor(Sensor $sensor, int $limit = 5): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.sensor = :sensor')
            ->setParameter('sensor', $sensor)
            ->orderBy('c.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
