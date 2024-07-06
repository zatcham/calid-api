<?php
namespace App\Controller\Api\V1\Sensors;

use App\Entity\Sensor;
use App\Service\InfluxDBService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Handles read/write operations between API and InfluxDB for sensor data
 */
class SensorInfluxController extends AbstractController
{
    private InfluxDBService $influxDBService;
    private LoggerInterface $logger;

    /**
     * SensorInfluxController constructor.
     * @param InfluxDBService $influxDBService
     * @param LoggerInterface $logger
     */
    public function __construct(InfluxDBService $influxDBService, LoggerInterface $logger)
    {
        $this->influxDBService = $influxDBService;
        $this->logger = $logger;
    }

    /**
     * Get sensor data based on user selection
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/api/v1/sensor/data/', name: 'api.sensor.data-query', methods: ['GET', 'OPTIONS'])]
    public function querySensorData(Request $request): JsonResponse
    {
        try {
            $sensorIds = $request->query->all('sensorIds', []); // Array of sensor IDs
            $startDate = $request->query->get('startDate', '-7d'); // Default to the past 7 days if not provided
            $endDate = $request->query->get('endDate', 'now()'); // Default to current time if not provided
            $dataTypes = $request->query->all('dataTypes', []); // Array of selected data types (e.g., temperature, humidity)
            // Check if the start/end date is empty, if so set defaults. This is needed as form submits those values even if not set
            if (empty($startDate)) {
                $startTimestamp = '-7d'; // Default val
            } else {
                $startTimestamp = new DateTime($startDate); // Convert to ms since epoch
                $startTimestamp = $startTimestamp->getTimestamp();
            }
            if (empty($endDate)) {
                $endTimestamp = 'now()'; // Default val
            } else {
                $endTimestamp = new DateTime($endDate); // Convert to ms since epoch
                $endTimestamp = $endTimestamp->getTimestamp();
            }

            $queries = [];
            foreach ($sensorIds as $sensorId) {
                $query = sprintf(
                    'from(bucket: "%s") |> range(start: %s, stop: %s) |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s")',
                    $_ENV['INFLUXDB_BUCKET'],
                    $startTimestamp ,
                    $endTimestamp,
                    $sensorId
                );

                if (!empty($dataTypes)) {
                    // prepare data types array for Flux query
                    $fluxDataTypesArray = '[' . implode(',', array_map(function ($type) {
                            return '"' . $type . '"';
                        }, $dataTypes)) . ']';

                    $query .= sprintf(' |> filter(fn: (r) => contains(value: r.data_type, set: %s))', $fluxDataTypesArray);
                }

                $sensorData = $this->influxDBService->queryData($query);
                $queries = array_merge($queries, $this->processSensorDataResponse($sensorData));
            }
            return new JsonResponse($queries, 200);
        } catch (\Exception $e) {
            $this->logger->error('Failed to query sensor data from InfluxDB', ['exception' => $e]);
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Get last 7 days of sensor data from InfluxDB
     * @param Request $request
     * @param EntityManagerInterface $em
     * @return JsonResponse
     */

    #[Route('/api/v1/sensor/data/last-7', name: 'api.sensor.data-last-7', methods: ['GET'])]
    public function getLast7DaysData(Request $request, EntityManagerInterface $em): JsonResponse
    {
        try {
            $sensorId = $request->query->get('sensorId');
            // Checks
            if (empty($sensorId)) {
                return new JsonResponse(['status' => 'error', 'message' => 'Sensor ID is required'], 400);
            }
            $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $sensorId]); // Get sensor

            if (!$sensor) {
                return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
            }
            $user = $this->getUser();
            if (!$user) {
                return new JsonResponse(['message' => 'Not authorized'], Response::HTTP_UNAUTHORIZED);
            }
            if ($sensor->getUser() !== $user) {
                return new JsonResponse(['message' => 'Forbidden'], Response::HTTP_FORBIDDEN);
            }

            $query = sprintf(
                'from(bucket: "%s") |> range(start: -7d) |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s")',
                $_ENV['INFLUXDB_BUCKET'],
                $sensorId
            );

            $sensorData = $this->influxDBService->queryData($query);
            if (empty($sensorData)) {
                return new JsonResponse(['status' => 'error', 'message' => 'No data found for the specified sensor'], 404);
            }

            $processedData = $this->processSensorDataResponse($sensorData);

            return new JsonResponse($processedData, 200);
        } catch (\Exception $e) {
            $this->logger->error('Failed to query sensor data from InfluxDB', ['exception' => $e]);
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Get all sensor averages for the last year
     * @param InfluxDBService $DBService
     * @return JsonResponse
     * @throws \Exception
     */
    #[Route('/api/v1/sensors/averages', name: 'api.sensor-averages', methods: ['GET'])]
    public function getAllSensorAverages() : JsonResponse {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], Response::HTTP_UNAUTHORIZED);
        }
        $sensors = $user->getSensors();
        $sensorIds = [];

        foreach ($sensors as $sensor) {
            if ($sensor->isShownOnAverage()) {
                $sensorIds[] = $sensor->getUniqueId();
            }
        }
        if (empty($sensorIds)) {
            return new JsonResponse(['message' => 'No sensors to show averages for'], Response::HTTP_OK);
        }
        $sensorIdsArray = '["' . implode('", "', $sensorIds) . '"]';

        $fluxQuery = sprintf(
            'from(bucket: "%s")
                |> range(start: -1y)
                |> filter(fn: (r) => r._measurement == "sensorData")
                |> filter(fn: (r) => contains(value: r.sensor_id, set: %s))
                |> filter(fn: (r) => r.data_type == "temperature")
                |> aggregateWindow(every: 1mo, fn: mean)
                |> group(columns: ["_time"])
                |> mean()
                |> yield(name: "mean")',
            $_ENV['INFLUXDB_BUCKET'],
            $sensorIdsArray
        );

        $tables = $this->influxDBService->queryData($fluxQuery);
        $monthlyAverages = [];

        foreach ($tables as $table) {
            foreach ($table->records as $record) {
                $time = $record->getTime(); // Assume this is a string in ISO 8601 format
                $value = $record->getValue();
                $yearMonth = (new \DateTime($time))->format('Y-m'); ;
                $monthlyAverages[$time] = $record->getValue();
//                $monthlyAverages[] = $yearMonth;
            }
        }
        return new JsonResponse($monthlyAverages, Response::HTTP_OK);
    }

    /**
     * Process the response from InfluxDB (FluxTables) into a more readable format
     * @param $tables
     * @return array
     */
    private function processSensorDataResponse($tables): array
    {
        $processedData = [];

        $records = array_merge(...array_map(function ($table): array {
            return $table->records;
        }, $tables));

        $values = array_map(function ($record): array {
            return $record->values;
        }, $records);

        foreach($values as $value) {
            $processedData[] = [
                'time' => $value['_time'],
                'data_type' => ucfirst($value['data_type']),
                'unit' => ucfirst($value['unit']),
                'sensor_id' => $value['sensor_id'],
                'value' => $value['_value'],
            ];

        }

        return $processedData;
    }
}
