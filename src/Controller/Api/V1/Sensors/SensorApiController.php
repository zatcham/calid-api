<?php

namespace App\Controller\Api\V1\Sensors;

use App\Service\InfluxDBService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;


/**
 * API Controller for Sensor API (Sensor to BE communication)
 */
class SensorApiController extends AbstractController
{
    /**
     * Write sensor data to InfluxDB
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/sensor/data/write', name: 'api.sensor.data-write', methods: ['POST'])]
    public function writeData(Request $request, InfluxDBService $influxDBService): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (!$data) {
                return new JsonResponse(['status' => 'error', 'message' => 'Invalid JSON data'], 400);
            }

            if (!isset($data['time'], $data['sensor_id'], $data['data_type'], $data['value'], $data['unit'])) {
                return new JsonResponse(['status' => 'error', 'message' => 'Missing required fields'], 400);
            }

            $value = (float) $data['value'];

            // Prepare the data for InfluxDB
            $pointData = [
                [
                    'measurement' => 'sensorData',
                    'tags' => [
                        'sensor_id' => $data['sensor_id'],
                        'data_type' => $data['data_type'],
                        'unit' => $data['unit'],
                    ],
                    'fields' => [
                        'value' => $value
                    ],
                    'time' => $data['time'] // Will be converted into Ns in the service
                ]
            ];

            $influxDBService->writeData($pointData);
            return new JsonResponse(['status' => 'success']);
        } catch (\Exception $e) {
//            $this->logger->error('Failed to write data to InfluxDB', ['exception' => $e]);
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

}
