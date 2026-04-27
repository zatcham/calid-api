<?php

declare(strict_types=1);

namespace App\Auth\Repository;

use App\Auth\Entity\TwoFactorEmailCode;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TwoFactorEmailCode>
 */
class TwoFactorEmailCodeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TwoFactorEmailCode::class);
    }

    public function findLatestValidByUser(User $user): ?TwoFactorEmailCode
    {
        return $this->createQueryBuilder('c')
            ->where('c.user = :user')
            ->andWhere('c.used = false')
            ->andWhere('c.expiresAt > :now')
            ->setParameter('user', $user)
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('c.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function invalidateAllByUser(User $user): void
    {
        $this->createQueryBuilder('c')
            ->update()
            ->set('c.used', 'true')
            ->where('c.user = :user')
            ->andWhere('c.used = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    public function deleteExpired(): int
    {
        return $this->createQueryBuilder('c')
            ->delete()
            ->where('c.expiresAt < :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->execute();
    }
}
