<?php

declare(strict_types=1);

namespace App\Device\Repository;

use App\Device\Entity\Device;
use App\Shared\Pagination\PaginatedRepositoryTrait;
use App\Shared\Pagination\PaginationResult;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Device>
 */
class DeviceRepository extends ServiceEntityRepository
{
    use PaginatedRepositoryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Device::class);
    }

    public function findByUser(User $user): array
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.user = :user')
            ->setParameter('user', $user)
            ->orderBy('d.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find devices by user with pagination.
     *
     * @return PaginationResult<Device>
     */
    public function findByUserPaginated(User $user, int $page = 1, int $limit = 20): PaginationResult
    {
        $qb = $this->createQueryBuilder('d')
            ->andWhere('d.user = :user')
            ->setParameter('user', $user)
            ->orderBy('d.createdAt', 'DESC');

        return $this->paginate($qb, $page, $limit);
    }

    /**
     * Find a device with all pins eagerly loaded.
     */
    public function findWithPins(int $id): ?Device
    {
        return $this->createQueryBuilder('d')
            ->leftJoin('d.pins', 'p')
            ->addSelect('p')
            ->leftJoin('p.sensor', 's')
            ->addSelect('s')
            ->where('d.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find devices by user with pins eagerly loaded.
     */
    public function findByUserWithPins(User $user): array
    {
        return $this->createQueryBuilder('d')
            ->leftJoin('d.pins', 'p')
            ->addSelect('p')
            ->leftJoin('p.sensor', 's')
            ->addSelect('s')
            ->where('d.user = :user')
            ->setParameter('user', $user)
            ->orderBy('d.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByHardwareId(string $hardwareId): ?Device
    {
        return $this->findOneBy(['hardwareId' => $hardwareId]);
    }

    public function findByMqttClientId(string $mqttClientId): ?Device
    {
        return $this->findOneBy(['mqttClientId' => $mqttClientId]);
    }

    public function findByApiKey(string $apiKey): ?Device
    {
        return $this->findOneBy(['apiKey' => $apiKey]);
    }

    public function findOnlineDevices(): array
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.status = :status')
            ->setParameter('status', Device::STATUS_ONLINE)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find devices that haven't been seen in X minutes.
     */
    public function findStaleDevices(int $minutes = 5): array
    {
        $cutoff = new \DateTimeImmutable("-{$minutes} minutes");
        
        return $this->createQueryBuilder('d')
            ->andWhere('d.status = :status')
            ->andWhere('d.lastSeenAt < :cutoff')
            ->setParameter('status', Device::STATUS_ONLINE)
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->getResult();
    }

    public function save(Device $device, bool $flush = false): void
    {
        $this->getEntityManager()->persist($device);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Device $device, bool $flush = false): void
    {
        $this->getEntityManager()->remove($device);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
