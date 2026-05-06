<?php

declare(strict_types=1);

namespace App\Sensor\Controller;

use App\Alerts\Service\SensorAlertService;
use App\Shared\Service\InfluxDBService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use OpenApi\Attributes as OA;

/**
 * M2M (Machine-to-Machine) API controller for sensor data ingestion as backup to MQTT.
 * These endpoints are authenticated via API keys, not user sessions.
 * Security is handled by the M2M authenticator, not IsGranted attributes.
 */
#[OA\Tag(name: 'Sensor - M2M API', description: 'Endpoints for machine-to-machine sensor data ingestion')]
class SensorApiController extends AbstractController
{
    public function __construct(
        private readonly ValidatorInterface $validator
    ) {}

    #[Route('/api/v1/sensor/m2m/data', name: 'api.sensor.m2m.data-write', methods: ['POST'])]
    #[Route('/api/sensor/m2m/data', name: 'api.sensor.m2m.legacy.data-write', methods: ['POST'])]
    #[OA\Post(description: 'Write data from sensor to DB')]
    public function writeData(
        Request $request,
        InfluxDBService $influxDBService,
        SensorAlertService $alertService
    ): JsonResponse {
        try {
            $contentType = strtolower((string) $request->headers->get('Content-Type', ''));
            if ($contentType === '') {
                return new JsonResponse(
                    ['status' => 'error', 'message' => 'Content-Type header is required'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            if (!str_starts_with($contentType, 'application/json')) {
                return new JsonResponse(
                    ['status' => 'error', 'message' => 'Unsupported content type'],
                    Response::HTTP_UNSUPPORTED_MEDIA_TYPE
                );
            }

            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);

            if (!is_array($data)) {
                return new JsonResponse(
                    ['status' => 'error', 'message' => 'Invalid JSON data'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            // Validate input schema
            $constraints = new Assert\Collection([
                'fields' => [
                    'time' => new Assert\Required([new Assert\Type('string'), new Assert\NotBlank()]),
                    'sensor_id' => new Assert\Required([new Assert\Type('string'), new Assert\NotBlank()]),
                    'data_type' => new Assert\Required([new Assert\Type('string'), new Assert\NotBlank()]),
                    'value' => new Assert\Required([new Assert\Type('numeric'), new Assert\NotBlank()]),
                    'unit' => new Assert\Required([new Assert\Type('string'), new Assert\NotBlank()]),
                ],
                'allowExtraFields' => false
            ]);

            $pointData = [];
            foreach ($data as $entry) {
                $violations = $this->validator->validate($entry, $constraints);
                if (count($violations) > 0) {
                    return new JsonResponse([
                        'status' => 'error',
                        'message' => 'Validation failed',
                        'errors' => (string) $violations
                    ], Response::HTTP_BAD_REQUEST);
                }

                // Sanitize and validate value
                $value = filter_var($entry['value'], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
                if ($value === false || !is_numeric($value)) {
                    return new JsonResponse([
                        'status' => 'error',
                        'message' => 'Invalid value format'
                    ], Response::HTTP_BAD_REQUEST);
                }

                $alertService->checkAndTriggerAlert($entry['sensor_id'], $entry['data_type'], $value);

                $pointData[] = [
                    'measurement' => 'sensorData',
                    'tags' => [
                        'sensor_id' => $entry['sensor_id'],
                        'data_type' => $entry['data_type'],
                        'unit' => $entry['unit'],
                    ],
                    'fields' => [
                        'value' => (float) $value,
                    ],
                    'time' => $entry['time']
                ];
            }

            $influxDBService->writeData($pointData);

            return new JsonResponse(['status' => 'success']);

        } catch (\JsonException $e) {
            return new JsonResponse(
                ['status' => 'error', 'message' => 'Invalid JSON format'],
                Response::HTTP_BAD_REQUEST
            );
        } catch (\Exception $e) {
            // Log the error but don't expose details
            error_log($e->getMessage());
            return new JsonResponse(
                ['status' => 'error', 'message' => 'Internal server error'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    #[Route('/api/v1/sensor/m2m/heartbeat', name: 'api.sensor.m2m.heartbeat', methods: ['GET'])]
    #[Route('/api/sensor/m2m/heartbeat', name: 'api.sensor.m2m.legacy.heartbeat', methods: ['GET'])]
    public function heartbeat(): JsonResponse
    {
        return new JsonResponse(['status' => 'success']);
    }
}
