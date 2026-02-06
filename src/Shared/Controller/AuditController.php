<?php

declare(strict_types=1);

namespace App\Shared\Controller;

use App\Shared\Audit\AuditService;
use App\Shared\Response\ApiResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;

class AuditController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(private readonly AuditService $auditService)
    {
    }

    public function history(string $class, string $id, Request $request)
    {
        $limit = (int) $request->query->get('limit', 50);
        $offset = (int) $request->query->get('offset', 0);
        $logs = $this->auditService->history($class, $id, $limit, $offset);

        return $this->successResponse([
            'logs' => array_map(fn ($log) => [
                'event' => $log->getEventType(),
                'changes' => $log->getChanges(),
                'metadata' => $log->getMetadata(),
                'created_at' => $log->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ], $logs),
        ]);
    }
}
