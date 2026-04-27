<?php

declare(strict_types=1);

namespace App\Auth\Service;

use App\Auth\Entity\TwoFactorAuditLog;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

class AuditLogService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestStack $requestStack,
    ) {}

    public function log(User $user, string $eventType, ?array $metadata = null): void
    {
        $request = $this->requestStack->getCurrentRequest();

        $log = new TwoFactorAuditLog();
        $log->setUser($user);
        $log->setEventType($eventType);
        $log->setMetadata($metadata);

        if ($request) {
            $log->setIpAddress($request->getClientIp());
            $log->setUserAgent($request->headers->get('User-Agent'));
        }

        $this->entityManager->persist($log);
        $this->entityManager->flush();
    }

    public function logAsync(User $user, string $eventType, ?array $metadata = null): void
    {
        // For high-traffic scenarios, queue the log instead of immediate write
        // For now, just call log() directly
        $this->log($user, $eventType, $metadata);
    }
}
