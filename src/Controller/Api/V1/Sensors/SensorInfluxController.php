<?php
namespace App\Controller\Api\V1\Sensors;

use App\Service\InfluxDBService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class SensorInfluxController extends AbstractController
{
    private InfluxDBService $influxDBService;
    private LoggerInterface $logger;

    public function __construct(InfluxDBService $influxDBService, LoggerInterface $logger)
    {
        $this->influxDBService = $influxDBService;
        $this->logger = $logger;
    }

    #[Route('/sensor/data/write', name: 'api.sensor.data-write', methods: ['POST'])]
    public function writeDataP(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (!$data) {
                return new JsonResponse(['status' => 'error', 'message' => 'Invalid JSON data'], 400);
            }

            if (!isset($data['time'], $data['sensor_id'], $data['data_type'], $data['value'], $data['unit'])) {
                return new JsonResponse(['status' => 'error', 'message' => 'Missing required fields'], 400);
            }

            // Prepare the data for InfluxDB
            $pointData = [
                [
                    'measurement' => 'sensor_data',
                    'tags' => [
                        'sensor_id' => $data['sensor_id'],
                        'data_type' => $data['data_type'],
                        'unit' => $data['unit'],
                    ],
                    'fields' => [
                        'value' => $data['value']
                    ],
                    'time' => $data['time'] // Will be converted into Ns in the service
                ]
            ];

            $this->influxDBService->writeData($pointData);
            return new JsonResponse(['status' => 'success']);
        } catch (\Exception $e) {
            $this->logger->error('Failed to write data to InfluxDB', ['exception' => $e]);
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    #[Route('/sensor/data/', name: 'api.sensor.data-query', methods: ['GET', 'OPTIONS'])]
    public function querySensorData(Request $request): JsonResponse
    {
        try {
            $sensorIds = $request->query->all('sensorIds', []); // Array of sensor IDs
            $startDate = $request->query->get('start_date', '-7d'); // Default to the past 7 days if not provided
//            $endDate = $request->query->get('end_date', 'now()'); // Default to current time if not provided
            $dataTypes = $request->query->all('data_types', []); // Array of selected data types (e.g., temperature, humidity)

            $queries = [];
            foreach ($sensorIds as $sensorId) {
                $query = sprintf(
                    'from(bucket: "%s") |> range(start: %s) |> filter(fn: (r) => r._measurement == "sensor_data" and r.sensor_id == "%s")',
                    $_ENV['INFLUXDB_BUCKET'],
                    $startDate,
                    $sensorId
                );

                if (!empty($dataTypes)) {
                    $query .= sprintf(' |> filter(fn: (r) => r.data_type in %s)', json_encode($dataTypes));
                }

                $sensorData = $this->influxDBService->queryData($query);
                $queries = array_merge($queries, $this->processSensorDataResponse(json_encode($sensorData, JSON_PRETTY_PRINT)));
            }
//            foreach ($queries as $query) {
//                $proccessedData[] = $this->processSensorDataResponse(json_encode($query, JSON_PRETTY_PRINT));
//            }

            return new JsonResponse($queries, 200);
        } catch (\Exception $e) {
            $this->logger->error('Failed to query sensor data from InfluxDB', ['exception' => $e]);
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    private function getData(string $sensorId)
    {
        try {
            $timeRange = '-7d'; // Default to the past 7 days if not provided
            $query = sprintf(
                'from(bucket: "%s") |> range(start: %s) |> filter(fn: (r) => r._measurement == "sensor_data" and r.sensor_id == "%s")',
                $_ENV['INFLUXDB_BUCKET'],
                $timeRange,
                $sensorId
            );
            $tables = $this->influxDBService->queryData($query);
            return $this->processSensorDataResponse(json_encode($tables, JSON_PRETTY_PRINT));
        } catch (\Exception $e) {
            $this->logger->error('Failed to query sensor data from InfluxDB', ['exception' => $e]);
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    // Process the response from InfluxDB to a more readable format
    private function processSensorDataResponse($tables)
    {
        $processedData = [];

        $tables = json_decode($tables, true);

        foreach ($tables as $entry) {
            $record = $entry['records'][0]['values']; // Assuming each entry has only one record

            if (!isset($record['unit'])) {
                $record['unit'] = 'N/A';
            }
            $processedData[] = [
                'time' => $record['_time'],
                'data_type' => $record['data_type'],
                'unit' => $record['unit'],
                'sensor_id' => $record['sensor_id'],
                'value' => $record['_value'],
            ];
        }

        return $processedData;
    }
}
