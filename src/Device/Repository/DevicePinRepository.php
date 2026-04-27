<?php

declare(strict_types=1);

namespace App\Device\Repository;

use App\Device\Entity\Device;
use App\Device\Entity\DevicePin;
use App\Sensor\Entity\Sensor;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DevicePin>
 */
class DevicePinRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DevicePin::class);
    }

    public function findByDevice(Device $device): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.device = :device')
            ->setParameter('device', $device)
            ->orderBy('p.pinIdentifier', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findBySensor(Sensor $sensor): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.sensor = :sensor')
            ->setParameter('sensor', $sensor)
            ->getQuery()
            ->getResult();
    }

    public function findEnabledByDevice(Device $device): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.device = :device')
            ->andWhere('p.enabled = true')
            ->setParameter('device', $device)
            ->orderBy('p.pinIdentifier', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function save(DevicePin $pin, bool $flush = false): void
    {
        $this->getEntityManager()->persist($pin);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(DevicePin $pin, bool $flush = false): void
    {
        $this->getEntityManager()->remove($pin);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
