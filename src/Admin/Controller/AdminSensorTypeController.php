<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Device\Enum\SensorType;
use App\Shared\Response\ApiResponseTrait;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin controller for managing sensor types.
 * All endpoints require ROLE_ADMIN.
 */
#[Route('/api/v1/admin/sensor-types', name: 'api.admin.sensor_types.')]
#[IsGranted('ROLE_ADMIN')]
#[OA\Tag(name: 'Admin - Sensor Types', description: 'Admin endpoints for managing sensor types')]
class AdminSensorTypeController extends AbstractController
{
    use ApiResponseTrait;

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(summary: 'List all sensor types', description: 'Returns all available sensor types')]
    #[OA\Response(response: 200, description: 'List of sensor types')]
    public function list(): JsonResponse
    {
        $sensorTypes = [];

        foreach (SensorType::cases() as $type) {
            $sensorTypes[] = [
                'id' => $type->value,
                'name' => $type->name,
                'display_name' => $type->getDisplayName(),
                'protocol' => $type->getProtocol(),
                'data_types' => $type->getDataTypes(),
                'required_pins' => $type->getRequiredPins(),
                'enabled' => true, // All enum types are enabled by default
            ];
        }

        return $this->successResponse($sensorTypes);
    }

    #[Route('/{id}', name: 'get', methods: ['GET'])]
    #[OA\Get(summary: 'Get sensor type details')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Sensor type details')]
    #[OA\Response(response: 404, description: 'Sensor type not found')]
    public function get(string $id): JsonResponse
    {
        $type = SensorType::tryFrom($id);

        if (!$type) {
            return $this->notFoundResponse('Sensor type not found');
        }

        return $this->successResponse([
            'id' => $type->value,
            'name' => $type->name,
            'display_name' => $type->getDisplayName(),
            'protocol' => $type->getProtocol(),
            'data_types' => $type->getDataTypes(),
            'required_pins' => $type->getRequiredPins(),
            'enabled' => true,
        ]);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[OA\Post(summary: 'Create sensor type (not supported for enum-based types)')]
    #[OA\Response(response: 400, description: 'Sensor types are defined as enums and cannot be created dynamically')]
    public function create(): JsonResponse
    {
        return $this->errorResponse(
            \App\Shared\Response\ApiErrorCode::BAD_REQUEST,
            'Sensor types are defined as system enums and cannot be created dynamically. Contact a developer to add new sensor types.'
        );
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'])]
    #[OA\Put(summary: 'Update sensor type (not supported for enum-based types)')]
    #[OA\Response(response: 400, description: 'Sensor types are defined as enums and cannot be modified')]
    public function update(string $id): JsonResponse
    {
        return $this->errorResponse(
            \App\Shared\Response\ApiErrorCode::BAD_REQUEST,
            'Sensor types are defined as system enums and cannot be modified dynamically.'
        );
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[OA\Delete(summary: 'Delete sensor type (not supported for enum-based types)')]
    #[OA\Response(response: 400, description: 'Sensor types are defined as enums and cannot be deleted')]
    public function delete(string $id): JsonResponse
    {
        return $this->errorResponse(
            \App\Shared\Response\ApiErrorCode::BAD_REQUEST,
            'Sensor types are defined as system enums and cannot be deleted.'
        );
    }
}
