<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\Security\Core\Security;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\UnitOfWork;

#[AsDoctrineListener(event: Events::onFlush, priority: 0)]
class AuditSubscriber
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        if (!$em instanceof EntityManagerInterface) {
            return;
        }

        $uow = $em->getUnitOfWork();

        $this->logInsertions($em, $uow);
        $this->logUpdates($em, $uow);
        $this->logDeletions($em, $uow);
    }

    private function logInsertions(EntityManagerInterface $em, UnitOfWork $uow): void
    {
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if (!$this->isAuditable($entity)) {
                continue;
            }

            $log = $this->createLog($em, $entity, AuditLog::EVENT_CREATED, $uow->getEntityChangeSet($entity));
            $this->persistLog($em, $log);
        }
    }

    private function logUpdates(EntityManagerInterface $em, UnitOfWork $uow): void
    {
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if (!$this->isAuditable($entity)) {
                continue;
            }

            $changes = $uow->getEntityChangeSet($entity);
            if (empty($changes)) {
                continue;
            }

            $log = $this->createLog($em, $entity, AuditLog::EVENT_UPDATED, $changes);
            $this->persistLog($em, $log);
        }
    }

    private function logDeletions(EntityManagerInterface $em, UnitOfWork $uow): void
    {
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if (!$this->isAuditable($entity)) {
                continue;
            }

            $log = $this->createLog($em, $entity, AuditLog::EVENT_DELETED, null);
            $this->persistLog($em, $log);
        }
    }

    private function isAuditable(object $entity): bool
    {
        return (new \ReflectionClass($entity))->getAttributes(Auditable::class) !== [];
    }

    private function createLog(EntityManagerInterface $em, object $entity, string $eventType, ?array $changes): AuditLog
    {
        $log = new AuditLog();
        $log->setEntityClass($entity::class);
        $log->setEntityId((string) $this->getEntityIdentifier($em, $entity));
        $log->setEventType($eventType);
        $log->setUser($this->getCurrentUser());
        $log->setChanges($this->normalizeChanges($changes));

        return $log;
    }

    private function persistLog(EntityManagerInterface $em, AuditLog $log): void
    {
        $em->persist($log);
        $uow = $em->getUnitOfWork();
        $uow->computeChangeSet($em->getClassMetadata(AuditLog::class), $log);
    }

    private function getCurrentUser(): ?User
    {
        $user = $this->security->getUser();
        return $user instanceof User ? $user : null;
    }

    private function getEntityIdentifier(EntityManagerInterface $em, object $entity): mixed
    {
        $metadata = $em->getClassMetadata($entity::class);
        $identifierValues = $metadata->getIdentifierValues($entity);
        return $identifierValues[array_key_first($identifierValues)] ?? null;
    }

    private function normalizeChanges(?array $changes): ?array
    {
        if ($changes === null) {
            return null;
        }

        $normalized = [];
        foreach ($changes as $field => [$old, $new]) {
            // Skip unchanged
            if ($old === $new) {
                continue;
            }
            $normalized[$field] = [
                'old' => $this->stringify($old),
                'new' => $this->stringify($new),
            ];
        }

        return $normalized ?: null;
    }

    private function stringify(mixed $value): mixed
    {
        if ($value instanceof \Stringable) {
            return (string)$value;
        }
        if (is_object($value)) {
            return $value::class;
        }
        return $value;
    }
}
