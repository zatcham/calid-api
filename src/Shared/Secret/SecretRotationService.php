<?php

declare(strict_types=1);

namespace App\Shared\Secret;

use App\Shared\Audit\AuditLog;
use App\Shared\Audit\AuditLogRepository;
use App\User\Entity\User;

class SecretRotationService
{
    public function __construct(private readonly AuditLogRepository $auditLogRepository)
    {
    }

    public function rotate(string $name, callable $rotator, ?User $actor = null): void
    {
        $rotator();

        $log = new AuditLog();
        $log->setEntityClass('secret');
        $log->setEntityId($name);
        $log->setEventType(AuditLog::EVENT_ROTATED);
        $log->setUser($actor);
        $log->setMetadata(['name' => $name]);

        $em = $this->auditLogRepository->getEntityManager();
        $em->persist($log);
        $em->flush();
    }
}
