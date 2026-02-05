<?php

declare(strict_types=1);

namespace App\Shared\Repository;

use Doctrine\ORM\QueryBuilder;

/**
 * Trait for repositories of entities that use soft delete.
 * Add this trait to your repository class to get soft delete aware query methods.
 *
 * @method QueryBuilder createQueryBuilder(string $alias, ?string $indexBy = null)
 * @method object|null find(mixed $id, ?int $lockMode = null, ?int $lockVersion = null)
 */
trait SoftDeleteRepositoryTrait
{
    /**
     * @param array<string, mixed> $criteria
     * @return array<object>
     */
    public function findWithDeleted(array $criteria = []): array
    {
        $this->disableSoftDeleteFilter();

        try {
            $qb = $this->createQueryBuilderWithDeleted('e');

            foreach ($criteria as $field => $value) {
                $qb->andWhere(sprintf('e.%s = :%s', $field, $field))
                    ->setParameter($field, $value);
            }

            return $qb->getQuery()->getResult();
        } finally {
            $this->enableSoftDeleteFilter();
        }
    }

    /**
     * @param array<string, mixed> $criteria
     * @return array<object>
     */
    public function findOnlyDeleted(array $criteria = []): array
    {
        $this->disableSoftDeleteFilter();

        try {
            $qb = $this->createQueryBuilder('e')
                ->where('e.deletedAt IS NOT NULL');

            foreach ($criteria as $field => $value) {
                $qb->andWhere(sprintf('e.%s = :%s', $field, $field))
                    ->setParameter($field, $value);
            }

            return $qb->getQuery()->getResult();
        } finally {
            $this->enableSoftDeleteFilter();
        }
    }

    public function restore(int|string $id): ?object
    {
        $this->disableSoftDeleteFilter();

        try {
            $entity = $this->find($id);

            if ($entity === null) {
                return null;
            }

            if (!method_exists($entity, 'restore')) {
                throw new \RuntimeException(sprintf(
                    'Entity %s does not have a restore method. Make sure it uses SoftDeleteTrait.',
                    get_class($entity)
                ));
            }

            $entity->restore();
            $this->getEntityManager()->flush();

            return $entity;
        } finally {
            $this->enableSoftDeleteFilter();
        }
    }

    public function createQueryBuilderWithDeleted(string $alias): QueryBuilder
    {
        $this->disableSoftDeleteFilter();

        return $this->createQueryBuilder($alias);
    }

    /**
     * @param array<string, mixed> $criteria
     */
    public function countDeleted(array $criteria = []): int
    {
        $this->disableSoftDeleteFilter();

        try {
            $qb = $this->createQueryBuilder('e')
                ->select('COUNT(e)')
                ->where('e.deletedAt IS NOT NULL');

            foreach ($criteria as $field => $value) {
                $qb->andWhere(sprintf('e.%s = :%s', $field, $field))
                    ->setParameter($field, $value);
            }

            return (int) $qb->getQuery()->getSingleScalarResult();
        } finally {
            $this->enableSoftDeleteFilter();
        }
    }

    public function findDeletedById(int|string $id): ?object
    {
        $this->disableSoftDeleteFilter();

        try {
            $qb = $this->createQueryBuilder('e')
                ->where('e.id = :id')
                ->andWhere('e.deletedAt IS NOT NULL')
                ->setParameter('id', $id);

            return $qb->getQuery()->getOneOrNullResult();
        } finally {
            $this->enableSoftDeleteFilter();
        }
    }

    private function disableSoftDeleteFilter(): void
    {
        $em = $this->getEntityManager();
        $filters = $em->getFilters();

        if ($filters->isEnabled('soft_delete')) {
            $filters->disable('soft_delete');
        }
    }

    private function enableSoftDeleteFilter(): void
    {
        $em = $this->getEntityManager();
        $filters = $em->getFilters();

        if (!$filters->isEnabled('soft_delete')) {
            $filters->enable('soft_delete');
        }
    }
}
