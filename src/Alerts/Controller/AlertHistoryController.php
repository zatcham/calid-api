<?php

declare(strict_types=1);

namespace App\Alerts\Controller;

use App\Alerts\Entity\SensorAlert;
use App\Alerts\Repository\SensorAlertRepository;
use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;

#[Route('/api/v1/alerts', name: 'api.v1.alerts.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Alerts', description: 'Alert history and management')]
class AlertHistoryController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly SensorAlertRepository $alertRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly SerializerInterface $serializer,
    ) {}

    #[Route('/history', name: 'history', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get alert history',
        description: 'Returns paginated alert history with optional filters'
    )]
    #[OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', default: 1))]
    #[OA\Parameter(name: 'limit', in: 'query', schema: new OA\Schema(type: 'integer', default: 20, maximum: 100))]
    #[OA\Parameter(name: 'sensor_id', in: 'query', schema: new OA\Schema(type: 'integer'))]
    #[OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date-time'))]
    #[OA\Parameter(name: 'to', in: 'query', schema: new OA\Schema(type: 'string', format: 'date-time'))]
    #[OA\Parameter(name: 'acknowledged', in: 'query', schema: new OA\Schema(type: 'boolean'))]
    #[OA\Parameter(name: 'severity', in: 'query', schema: new OA\Schema(type: 'string', enum: ['info', 'warning', 'critical']))]
    #[OA\Response(response: 200, description: 'Paginated list of alerts')]
    public function history(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));

        $filters = $this->extractFilters($request);
        $result = $this->alertRepository->findByUserPaginated($user, $filters, $page, $limit);

        $alertsData = array_map(
            fn(SensorAlert $alert) => $this->alertToArray($alert),
            $result['items']
        );

        return $this->successResponse($alertsData, meta: [
            'pagination' => [
                'page' => $result['page'],
                'limit' => $result['limit'],
                'total' => $result['total'],
                'pages' => $result['pages'],
            ],
        ]);
    }

    #[Route('/stats', name: 'stats', methods: ['GET'])]
    #[OA\Get(summary: 'Get alert statistics', description: 'Returns aggregated alert statistics')]
    #[OA\Parameter(name: 'since', in: 'query', schema: new OA\Schema(type: 'string', format: 'date-time'))]
    #[OA\Response(response: 200, description: 'Alert statistics')]
    public function stats(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $since = null;
        if ($request->query->has('since')) {
            try {
                $since = new \DateTimeImmutable($request->query->get('since'));
            } catch (\Exception) {
                return $this->errorResponse(ApiErrorCode::INVALID_INPUT, 'Invalid date format for "since" parameter');
            }
        }

        $stats = $this->alertRepository->getStatsByUser($user, $since);

        return $this->successResponse([
            'total' => $stats['total'],
            'unacknowledged' => $stats['unacknowledged'],
            'by_severity' => $stats['by_severity'],
        ]);
    }

    #[Route('/{id}', name: 'get', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[OA\Get(summary: 'Get alert details', description: 'Returns detailed information about a specific alert')]
    #[OA\Response(response: 200, description: 'Alert details')]
    #[OA\Response(response: 404, description: 'Alert not found')]
    public function get(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $alert = $this->alertRepository->find($id);

        if (!$alert || $alert->getSensor()?->getUser() !== $user) {
            return $this->notFoundResponse('Alert not found');
        }

        return $this->successResponse([
            'alert' => $this->alertToArray($alert, detailed: true),
        ]);
    }

    #[Route('/{id}/acknowledge', name: 'acknowledge', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[OA\Post(summary: 'Acknowledge an alert', description: 'Mark an alert as acknowledged')]
    #[OA\Response(response: 200, description: 'Alert acknowledged')]
    #[OA\Response(response: 404, description: 'Alert not found')]
    public function acknowledge(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $alert = $this->alertRepository->find($id);

        if (!$alert || $alert->getSensor()?->getUser() !== $user) {
            return $this->notFoundResponse('Alert not found');
        }

        if ($alert->isAcknowledged()) {
            return $this->successResponse([
                'message' => 'Alert was already acknowledged',
                'alert' => $this->alertToArray($alert),
            ]);
        }

        $alert->acknowledge();
        $this->entityManager->flush();

        return $this->successResponse([
            'message' => 'Alert acknowledged',
            'alert' => $this->alertToArray($alert),
        ]);
    }

    #[Route('/bulk/acknowledge', name: 'bulk_acknowledge', methods: ['POST'])]
    #[OA\Post(summary: 'Bulk acknowledge alerts', description: 'Acknowledge multiple alerts at once')]
    #[OA\RequestBody(
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'alert_ids', type: 'array', items: new OA\Items(type: 'integer')),
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Alerts acknowledged')]
    public function bulkAcknowledge(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $alertIds = $data['alert_ids'] ?? [];

        if (empty($alertIds)) {
            return $this->errorResponse(ApiErrorCode::INVALID_INPUT, 'No alert IDs provided');
        }

        if (!is_array($alertIds)) {
            return $this->errorResponse(ApiErrorCode::INVALID_INPUT, 'alert_ids must be an array');
        }

        $alertIds = array_filter($alertIds, 'is_int');
        if (count($alertIds) > 100) {
            return $this->errorResponse(ApiErrorCode::INVALID_INPUT, 'Maximum 100 alerts can be acknowledged at once');
        }

        $updated = $this->alertRepository->bulkAcknowledge($alertIds, $user);

        return $this->successResponse([
            'message' => sprintf('%d alerts acknowledged', $updated),
            'acknowledged_count' => $updated,
        ]);
    }

    #[Route('/bulk/dismiss', name: 'bulk_dismiss', methods: ['POST'])]
    #[OA\Post(summary: 'Bulk dismiss alerts', description: 'Dismiss multiple alerts (same as acknowledge)')]
    public function bulkDismiss(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->bulkAcknowledge($request, $user);
    }

    private function extractFilters(Request $request): array
    {
        $filters = [];

        if ($request->query->has('sensor_id')) {
            $filters['sensor_id'] = $request->query->getInt('sensor_id');
        }

        if ($request->query->has('from')) {
            try {
                $filters['from'] = new \DateTimeImmutable($request->query->get('from'));
            } catch (\Exception) {
                // Ignore invalid dates
            }
        }

        if ($request->query->has('to')) {
            try {
                $filters['to'] = new \DateTimeImmutable($request->query->get('to'));
            } catch (\Exception) {
                // Ignore invalid dates
            }
        }

        if ($request->query->has('acknowledged')) {
            $filters['acknowledged'] = $request->query->getBoolean('acknowledged');
        }

        if ($request->query->has('severity')) {
            $filters['severity'] = $request->query->get('severity');
        }

        return $filters;
    }

    private function alertToArray(SensorAlert $alert, bool $detailed = false): array
    {
        $data = [
            'id' => $alert->getId(),
            'message' => $alert->getMessage(),
            'severity' => $alert->getSeverity(),
            'acknowledged' => $alert->isAcknowledged(),
            'created_at' => $alert->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            'sensor' => [
                'id' => $alert->getSensor()?->getId(),
                'name' => $alert->getSensor()?->getName(),
                'unique_id' => $alert->getSensor()?->getUniqueId(),
            ],
        ];

        if ($detailed) {
            $data['acknowledged_at'] = $alert->getAcknowledgedAt()?->format(\DateTimeInterface::ATOM);
            $condition = $alert->getAlertCondition();
            if ($condition) {
                $data['condition'] = [
                    'id' => $condition->getId(),
                    'condition' => $condition->getCondition(),
                    'threshold' => $condition->getThreshold(),
                    'data_type' => $condition->getDataType(),
                ];
            }
        }

        return $data;
    }
}
