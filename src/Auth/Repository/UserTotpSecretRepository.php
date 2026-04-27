<?php

declare(strict_types=1);

namespace App\Auth\Repository;

use App\Auth\Entity\UserTotpSecret;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserTotpSecret>
 */
class UserTotpSecretRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserTotpSecret::class);
    }

    public function findByUser(User $user): ?UserTotpSecret
    {
        return $this->findOneBy(['user' => $user]);
    }

    public function findVerifiedByUser(User $user): ?UserTotpSecret
    {
        return $this->findOneBy(['user' => $user, 'verified' => true]);
    }
}
