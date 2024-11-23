<?php

namespace App\Controller\Api\V1\Sensors;

use App\Service\InfluxDBService;
use App\Service\SensorAlertService;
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
    public function writeData(Request $request, InfluxDBService $influxDBService, SensorAlertService $alertService): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (!$data || !is_array($data)) {
                return new JsonResponse(['status' => 'error', 'message' => 'Invalid JSON data'], 400);
            }

            $pointData = [];

            foreach ($data as $entry) {
                if (!isset($entry['time'], $entry['sensor_id'], $entry['data_type'], $entry['value'], $entry['unit'])) {
                    return new JsonResponse(['status' => 'error', 'message' => 'Missing required fields'], 400);
                }
                $value = (float) $entry['value'];

                $alertService->checkAndTriggerAlert($entry['sensor_id'], $entry['data_type'], $value);

                $pointData[] = [
                    'measurement' => 'sensor_data',
                    'tags' => [
                        'sensor_id' => $entry['sensor_id'],
                        'data_type' => $entry['data_type'],
                        'unit' => $entry['unit'],
                    ],
                    'fields' => [
                        'value' => $value,
                    ],
                    'time' => $entry['time'] // Will be converted into Ns in the service
                ];
            }

            $influxDBService->writeData($pointData); // TODO : Handle multiple data points in same query
            return new JsonResponse(['status' => 'success']);
        } catch (\Exception $e) {
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    #[Route('/sensor/heartbeat', name: 'api.sensor.heartbeat', methods: ['GET'])]
    public function heartbeat(Request $request): JsonResponse
    {
        return new JsonResponse(['status' => 'success'], Response::HTTP_OK);
    }


}
