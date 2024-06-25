<?php
namespace App\Controller\Api\V1\Sensors;

use App\Service\InfluxDBService;
use DateTime;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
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
     * Write sensor data to InfluxDB
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/sensor/data/write', name: 'api.sensor.data-write', methods: ['POST'])]
    public function writeData(Request $request): JsonResponse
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
