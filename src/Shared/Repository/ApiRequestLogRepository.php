<?php

declare(strict_types=1);

namespace App\Shared\Repository;

use App\Shared\Entity\ApiRequestLog;
use App\Shared\Pagination\PaginatedRepositoryTrait;
use App\Shared\Pagination\PaginationResult;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ApiRequestLog>
 */
class ApiRequestLogRepository extends ServiceEntityRepository
{
    use PaginatedRepositoryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiRequestLog::class);
    }

    /**
     * Get request logs for a user with pagination.
     *
     * @return PaginationResult<ApiRequestLog>
     */
    public function findByUserPaginated(User $user, int $page = 1, int $limit = 50): PaginationResult
    {
        $qb = $this->createQueryBuilder('l')
            ->where('l.user = :user')
            ->setParameter('user', $user)
            ->orderBy('l.createdAt', 'DESC');

        return $this->paginate($qb, $page, $limit);
    }

    /**
     * Get API usage statistics for a user.
     *
     * @return array{total_requests: int, avg_response_time: float, error_rate: float, requests_by_endpoint: array}
     */
    public function getStatsByUser(User $user, ?\DateTimeInterface $since = null): array
    {
        $qb = $this->createQueryBuilder('l')
            ->select('COUNT(l.id) as total_requests')
            ->addSelect('AVG(l.responseTimeMs) as avg_response_time')
            ->addSelect('SUM(CASE WHEN l.statusCode >= 400 THEN 1 ELSE 0 END) as error_count')
            ->where('l.user = :user')
            ->setParameter('user', $user);

        if ($since) {
            $qb->andWhere('l.createdAt >= :since')
                ->setParameter('since', $since);
        }

        $result = $qb->getQuery()->getSingleResult();

        $totalRequests = (int) $result['total_requests'];
        $errorCount = (int) $result['error_count'];

        // Get top endpoints
        $endpointStats = $this->createQueryBuilder('l')
            ->select('l.endpoint, COUNT(l.id) as request_count')
            ->where('l.user = :user')
            ->setParameter('user', $user)
            ->groupBy('l.endpoint')
            ->orderBy('request_count', 'DESC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult();

        return [
            'total_requests' => $totalRequests,
            'avg_response_time' => $result['avg_response_time'] ? round((float) $result['avg_response_time'], 2) : 0,
            'error_rate' => $totalRequests > 0 ? round(($errorCount / $totalRequests) * 100, 2) : 0,
            'requests_by_endpoint' => $endpointStats,
        ];
    }

    /**
     * Get global API usage statistics.
     */
    public function getGlobalStats(?\DateTimeInterface $since = null): array
    {
        $qb = $this->createQueryBuilder('l')
            ->select('COUNT(l.id) as total_requests')
            ->addSelect('AVG(l.responseTimeMs) as avg_response_time')
            ->addSelect('SUM(CASE WHEN l.statusCode >= 400 THEN 1 ELSE 0 END) as error_count')
            ->addSelect('COUNT(DISTINCT l.user) as unique_users');

        if ($since) {
            $qb->andWhere('l.createdAt >= :since')
                ->setParameter('since', $since);
        }

        $result = $qb->getQuery()->getSingleResult();

        $totalRequests = (int) $result['total_requests'];
        $errorCount = (int) $result['error_count'];

        // Get requests per hour for the last 24 hours
        $hourlyStats = $this->createQueryBuilder('l')
            ->select("DATE_FORMAT(l.createdAt, '%Y-%m-%d %H:00') as hour, COUNT(l.id) as count")
            ->where('l.createdAt >= :since')
            ->setParameter('since', new \DateTimeImmutable('-24 hours'))
            ->groupBy('hour')
            ->orderBy('hour', 'ASC')
            ->getQuery()
            ->getResult();

        return [
            'total_requests' => $totalRequests,
            'avg_response_time' => $result['avg_response_time'] ? round((float) $result['avg_response_time'], 2) : 0,
            'error_rate' => $totalRequests > 0 ? round(($errorCount / $totalRequests) * 100, 2) : 0,
            'unique_users' => (int) $result['unique_users'],
            'hourly_distribution' => $hourlyStats,
        ];
    }

    /**
     * Prune old logs.
     */
    public function pruneOlderThan(\DateTimeInterface $date): int
    {
        return $this->createQueryBuilder('l')
            ->delete()
            ->where('l.createdAt < :date')
            ->setParameter('date', $date)
            ->getQuery()
            ->execute();
    }
}
