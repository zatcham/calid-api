<?php

declare(strict_types=1);

namespace App\Device\Repository;

use App\Device\Entity\DeviceGroup;
use App\Shared\Pagination\PaginatedRepositoryTrait;
use App\Shared\Pagination\PaginationResult;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DeviceGroup>
 */
class DeviceGroupRepository extends ServiceEntityRepository
{
    use PaginatedRepositoryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DeviceGroup::class);
    }

    /**
     * Find all device groups for a user.
     *
     * @return DeviceGroup[]
     */
    public function findByUser(User $user): array
    {
        return $this->createQueryBuilder('dg')
            ->leftJoin('dg.devices', 'd')
            ->addSelect('d')
            ->where('dg.user = :user')
            ->setParameter('user', $user)
            ->orderBy('dg.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find device groups by user with pagination.
     *
     * @return PaginationResult<DeviceGroup>
     */
    public function findByUserPaginated(User $user, int $page = 1, int $limit = 20): PaginationResult
    {
        $qb = $this->createQueryBuilder('dg')
            ->where('dg.user = :user')
            ->setParameter('user', $user)
            ->orderBy('dg.name', 'ASC');

        return $this->paginate($qb, $page, $limit);
    }

    /**
     * Find a device group with all devices eagerly loaded.
     */
    public function findWithDevices(int $id): ?DeviceGroup
    {
        return $this->createQueryBuilder('dg')
            ->leftJoin('dg.devices', 'd')
            ->addSelect('d')
            ->where('dg.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
