<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class AuditService
{
    public function __construct(
        private readonly AuditLogRepository $repository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function log(User $user, string $eventType, object $entity, ?array $changes = null, ?array $metadata = null): void
    {
        $log = new AuditLog();
        $log->setUser($user);
        $log->setEventType($eventType);
        $log->setEntityClass($entity::class);
        // Assuming entity has getId() - standard in this project
        $log->setEntityId((string) (method_exists($entity, 'getId') ? $entity->getId() : '0'));
        $log->setChanges($changes);
        $log->setMetadata($metadata);

        $this->entityManager->persist($log);
        $this->entityManager->flush();
    }

    /**
     * @return AuditLog[]
     */
    public function history(string $entityClass, string $entityId, int $limit = 50, int $offset = 0): array
    {
        return $this->repository->findByEntity($entityClass, $entityId, $limit, $offset);
    }
}
