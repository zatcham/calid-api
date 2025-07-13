<?php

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

#[Route('/api/v1/sensors', name: 'api.sensor.data.')]
class SensorInfluxController extends AbstractController
{
    public function __construct(
        private readonly InfluxQueryBuilder $queryBuilder,
        private readonly SensorDataProcessor $dataProcessor,
        private readonly ExportService $exportService
    ) {}

    #[Route('/data', name: 'api.sensor.data-query', methods: ['GET'])]
    public function querySensorData(SensorDataQuery $queryDto): JsonResponse
    {
        // DTO is automatically created and validated by the Value Resolver
        $query = $this->queryBuilder->buildQuery($queryDto);
        $raw_data = $this->queryBuilder->executeQuery($query);
        $processedData = $this->dataProcessor->process($raw_data, $this->getUser());

        return $this->json($processedData);
    }

    #[Route('/export', name: 'api.sensor.export', methods: ['GET'])]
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
    public function getLatestSensorData(Sensor $sensor): JsonResponse
    {
        $query = $this->queryBuilder->buildLatestQuery($sensor);
        $raw_data = $this->queryBuilder->executeQuery($query);
        $processedData = $this->dataProcessor->process($raw_data, $this->getUser());

        return $this->json($processedData);
    }

    #[Route('/averages', name: 'api.sensor-averages', methods: ['GET'])]
    public function getSensorAverages(): JsonResponse
    {
        $user = $this->getUser();
        $query = $this->queryBuilder->buildAveragesQuery($user);
        $raw_data = $this->queryBuilder->executeQuery($query);
        // Averages might have a different processing step
        $processedAverages = $this->dataProcessor->processAverages($raw_data);

        return $this->json($processedAverages);
    }
}