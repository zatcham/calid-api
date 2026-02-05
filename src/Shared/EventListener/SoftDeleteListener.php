<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use App\Shared\Attribute\SoftDeletable;
use App\Shared\Trait\SoftDeleteTrait;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Bundle\SecurityBundle\Security;

#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::preRemove)]
class SoftDeleteListener
{
    public function __construct(
        private readonly ?Security $security = null,
    ) {}

    public function onFlush(OnFlushEventArgs $event): void
    {
        $em = $event->getObjectManager();
        $uow = $em->getUnitOfWork();

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if (!$this->isSoftDeletable($entity)) {
                continue;
            }

            $this->softDeleteEntity($em, $entity);
            $em->persist($entity);

            $classMetadata = $em->getClassMetadata(get_class($entity));
            $uow->computeChangeSet($classMetadata, $entity);

            // Handle cascade soft delete
            if ($this->shouldCascade($entity)) {
                $this->cascadeSoftDelete($em, $entity, $classMetadata);
            }
        }
    }

    public function preRemove(PreRemoveEventArgs $event): void
    {
        $entity = $event->getObject();

        if (!$this->isSoftDeletable($entity)) {
            return;
        }

        // The actual soft delete is handled in onFlush
        // This is here for compatibility with code that triggers preRemove directly
    }

    private function isSoftDeletable(object $entity): bool
    {
        return $this->usesSoftDeleteTrait($entity) || $this->hasSoftDeletableAttribute($entity);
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

    private function hasSoftDeletableAttribute(object $entity): bool
    {
        $reflection = new \ReflectionClass($entity);
        $attributes = $reflection->getAttributes(SoftDeletable::class);

        return count($attributes) > 0;
    }

    private function getSoftDeletableAttribute(object $entity): ?SoftDeletable
    {
        $reflection = new \ReflectionClass($entity);
        $attributes = $reflection->getAttributes(SoftDeletable::class);

        if (count($attributes) === 0) {
            return null;
        }

        return $attributes[0]->newInstance();
    }

    private function softDeleteEntity(EntityManagerInterface $em, object $entity): void
    {
        $deletedBy = null;

        if ($this->security !== null) {
            $user = $this->security->getUser();
            if ($user !== null) {
                $deletedBy = $user->getUserIdentifier();
            }
        }

        if (method_exists($entity, 'delete')) {
            $entity->delete($deletedBy);
        } elseif (method_exists($entity, 'setDeletedAt')) {
            $entity->setDeletedAt(new \DateTimeImmutable());
            if (method_exists($entity, 'setDeletedBy')) {
                $entity->setDeletedBy($deletedBy);
            }
        }
    }

    private function shouldCascade(object $entity): bool
    {
        $attribute = $this->getSoftDeletableAttribute($entity);

        return $attribute === null || $attribute->cascade;
    }

    /**
     * @param ClassMetadata<object> $classMetadata
     */
    private function cascadeSoftDelete(EntityManagerInterface $em, object $entity, ClassMetadata $classMetadata): void
    {
        $uow = $em->getUnitOfWork();

        foreach ($classMetadata->getAssociationMappings() as $association) {
            if (!isset($association['cascade']) || !in_array('remove', $association['cascade'], true)) {
                continue;
            }

            $relatedEntities = $classMetadata->getFieldValue($entity, $association['fieldName']);

            if ($relatedEntities === null) {
                continue;
            }

            if (!is_iterable($relatedEntities)) {
                $relatedEntities = [$relatedEntities];
            }

            foreach ($relatedEntities as $relatedEntity) {
                if (!$this->isSoftDeletable($relatedEntity)) {
                    continue;
                }

                $this->softDeleteEntity($em, $relatedEntity);
                $em->persist($relatedEntity);

                $relatedMetadata = $em->getClassMetadata(get_class($relatedEntity));
                $uow->computeChangeSet($relatedMetadata, $relatedEntity);
            }
        }
    }
}
