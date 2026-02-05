<?php

declare(strict_types=1);

namespace App\Shared\Service;

use App\Shared\Doctrine\SoftDeleteFilter;
use App\Shared\Trait\SoftDeleteTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

class SoftDeleteService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ?Security $security = null,
    ) {}

    public function softDelete(object $entity): void
    {
        if (!$this->usesSoftDeleteTrait($entity)) {
            throw new \InvalidArgumentException(sprintf(
                'Entity %s does not use SoftDeleteTrait',
                get_class($entity)
            ));
        }

        $deletedBy = $this->getCurrentUserIdentifier();

        if (method_exists($entity, 'delete')) {
            $entity->delete($deletedBy);
        }

        $this->em->flush();
    }

    public function restore(object $entity): void
    {
        if (!$this->usesSoftDeleteTrait($entity)) {
            throw new \InvalidArgumentException(sprintf(
                'Entity %s does not use SoftDeleteTrait',
                get_class($entity)
            ));
        }

        if (method_exists($entity, 'restore')) {
            $entity->restore();
        }

        $this->em->flush();
    }

    public function hardDelete(object $entity): void
    {
        $this->disableSoftDeleteFilter();

        try {
            $this->em->remove($entity);
            $this->em->flush();
        } finally {
            $this->enableSoftDeleteFilter();
        }
    }

    /**
     * @param class-string $entityClass
     * @param array<string, mixed> $criteria
     * @return array<object>
     */
    public function findDeleted(string $entityClass, array $criteria = []): array
    {
        $this->disableSoftDeleteFilter();

        try {
            $qb = $this->em->createQueryBuilder()
                ->select('e')
                ->from($entityClass, 'e')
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

    /**
     * @param class-string $entityClass
     * @param array<string, mixed> $criteria
     */
    public function restoreAll(string $entityClass, array $criteria = []): int
    {
        $this->disableSoftDeleteFilter();

        try {
            $qb = $this->em->createQueryBuilder()
                ->update($entityClass, 'e')
                ->set('e.deletedAt', ':deletedAt')
                ->set('e.deletedBy', ':deletedBy')
                ->where('e.deletedAt IS NOT NULL')
                ->setParameter('deletedAt', null)
                ->setParameter('deletedBy', null);

            foreach ($criteria as $field => $value) {
                $qb->andWhere(sprintf('e.%s = :%s', $field, $field))
                    ->setParameter($field, $value);
            }

            return $qb->getQuery()->execute();
        } finally {
            $this->enableSoftDeleteFilter();
        }
    }

    /**
     * @param class-string $entityClass
     */
    public function purgeOlderThan(string $entityClass, \DateTimeInterface $before): int
    {
        $this->disableSoftDeleteFilter();

        try {
            $qb = $this->em->createQueryBuilder()
                ->delete($entityClass, 'e')
                ->where('e.deletedAt IS NOT NULL')
                ->andWhere('e.deletedAt < :before')
                ->setParameter('before', $before);

            return $qb->getQuery()->execute();
        } finally {
            $this->enableSoftDeleteFilter();
        }
    }

    private function usesSoftDeleteTrait(object $entity): bool
    {
        $traits = $this->getClassTraits(get_class($entity));

        return in_array(SoftDeleteTrait::class, $traits, true);
    }

    /**
     * @return array<string>
     */
    private function getClassTraits(string $className): array
    {
        $traits = [];

        do {
            $traits = array_merge($traits, class_uses($className) ?: []);
        } while ($className = get_parent_class($className));

        foreach ($traits as $trait) {
            $traits = array_merge($traits, $this->getTraitTraits($trait));
        }

        return array_unique($traits);
    }

    /**
     * @return array<string>
     */
    private function getTraitTraits(string $trait): array
    {
        $traits = class_uses($trait) ?: [];

        foreach ($traits as $usedTrait) {
            $traits = array_merge($traits, $this->getTraitTraits($usedTrait));
        }

        return $traits;
    }

    private function getCurrentUserIdentifier(): ?string
    {
        if ($this->security === null) {
            return null;
        }

        $user = $this->security->getUser();

        return $user?->getUserIdentifier();
    }

    private function disableSoftDeleteFilter(): void
    {
        $filters = $this->em->getFilters();
        if ($filters->isEnabled('soft_delete')) {
            $filters->disable('soft_delete');
        }
    }

    private function enableSoftDeleteFilter(): void
    {
        $filters = $this->em->getFilters();
        if (!$filters->isEnabled('soft_delete')) {
            $filters->enable('soft_delete');
        }
    }
}
