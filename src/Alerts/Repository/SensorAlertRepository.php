<?php

declare(strict_types=1);

namespace App\Alerts\Repository;

use App\Alerts\Entity\SensorAlert;
use App\Sensor\Entity\Sensor;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SensorAlert>
 */
class SensorAlertRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SensorAlert::class);
    }

    /**
     * Find alerts for a user with optional filters.
     *
     * @param User $user
     * @param array{
     *     sensor_id?: int,
     *     from?: \DateTimeInterface,
     *     to?: \DateTimeInterface,
     *     acknowledged?: bool,
     *     severity?: string,
     * } $filters
     * @param int $page
     * @param int $limit
     * @return array{items: SensorAlert[], total: int, page: int, limit: int, pages: int}
     */
    public function findByUserPaginated(User $user, array $filters = [], int $page = 1, int $limit = 20): array
    {
        $qb = $this->createQueryBuilder('sa')
            ->innerJoin('sa.sensor', 's')
            ->where('s.user = :user')
            ->setParameter('user', $user)
            ->orderBy('sa.createdAt', 'DESC');

        $this->applyFilters($qb, $filters);

        $qb->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        $paginator = new Paginator($qb, fetchJoinCollection: true);
        $total = count($paginator);

        return [
            'items' => iterator_to_array($paginator),
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'pages' => (int) ceil($total / $limit),
        ];
    }

    /**
     * Find alerts for a specific sensor with pagination.
     */
    public function findBySensorPaginated(Sensor $sensor, array $filters = [], int $page = 1, int $limit = 20): array
    {
        $qb = $this->createQueryBuilder('sa')
            ->where('sa.sensor = :sensor')
            ->setParameter('sensor', $sensor)
            ->orderBy('sa.createdAt', 'DESC');

        $this->applyFilters($qb, $filters);

        $qb->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        $paginator = new Paginator($qb, fetchJoinCollection: true);
        $total = count($paginator);

        return [
            'items' => iterator_to_array($paginator),
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'pages' => (int) ceil($total / $limit),
        ];
    }

    /**
     * Count unacknowledged alerts for a user.
     */
    public function countUnacknowledgedByUser(User $user): int
    {
        return (int) $this->createQueryBuilder('sa')
            ->select('COUNT(sa.id)')
            ->innerJoin('sa.sensor', 's')
            ->where('s.user = :user')
            ->andWhere('sa.acknowledged = :acknowledged')
            ->setParameter('user', $user)
            ->setParameter('acknowledged', false)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Get alert statistics for a user.
     *
     * @return array{total: int, unacknowledged: int, by_severity: array<string, int>}
     */
    public function getStatsByUser(User $user, ?\DateTimeInterface $since = null): array
    {
        $qb = $this->createQueryBuilder('sa')
            ->select('COUNT(sa.id) as total')
            ->addSelect('SUM(CASE WHEN sa.acknowledged = false THEN 1 ELSE 0 END) as unacknowledged')
            ->innerJoin('sa.sensor', 's')
            ->where('s.user = :user')
            ->setParameter('user', $user);

        if ($since) {
            $qb->andWhere('sa.createdAt >= :since')
                ->setParameter('since', $since);
        }

        $result = $qb->getQuery()->getSingleResult();

        // Get counts by severity
        $severityCounts = $this->createQueryBuilder('sa')
            ->select('sa.severity, COUNT(sa.id) as count')
            ->innerJoin('sa.sensor', 's')
            ->where('s.user = :user')
            ->setParameter('user', $user)
            ->groupBy('sa.severity')
            ->getQuery()
            ->getResult();

        $bySeverity = [];
        foreach ($severityCounts as $row) {
            $bySeverity[$row['severity'] ?? 'unknown'] = (int) $row['count'];
        }

        return [
            'total' => (int) $result['total'],
            'unacknowledged' => (int) $result['unacknowledged'],
            'by_severity' => $bySeverity,
        ];
    }

    /**
     * Bulk acknowledge alerts.
     *
     * @param int[] $alertIds
     */
    public function bulkAcknowledge(array $alertIds, User $user): int
    {
        return $this->createQueryBuilder('sa')
            ->update()
            ->set('sa.acknowledged', ':acknowledged')
            ->set('sa.acknowledgedAt', ':acknowledgedAt')
            ->where('sa.id IN (:ids)')
            ->andWhere('sa.sensor IN (SELECT s.id FROM App\Sensor\Entity\Sensor s WHERE s.user = :user)')
            ->setParameter('acknowledged', true)
            ->setParameter('acknowledgedAt', new \DateTimeImmutable())
            ->setParameter('ids', $alertIds)
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    private function applyFilters(QueryBuilder $qb, array $filters): void
    {
        if (isset($filters['sensor_id'])) {
            $qb->andWhere('sa.sensor = :sensor_id')
                ->setParameter('sensor_id', $filters['sensor_id']);
        }

        if (isset($filters['from'])) {
            $qb->andWhere('sa.createdAt >= :from')
                ->setParameter('from', $filters['from']);
        }

        if (isset($filters['to'])) {
            $qb->andWhere('sa.createdAt <= :to')
                ->setParameter('to', $filters['to']);
        }

        if (isset($filters['acknowledged'])) {
            $qb->andWhere('sa.acknowledged = :acknowledged')
                ->setParameter('acknowledged', $filters['acknowledged']);
        }

        if (isset($filters['severity'])) {
            $qb->andWhere('sa.severity = :severity')
                ->setParameter('severity', $filters['severity']);
        }
    }
}
