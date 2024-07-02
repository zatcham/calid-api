<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Sensors;

use App\Entity\Sensor;
use App\Service\InfluxDBService;
use Doctrine\ORM\EntityManagerInterface;
use Random\RandomException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * API controller for managing sensors from frontend
 *
 * TODO : Rename to more apt name
 */
class SensorsApiController extends AbstractController
{

    public function __construct(private readonly InfluxDBService $influxDBService)
    {
    }

    /**
     * List all sensors that belong to the current user
     * @return Response
     */
    #[Route('/api/v1/sensors/list', name: 'api.sensors-list', methods: ['GET'])]
    public function listAllSensors(): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }
        $usersSensors = $user->getSensors();
        if (count($usersSensors) === 0) {
            return new JsonResponse(['message' => 'No sensors found'], 404);
        }
        $usersSensorsArray = array();
        foreach($usersSensors as $sensor) {
            $usersSensorsArray[$sensor->getId()] = $this->sensorToArray($sensor);
        }
        return new JsonResponse($usersSensorsArray, 200);

    }

    /**
     * Create a new sensor for the current user
     * @param EntityManagerInterface $em
     * @param Request $request
     * @param SerializerInterface $serializer
     * @return Response
     * @throws RandomException
     */
    #[Route('/api/v1/sensor/new', name: 'api.sensor-new', methods: ['POST'])]
    public function newSensor(EntityManagerInterface $em, Request $request, SerializerInterface $serializer): Response {
        $data = json_decode($request->getContent(), true);
        $newSensorName = $data['name'] ?? 'New Sensor';
        $newSensorLocation = $data['location'] ?? 'N/A';

        $newSensor = new Sensor();
        $newSensor->setStatus('pending');
        $newSensor->setUser($this->getUser());
        $newSensor->setName($newSensorName);
        $newSensor->setLocation($newSensorLocation);
        $newSensor->setUniqueId($this->generateSensorId());
        $em->persist($newSensor);
        $em->flush();
        $sensorJson = $this->sensorToArray($newSensor);
        return new JsonResponse(['message' => 'Sensor created', 'sensor' => $sensorJson], 201);
    }

    /**
     * Delete a specific sensor by unique ID
     * @param EntityManagerInterface $em
     * @param string $unique_id
     * @return Response
     */
    #[Route('/api/v1/sensor/delete/{unique_id}', name: 'api.sensor-delete', methods: ['DELETE'])]
    public function deleteSensor(EntityManagerInterface $em, string $unique_id): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], Response::HTTP_UNAUTHORIZED);
        }
        // Using unique ID as that is passed to frontend anyway
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
        // Make sure all valid before deletion - TODO : Possibly swap around so that attackers cannot find valid sensors
        if (!$sensor) {
            return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
        }
        if ($sensor->getUser() !== $user) {
            return new JsonResponse(['message' => 'Forbidden'], Response::HTTP_FORBIDDEN);
        }
        if ($sensor->isProtected()) {
            return new JsonResponse(['message' => 'Sensor is protected and cannot be deleted'], Response::HTTP_FORBIDDEN);
        }

        $em->remove($sensor);
        $em->flush();

        return new JsonResponse(['message' => 'Deleted'], Response::HTTP_OK);
    }

    /**
     * Get specific sensor by unique ID
     * @param EntityManagerInterface $em
     * @param string $unique_id
     * @return Response
     */
    #[Route('/api/v1/sensor/{unique_id}', name: 'api.sensor-get', methods: ['GET'])]
    public function getSensorByUniqueId(EntityManagerInterface $em, string $unique_id): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], Response::HTTP_UNAUTHORIZED);
        }
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
        if (!$sensor) {
            return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
        }

        if ($sensor->getUser() !== $user) {
            return new JsonResponse(['message' => 'Forbidden'], Response::HTTP_FORBIDDEN);
        }

        $sensorJson = $this->sensorToArray($sensor);
        return new JsonResponse($sensorJson, Response::HTTP_OK);
    }

    /**
     * Edit specfic sensor by unique ID (form only - so no status change etc)
     * @param Request $request
     * @param EntityManagerInterface $em
     * @param string $unique_id
     * @return Response
     */
    #[Route('/api/v1/sensor/update/{unique_id}', name: 'api.sensor-update', methods: ['POST'])]
    public function editSensor(Request $request, EntityManagerInterface $em, string $unique_id): Response {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], Response::HTTP_UNAUTHORIZED);
        }
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
        if (!$sensor) {
            return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
        }
        if ($sensor->getUser() !== $user) {
            return new JsonResponse(['message' => 'Forbidden'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['sensorName'])) {
            $sensor->setName($data['sensorName']);
        }
        if (isset($data['sensorLocation'])) {
            $sensor->setLocation($data['sensorLocation']);
        }
        $em->persist($sensor);
        $em->flush();

        return new JsonResponse(['message' => 'Sensor updated'], Response::HTTP_OK);
    }

    /**
     * Get last seen time of a sensor
     * @param string $unique_id
     * @param EntityManagerInterface $em
     * @return JsonResponse
     */
    #[Route('/api/v1/sensor/last-seen/{unique_id}', name: 'api.sensor-last-seen', methods: ['GET'])]
    public function getLastSeen(string $unique_id, EntityManagerInterface $em): JsonResponse {
        // Check if logged in, unique ID is valid, sensor exists and belongs to user
        if (!$this->getUser()) {
            return new JsonResponse(['message' => 'Not authorized'], Response::HTTP_UNAUTHORIZED);
        }
        if (!$unique_id) {
            return new JsonResponse(['message' => 'Invalid sensor ID'], Response::HTTP_BAD_REQUEST);
        }
        if (!$em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id])) { // Could merge these 2 into one?
            return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
        }
        if ($em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id])->getUser() !== $this->getUser()) {
            return new JsonResponse(['message' => 'Forbidden'], Response::HTTP_FORBIDDEN);
        } // Add guest access later
        // Return response
        return new JsonResponse(['last_seen' => $this->getLastSeenFromInflux($unique_id), 'sensor' => $unique_id]);
    }

    /**
     * Update status of a sensor (empty body POST, vars sent in URL)
     * @param string $unique_id
     * @param string $status
     * @param EntityManagerInterface $em
     * @return JsonResponse
     */
    #[Route('/api/v1/sensor/status/{unique_id}/{status}', name: 'api.sensor-status', methods: ['POST'])]
    public function updateSensorStatus(string $unique_id, string $status, EntityManagerInterface $em) : JsonResponse {
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]); // Get sensor
        // Checks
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
        $validStatuses = ['online', 'offline', 'alert', 'pending']; // Pending = pending adoption
        if (!in_array($status, $validStatuses)) {
            return new JsonResponse(['message' => 'Invalid status'], Response::HTTP_BAD_REQUEST);
        }
        // Should all be ok now
        $sensor->setStatus($status);
        // Set new status in DB
        $em->persist($sensor);
        $em->flush();
        return new JsonResponse(['message' => 'Sensor status updated', 'sensor' => $unique_id, 'status' => $status], Response::HTTP_OK);
    }

    /**
     * @throws \Exception
     */
    #[Route('/api/v1/sensors/averages', name: 'api.sensor-averages', methods: ['GET'])]
    public function getAllSensorAverages(InfluxDBService $DBService) : JsonResponse {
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

        $tables = $DBService->queryData($fluxQuery);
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

//    #[Route('/api/v1/sensor/generate-api-key/{unique_id}', name: 'api.sensor.generate-api-key', methods: ['POST'])]

    /**
     * TODO : Implement
     * @return Response
     */
    #[Route('/data/')]
    public function generateApiKey() : Response {
//        $user = $this->getUser();
//        $sensorKey =
        return new JsonResponse(['message' => 'Not implemented'], Response::HTTP_NOT_IMPLEMENTED);
    }

    // Helper functions for this controller
    /**
     * Get the last seen time of a sensor from InfluxDB
     * @param string $unique_id
     * @return String
     */
    private function getLastSeenFromInflux(string $unique_id): string {
        try {
            $query = sprintf(
                'from(bucket: "%s") |> range(start: -7d, stop: now()) |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s") |> last()',
                $_ENV['INFLUXDB_BUCKET'],
                $unique_id
            );

            $response = $this->influxDBService->queryData($query);

            // Check if the response contains any data
            if (empty($response)) {
                throw new \Exception('No data returned from query');
            }

            $records = array_merge(...array_map(function ($table): array {
                return $table->records;
            }, $response));

            // Check if any records are available
            if (empty($records)) {
                throw new \Exception('No records found');
            }

            $values = array_map(function ($record): array {
                return $record->values;
            }, $records);

            // check if _time is available
            if (empty($values[0]['_time'])) {
                throw new \Exception('No _time field in records');
            }

            // parse the last seen time into ISO8601
            $lastSeen = new \DateTime($values[0]['_time']);
            return $lastSeen->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            error_log('Error querying InfluxDB: ' . $e->getMessage());
            return 'Not seen recently'; // TODO : ?
        }
    }


    /**
     * Generate a pseudo-random sensor ID for new sensors
     * @return String
     * @throws \Random\RandomException
     */
    private function generateSensorId() : String {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $length = 12;
        $randomId = '';
        for ($i = 0; $i < $length; $i++) {
            $randomId .= $characters[random_int(0, strlen($characters) - 1)];
        }

        return $randomId;
    }

    /**
     * Convert a Sensor entity to an array for API response
     * @param Sensor $sensor
     * @return array
     */
    private function sensorToArray(Sensor $sensor) : array {
        $newArray = array();
        $newArray['id'] = $sensor->getId();
        $newArray['name'] = $sensor->getName();
        $newArray['location'] = $sensor->getLocation();
        $newArray['status'] = $sensor->getStatus();
        $newArray['unique_id'] = $sensor->getUniqueId();
        $newArray['data_types'] = $sensor->getDataTypes();
        $newArray['last_seen'] = $this->getLastSeenFromInflux($sensor->getUniqueId());
        $tags = $sensor->getTags();
        $tagsArray = array();
        foreach ($tags as $tag) {
            $tagArray['name'] = $tag->getName();
            $tagArray['unique_id'] = $tag->getUniqueId();
            $tagArray['created_at'] = $tag->getCreatedAt()->format('Y-m-d H:i:s');
            $tagsArray[] = $tagArray;
        }
        $newArray['tags'] = $tagsArray;
        return $newArray;
    }
}
