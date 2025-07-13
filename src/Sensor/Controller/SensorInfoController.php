<?php

declare(strict_types=1);

namespace App\Sensor\Controller;

use App\Sensor\Entity\Sensor;
use App\Sensor\Entity\SensorAccess;
use App\Sensor\Repository\SensorRepository;
use App\Shared\Service\InfluxDBService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Random\RandomException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * API controller for managing sensors from frontend
 */
#[Route('/api/v1/sensors', name: 'api.sensors.info.')]
class SensorInfoController extends AbstractController
{

    public function __construct(
        private readonly InfluxDBService $influxDBService,
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
    ) {}

    #[Route('/stats', name: 'stats', methods: ['GET'])]
    public function getStats(SensorRepository $sensorRepository): JsonResponse
    {
        $user = $this->getUser();
        $response = [
            'total_count' => count($user->getSensors()),
            'total_online' => $sensorRepository->countOnlineSensorsForUser($user->getId()),
            'total_alert' => $sensorRepository->countAlertSensorsForUser($user->getId()),
            'total_offline' => $sensorRepository->countOfflineSensorsForUser($user->getId()),
        ];
        return $this->json($response);
    }

    /**
     * List all sensors that belong to the current user
     * @return Response
     */
    #[Route('/', name: 'list', methods: ['GET'])]
    public function listAllSensors(EntityManagerInterface $em, Request $request): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], Response::HTTP_UNAUTHORIZED);
        }

        // Get filter parameters
        $filterOwned = $request->query->getBoolean('owned', false);
        $filterShared = $request->query->getBoolean('shared', false);
        $filterPublic = $request->query->getBoolean('public', false);

        // Use repository to get accessible sensors
        $sensors = $em->getRepository(Sensor::class)->findAccessibleByUser($user);

        if (empty($sensors)) {
            return new JsonResponse(['message' => 'No sensors found'], Response::HTTP_NOT_FOUND);
        }

        $sensorArray = [];
        foreach ($sensors as $sensor) {
            // Add access level information to the response
            $sensorData = $this->sensorToArray($sensor);
            $sensorData['access_level'] = $this->determineAccessLevel($sensor, $user);
            $sensorArray[$sensor->getId()] = $sensorData;
        }

        return new JsonResponse($sensorArray);
    }

    /**
     * Create a new sensor for the current user
     * @param EntityManagerInterface $em
     * @param Request $request
     * @param SerializerInterface $serializer
     * @return Response
     * @throws RandomException
     */
    #[Route('/', name: 'new', methods: ['POST'])]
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
    #[Route('/{unique_id}', name: 'delete', methods: ['DELETE'])]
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
    #[Route('/{unique_id}', name: 'get_by_id', methods: ['GET'])]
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
    #[Route('/{unique_id}', name: 'update', methods: ['POST'])]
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
    #[Route('/{unique_id}/last-seen', name: 'last-seen', methods: ['GET'])]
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
        return new JsonResponse(['last_seen' => $this->influxDBService->getLastSeenFromInflux($unique_id), 'sensor' => $unique_id]);
    }

    /**
     * Update status of a sensor (empty body POST, vars sent in URL)
     * @param string $unique_id
     * @param string $status
     * @param EntityManagerInterface $em
     * @return JsonResponse
     */
    #[Route('/{unique_id}/status/{status}', name: 'status_update', methods: ['POST'])]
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
     * Generate a new API key for a sensor
     * @param EntityManagerInterface $em
     * @param string $unique_id
     * @return JsonResponse
     */
    #[Route('/{unique_id}/new-api-key', name: 'new_api_key', methods: ['POST'])]
    public function newApiKey(EntityManagerInterface $em, string $unique_id): JsonResponse {
       try {
           $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
              if (!$sensor) {
                return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
              }
              $user = $this->getUser();
              if (!$user) {
                 throw new AccessDeniedException('User must be logged in');
              }
              if ($sensor->getUser() !== $user) {
                  throw new AccessDeniedException('You do not have permission to modify this sensor');
              }

                $sensor->setApiKey($this->generateSensorId());

       } catch (AccessDeniedException $e) {
           return $this->json(['error' => $e->getMessage()], Response::HTTP_FORBIDDEN);
       } catch (\Exception $e) {
           return $this->json(['error' => 'Failed to remove tag from sensor'], Response::HTTP_INTERNAL_SERVER_ERROR);
       }
    }

    /**
     * Generate a new API key for a sensor
     */
    #[Route('/{unique_id}/regenerate-key', name: 'regenerate_key', methods: ['POST'])]
    public function regenerateApiKey(EntityManagerInterface $em, string $unique_id): JsonResponse
    {
        try {
            $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
            if (!$sensor) {
                return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
            }

            $this->denyAccessUnlessGranted('SENSOR_EDIT', $sensor);

            // Generate new API key using UUID
            $newApiKey = Uuid::v4()->toRfc4122();
            $sensor->setApiKey($newApiKey);

            $em->persist($sensor);
            $em->flush();

            return new JsonResponse([
                'message' => 'API key regenerated successfully',
                'api_key' => $newApiKey
            ], Response::HTTP_OK);

        } catch (AccessDeniedException $e) {
            return new JsonResponse(['message' => $e->getMessage()], Response::HTTP_FORBIDDEN);
        } catch (\Exception $e) {
            return new JsonResponse(['message' => 'An error occurred while regenerating the API key'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

//    #[Route('/{unique_id}/share', name: 'share', methods: ['POST'])]
    public function shareSensor(string $unique_id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
        if (!$sensor) {
            return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
        }

        $this->denyAccessUnlessGranted('SENSOR_SHARE', $sensor);

        $data = json_decode($request->getContent(), true);
        $targetUser = $em->getRepository(User::class)->find($data['userId']);

        if (!$targetUser) {
            return new JsonResponse(['message' => 'Target user not found'], Response::HTTP_NOT_FOUND);
        }

        // Create new access permission
        $access = new SensorAccess();
        $access->setSensor($sensor);
        $access->setUser($targetUser);
        $access->setAccessLevel($data['accessLevel'] ?? 'READ');
        $access->setGrantedBy($this->getUser());

        $em->persist($access);
        $em->flush();

        return new JsonResponse(['message' => 'Sensor shared successfully']);
    }

    private function determineAccessLevel(Sensor $sensor, User $user): string
    {
        if ($sensor->getUser() === $user) {
            return 'OWNER';
        }

        foreach ($sensor->getAccessPermissions() as $access) {
            if ($access->getUser() === $user) {
                return $access->getAccessLevel();
            }
        }

        return $sensor->isPublic() ? 'PUBLIC' : 'NONE';
    }

    // Helper functions for this controller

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
        $currentUser = $this->getUser();
        $newArray = array();
        $newArray['id'] = $sensor->getId();
        $newArray['name'] = $sensor->getName();
        $newArray['location'] = $sensor->getLocation();
        $newArray['status'] = $sensor->getStatus();
        $newArray['unique_id'] = $sensor->getUniqueId();
        $newArray['data_types'] = $sensor->getDataTypes();
        $newArray['last_seen'] = $this->influxDBService->getLastSeenFromInflux($sensor->getUniqueId());
        $newArray['api_key'] = $sensor->getApiKey();

        // Add sharing information
        $newArray['is_public'] = $sensor->isPublic();
        $newArray['owner'] = [
            'id' => $sensor->getUser()->getId(),
            'username' => ($sensor->getUser()->getFirstName() ?? 'No') . ' ' . ($sensor->getUser()->getLastName() ?? 'name')
        ];

        // Determine access level for current user
        if ($sensor->getUser() === $currentUser) {
            $newArray['access_level'] = 'OWNER';
        } else {
            $accessPermission = $sensor->getAccessPermissions()->filter(
                fn($permission) => $permission->getUser() === $currentUser
            )->first();

            $newArray['access_level'] = $accessPermission ? $accessPermission->getAccessLevel() : ($sensor->isPublic() ? 'READ' : 'NONE');
        }

        // Add shared users information (only for owner and admins)
        if ($newArray['access_level'] === 'OWNER' || $newArray['access_level'] === 'ADMIN') {
            $sharedUsers = [];
            foreach ($sensor->getAccessPermissions() as $permission) {
                $sharedUsers[] = [
                    'user_id' => $permission->getUser()->getId(),
                    'username' => $permission->getUser()->getEmail(),
                    'access_level' => $permission->getAccessLevel(),
                    'granted_at' => $permission->getGrantedAt()->format('Y-m-d H:i:s'),
                    'granted_by' => [
                        'id' => $permission->getGrantedBy()->getId(),
                        'username' => $permission->getGrantedBy()->getEmail()
                    ]
                ];
            }
            $newArray['shared_with'] = $sharedUsers;
        }

        // Add organization sharing info if applicable

        // Add tags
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
