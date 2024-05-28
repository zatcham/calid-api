<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Sensors;

use App\Entity\Sensor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;

class SensorsApiController extends AbstractController
{
    // List all sensors that belong to the current user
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

    // Create a new sensor for the current user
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

    // Delete a specific sensor by unique ID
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

    // Get specific sensor by unique ID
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

    // Edit specfic sensor by unique ID (form only - so no status change etc)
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


    // Helper functions for this controller
    // Generate a pseudo-random sensor ID for new sensors
    private function generateSensorId() : String {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $length = 12;
        $randomId = '';
        for ($i = 0; $i < $length; $i++) {
            $randomId .= $characters[random_int(0, strlen($characters) - 1)];
        }

        return $randomId;
    }

    // Convert a Sensor entity to an array for API response
    private function sensorToArray(Sensor $sensor) : array {
        $newArray = array();
        $newArray['id'] = $sensor->getId();
        $newArray['name'] = $sensor->getName();
        $newArray['location'] = $sensor->getLocation();
        $newArray['status'] = $sensor->getStatus();
        $newArray['unique_id'] = $sensor->getUniqueId();
        $newArray['data_types'] = $sensor->getDataTypes();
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
