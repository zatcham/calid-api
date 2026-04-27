<?php

declare(strict_types=1);

namespace App\Auth\Repository;

use App\Auth\Entity\UserRecoveryCode;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserRecoveryCode>
 */
class UserRecoveryCodeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserRecoveryCode::class);
    }

    /**
     * @return UserRecoveryCode[]
     */
    public function findUnusedByUser(User $user): array
    {
        return $this->findBy(['user' => $user, 'used' => false]);
    }

    public function deleteAllByUser(User $user): void
    {
        $this->createQueryBuilder('r')
            ->delete()
            ->where('r.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    public function countUnusedByUser(User $user): int
    {
        return $this->count(['user' => $user, 'used' => false]);
    }
}
