<?php

declare(strict_types=1);

namespace App\Auth\Repository;

use App\Auth\Entity\UserPasskey;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserPasskey>
 */
class UserPasskeyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserPasskey::class);
    }

    public function findByCredentialId(string $credentialId): ?UserPasskey
    {
        return $this->findOneBy(['credentialId' => $credentialId]);
    }

    /**
     * @return UserPasskey[]
     */
    public function findByUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['createdAt' => 'DESC']);
    }

    /**
     * @return string[]
     */
    public function findCredentialIdsByUser(User $user): array
    {
        $results = $this->createQueryBuilder('p')
            ->select('p.credentialId')
            ->where('p.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getScalarResult();

        return array_column($results, 'credentialId');
    }
}
