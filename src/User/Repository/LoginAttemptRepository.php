<?php

declare(strict_types=1);

namespace App\User\Repository;

use App\User\Entity\LoginAttempt;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LoginAttempt>
 */
class LoginAttemptRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LoginAttempt::class);
    }

    /**
     * Find the most recent verified attempt for a user with specific user agent and IP address.
     *
     * @param User $user
     * @param string $userAgent
     * @param string $ipAddress
     * @return LoginAttempt|null
     */
    public function findRecentVerifiedAttempt(User $user, string $userAgent, string $ipAddress): ?LoginAttempt
    {
        $attempts = $this->createQueryBuilder('la')
            ->andWhere('la.user = :user')
            ->andWhere('la.userAgent = :userAgent')
            ->andWhere('la.ipAddress = :ipAddress')
            ->andWhere('la.verified = true')
            ->andWhere('la.revoked = false')
            ->orderBy('la.timestamp', 'DESC')
            ->setMaxResults(10) // Retrieve up to 10 attempts
            ->setParameter('user', $user)
            ->setParameter('userAgent', $userAgent)
            ->setParameter('ipAddress', $ipAddress)
            ->getQuery()
            ->getResult();

        foreach ($attempts as $attempt) {
            // Return first attempt found, as order is descending
            return $attempt;
        }

        return null;
    }

    public function findLastAttemptsToday(User $user, int $amount): array
    {
        $today = new \DateTime();
        $today->setTime(0, 0, 0); // set time to midnight

        return $this->createQueryBuilder('la')
            ->andWhere('la.user = :user')
            ->andWhere('la.timestamp >= :today') // Filter by attempts from today onwards
            ->orderBy('la.timestamp', 'DESC')
            ->setMaxResults($amount) // Retrieve specified attempts
            ->setParameter('user', $user)
            ->setParameter('today', $today)
            ->getQuery()
            ->getResult();
    }

}
