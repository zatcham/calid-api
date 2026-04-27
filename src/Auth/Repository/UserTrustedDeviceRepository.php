<?php

declare(strict_types=1);

namespace App\Auth\Repository;

use App\Auth\Entity\UserTrustedDevice;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserTrustedDevice>
 */
class UserTrustedDeviceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserTrustedDevice::class);
    }

    public function findByTokenHash(string $tokenHash): ?UserTrustedDevice
    {
        return $this->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function findValidByTokenHash(string $tokenHash): ?UserTrustedDevice
    {
        $device = $this->findByTokenHash($tokenHash);
        
        if ($device && !$device->isExpired()) {
            return $device;
        }
        
        return null;
    }

    /**
     * @return UserTrustedDevice[]
     */
    public function findByUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['createdAt' => 'DESC']);
    }

    /**
     * @return UserTrustedDevice[]
     */
    public function findActiveByUser(User $user): array
    {
        return $this->createQueryBuilder('d')
            ->where('d.user = :user')
            ->andWhere('d.expiresAt > :now')
            ->setParameter('user', $user)
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('d.lastUsedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function deleteExpired(): int
    {
        return $this->createQueryBuilder('d')
            ->delete()
            ->where('d.expiresAt < :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->execute();
    }
}
