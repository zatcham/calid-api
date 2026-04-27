<?php

declare(strict_types=1);

namespace App\Sensor\Controller;

use App\Sensor\DTO\SensorDataQuery;
use App\Sensor\Entity\Sensor;
use App\Sensor\Service\ExportService;
use App\Sensor\Service\InfluxQueryBuilder;
use App\Sensor\Service\SensorDataProcessor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use OpenApi\Attributes as OA;

/**
 * API controller for sensor data queries from InfluxDB.
 * All endpoints require authentication.
 */
#[Route('/api/v1/sensors', name: 'api.sensor.data.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class SensorInfluxController extends AbstractController
{
    public function __construct(
        private readonly InfluxQueryBuilder $queryBuilder,
        private readonly SensorDataProcessor $dataProcessor,
        private readonly ExportService $exportService
    ) {}

    #[Route('/data', name: 'api.sensor.data-query', methods: ['GET'])]
    #[OA\Get(description: 'Returns sensor data for the given query', summary: 'Query sensor data')]
//    #[OA\RequestBody(required: true, content: new OA\JsonConte)]
    #[OA\Response(response: 200, description: 'Sensor data')]
    #[OA\Response(response: 400, description: 'Invalid query')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    #[OA\Response(response: 403, description: 'Access denied')]
    public function querySensorData(SensorDataQuery $queryDto): JsonResponse
    {
        // DTO is automatically created and validated by the Value Resolver
        $query = $this->queryBuilder->buildQuery($queryDto);
        $raw_data = $this->queryBuilder->executeQuery($query);
        $processedData = $this->dataProcessor->process($raw_data, $this->getUser());

        return $this->json($processedData);
    }

    #[Route('/export', name: 'api.sensor.export', methods: ['GET'])]
    #[OA\Get(description: 'Returns a CSV file containing sensor data for the given query')]
//    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SensorDataQuery'))]
    #[OA\Response(response: 200, description: 'Download URL')]
    #[OA\Response(response: 400, description: 'Invalid query')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    #[OA\Response(response: 403, description: 'Access denied')]
    public function exportSensorData(SensorDataQuery $queryDto, Request $request): JsonResponse
    {
        $query = $this->queryBuilder->buildQuery($queryDto);
        $raw_data = $this->queryBuilder->executeQuery($query);
        $processedData = $this->dataProcessor->process($raw_data, $this->getUser());

        $format = $request->query->get('format', 'csv');
        $downloadUrl = $this->exportService->export($processedData, $format);

        return $this->json(['download_url' => $downloadUrl]);
    }

    #[Route('/{id}/latest', name: 'api.sensor.data-latest', methods: ['GET'])]
    #[IsGranted('VIEW', 'sensor')] // Security is now declarative and reusable
    #[OA\Get(description: 'Returns the latest sensor data for the given sensor')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))]
    #[OA\Response(response: 200, description: 'Sensor data')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    #[OA\Response(response: 403, description: 'Access denied')]
    public function getLatestSensorData(Sensor $sensor): JsonResponse
    {
        $query = $this->queryBuilder->buildLatestQuery($sensor);
        $raw_data = $this->queryBuilder->executeQuery($query);
        $processedData = $this->dataProcessor->process($raw_data, $this->getUser());

        return $this->json($processedData);
    }

    #[Route('/averages', name: 'api.sensor-averages', methods: ['GET'])]
    #[OA\Get(description: 'Returns averages for all sensors')]
    #[OA\Response(response: 200, description: 'Sensor averages')]
    #[OA\Response(response: 403, description: 'Access denied')]
    #[IsGranted('VIEW', 'sensor', message: 'Access denied. You do not have permission to view sensor averages.')]
    public function getSensorAverages(): JsonResponse
    {
        $user = $this->getUser();
        if ($user === null) {
            return $this->json(['error' => 'User not authenticated'], 403);
        }
        $query = $this->queryBuilder->buildAveragesQuery($user);
        $raw_data = $this->queryBuilder->executeQuery($query);
        // Averages might have a different processing step
        $processedAverages = $this->dataProcessor->processAverages($raw_data);

        return $this->json($processedAverages);
    }
}