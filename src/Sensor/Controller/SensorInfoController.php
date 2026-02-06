<?php

declare(strict_types=1);

namespace App\Sensor\Controller;

use App\Sensor\Entity\Sensor;
use App\Sensor\Entity\SensorAccess;
use App\Sensor\Repository\SensorRepository;
use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\Shared\Service\InfluxDBService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Random\RandomException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * API controller for managing sensors from frontend.
 * All endpoints require authentication; resource-level permissions
 * are checked within methods using ownership validation.
 */
#[Route('/api/v1/sensors', name: 'api.sensors.info.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Sensors', description: 'Sensor management and monitoring')]
class SensorInfoController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly InfluxDBService $influxDBService,
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
    ) {}

    #[Route('/stats', name: 'stats', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get sensor statistics',
        description: 'Returns aggregate statistics about the user\'s sensors'
    )]
    #[OA\Response(
        response: 200,
        description: 'Sensor statistics',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'total_count', type: 'integer'),
            new OA\Property(property: 'total_online', type: 'integer'),
            new OA\Property(property: 'total_alert', type: 'integer'),
            new OA\Property(property: 'total_offline', type: 'integer'),
        ])
    )]
    public function getStats(SensorRepository $sensorRepository): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse();
        }
        return $this->successResponse([
            'total_count' => count($user->getSensors()),
            'total_online' => $sensorRepository->countOnlineSensorsForUser($user->getId()),
            'total_alert' => $sensorRepository->countAlertSensorsForUser($user->getId()),
            'total_offline' => $sensorRepository->countOfflineSensorsForUser($user->getId()),
        ]);
    }

    /**
     * List all sensors that belong to the current user
     * @return Response
     */
    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(
        summary: 'List all sensors',
        description: 'Returns all sensors accessible by the authenticated user'
    )]
    #[OA\Parameter(name: 'owned', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'))]
    #[OA\Parameter(name: 'shared', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'))]
    #[OA\Parameter(name: 'public', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'))]
    #[OA\Response(response: 200, description: 'List of sensors')]
    #[OA\Response(response: 404, description: 'No sensors found')]
    public function listAllSensors(EntityManagerInterface $em, Request $request): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse();
        }

        // Get filter parameters
        $filterOwned = $request->query->getBoolean('owned', false);
        $filterShared = $request->query->getBoolean('shared', false);
        $filterPublic = $request->query->getBoolean('public', false);

        // Use repository to get accessible sensors
        $sensors = $em->getRepository(Sensor::class)->findAccessibleByUser($user);

        if (empty($sensors)) {
            return $this->notFoundResponse('No sensors found');
        }

        $sensorArray = [];
        foreach ($sensors as $sensor) {
            // Add access level information to the response
            $sensorData = $this->sensorToArray($sensor);
            $sensorData['access_level'] = $this->determineAccessLevel($sensor, $user);
            $sensorArray[$sensor->getId()] = $sensorData;
        }

        return $this->successResponse($sensorArray);
    }

    /**
     * Create a new sensor for the current user
     * @param EntityManagerInterface $em
     * @param Request $request
     * @param SerializerInterface $serializer
     * @return Response
     * @throws RandomException
     */
    #[Route('', name: 'new', methods: ['POST'])]
    #[OA\Post(
        summary: 'Create a new sensor',
        description: 'Creates a new sensor for the authenticated user'
    )]
    #[OA\RequestBody(
        required: false,
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'name', type: 'string', default: 'New Sensor'),
            new OA\Property(property: 'location', type: 'string', default: 'N/A'),
        ])
    )]
    #[OA\Response(response: 201, description: 'Sensor created successfully')]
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
        return $this->createdResponse(['message' => 'Sensor created', 'sensor' => $sensorJson]);
    }

    /**
     * Delete a specific sensor by unique ID
     * @param EntityManagerInterface $em
     * @param string $unique_id
     * @return Response
     */
    #[Route('/{unique_id}', name: 'delete', methods: ['DELETE'])]
    #[OA\Delete(
        summary: 'Delete a sensor',
        description: 'Deletes a sensor by its unique ID (owner only)'
    )]
    #[OA\Parameter(name: 'unique_id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Sensor deleted')]
    #[OA\Response(response: 403, description: 'Sensor is protected')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    public function deleteSensor(EntityManagerInterface $em, string $unique_id): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse();
        }

        // Check ownership and existence together to prevent information disclosure
        // Attackers cannot determine if a sensor ID is valid without owning it
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id, 'user' => $user]);
        if (!$sensor) {
            return $this->notFoundResponse('Sensor not found');
        }

        if ($sensor->isProtected()) {
            return $this->forbiddenResponse('Sensor is protected and cannot be deleted');
        }

        $em->remove($sensor);
        $em->flush();

        return $this->successResponse(['message' => 'Deleted']);
    }

    /**
     * Get specific sensor by unique ID
     * @param EntityManagerInterface $em
     * @param string $unique_id
     * @return Response
     */
    #[Route('/{unique_id}', name: 'get_by_id', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get sensor by ID',
        description: 'Returns details of a specific sensor'
    )]
    #[OA\Parameter(name: 'unique_id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Sensor details')]
    #[OA\Response(response: 403, description: 'Access denied')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    public function getSensorByUniqueId(EntityManagerInterface $em, string $unique_id): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse();
        }
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
        if (!$sensor) {
            return $this->notFoundResponse('Sensor not found');
        }

        if ($sensor->getUser() !== $user) {
            return $this->forbiddenResponse();
        }

        $sensorJson = $this->sensorToArray($sensor);
        return $this->successResponse($sensorJson);
    }

    /**
     * Edit specfic sensor by unique ID (form only - so no status change etc)
     * @param Request $request
     * @param EntityManagerInterface $em
     * @param string $unique_id
     * @return Response
     */
    #[Route('/{unique_id}', name: 'update', methods: ['POST'])]
    #[OA\Post(
        summary: 'Update sensor',
        description: 'Updates sensor name and/or location'
    )]
    #[OA\Parameter(name: 'unique_id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'sensorName', type: 'string'),
            new OA\Property(property: 'sensorLocation', type: 'string'),
        ])
    )]
    #[OA\Response(response: 200, description: 'Sensor updated')]
    #[OA\Response(response: 403, description: 'Access denied')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    public function editSensor(Request $request, EntityManagerInterface $em, string $unique_id): Response {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse();
        }
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
        if (!$sensor) {
            return $this->notFoundResponse('Sensor not found');
        }
        if ($sensor->getUser() !== $user) {
            return $this->forbiddenResponse();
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

        return $this->successResponse(['message' => 'Sensor updated']);
    }

    /**
     * Get last seen time of a sensor
     * @param string $unique_id
     * @param EntityManagerInterface $em
     * @return JsonResponse
     */
    #[Route('/{unique_id}/last-seen', name: 'last-seen', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get sensor last seen time',
        description: 'Returns the timestamp when the sensor was last active'
    )]
    #[OA\Parameter(name: 'unique_id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(
        response: 200,
        description: 'Last seen timestamp',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'last_seen', type: 'string', format: 'date-time'),
            new OA\Property(property: 'sensor', type: 'string'),
        ])
    )]
    #[OA\Response(response: 403, description: 'Access denied')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    public function getLastSeen(string $unique_id, EntityManagerInterface $em): JsonResponse {
        // Check if logged in, unique ID is valid, sensor exists and belongs to user
        if (!$this->getUser()) {
            return $this->unauthorizedResponse();
        }
        if (!$unique_id) {
            return $this->errorResponse(ApiErrorCode::BAD_REQUEST, 'Invalid sensor ID');
        }
        if (!$em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id])) { // Could merge these 2 into one?
            return $this->notFoundResponse('Sensor not found');
        }
        if ($em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id])->getUser() !== $this->getUser()) {
            return $this->forbiddenResponse();
        } // Add guest access later
        // Return response
        return $this->successResponse(['last_seen' => $this->influxDBService->getLastSeenFromInflux($unique_id), 'sensor' => $unique_id]);
    }

    /**
     * Update status of a sensor (empty body POST, vars sent in URL)
     * @param string $unique_id
     * @param string $status
     * @param EntityManagerInterface $em
     * @return JsonResponse
     */
    #[Route('/{unique_id}/status/{status}', name: 'status_update', methods: ['POST'])]
    #[OA\Post(
        summary: 'Update sensor status',
        description: 'Updates the status of a sensor'
    )]
    #[OA\Parameter(name: 'unique_id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'status', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['online', 'offline', 'alert', 'pending']))]
    #[OA\Response(response: 200, description: 'Status updated')]
    #[OA\Response(response: 400, description: 'Invalid status')]
    #[OA\Response(response: 403, description: 'Access denied')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    public function updateSensorStatus(string $unique_id, string $status, EntityManagerInterface $em) : JsonResponse {
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]); // Get sensor
        // Checks
        if (!$sensor) {
            return $this->notFoundResponse('Sensor not found');
        }
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse();
        }
        if ($sensor->getUser() !== $user) {
            return $this->forbiddenResponse();
        }
        $validStatuses = ['online', 'offline', 'alert', 'pending']; // Pending = pending adoption
        if (!in_array($status, $validStatuses)) {
            return $this->errorResponse(ApiErrorCode::BAD_REQUEST, 'Invalid status');
        }
        // Should all be ok now
        $sensor->setStatus($status);
        // Set new status in DB
        $em->persist($sensor);
        $em->flush();
        return $this->successResponse(['message' => 'Sensor status updated', 'sensor' => $unique_id, 'status' => $status]);
    }

    /**
     * Generate a new API key for a sensor
     * @param EntityManagerInterface $em
     * @param string $unique_id
     * @return JsonResponse
     */
    #[Route('/{unique_id}/new-api-key', name: 'new_api_key', methods: ['POST'])]
    #[OA\Post(
        summary: 'Generate new API key (deprecated)',
        description: 'Generates a new API key for the sensor'
    )]
    #[OA\Parameter(name: 'unique_id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'API key generated')]
    #[OA\Response(response: 403, description: 'Access denied')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    public function newApiKey(EntityManagerInterface $em, string $unique_id): JsonResponse {
       try {
           $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
              if (!$sensor) {
                return $this->notFoundResponse('Sensor not found');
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
           return $this->forbiddenResponse($e->getMessage());
       } catch (\Exception $e) {
           return $this->internalErrorResponse('Failed to remove tag from sensor');
       }
    }

    /**
     * Generate a new API key for a sensor
     */
    #[Route('/{unique_id}/regenerate-key', name: 'regenerate_key', methods: ['POST'])]
    #[OA\Post(
        summary: 'Regenerate API key',
        description: 'Generates a new API key for the sensor, invalidating the previous one'
    )]
    #[OA\Parameter(name: 'unique_id', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(
        response: 200,
        description: 'API key regenerated',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'message', type: 'string'),
            new OA\Property(property: 'api_key', type: 'string'),
        ])
    )]
    #[OA\Response(response: 403, description: 'Access denied')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    public function regenerateApiKey(EntityManagerInterface $em, string $unique_id): JsonResponse
    {
        try {
            $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
            if (!$sensor) {
                return $this->notFoundResponse('Sensor not found');
            }

            $this->denyAccessUnlessGranted('SENSOR_EDIT', $sensor);

            // Generate new API key using UUID
            $newApiKey = Uuid::v4()->toRfc4122();
            $sensor->setApiKey($newApiKey);

            $em->persist($sensor);
            $em->flush();

            return $this->successResponse([
                'message' => 'API key regenerated successfully',
                'api_key' => $newApiKey
            ]);

        } catch (AccessDeniedException $e) {
            return $this->forbiddenResponse($e->getMessage());
        } catch (\Exception $e) {
            return $this->internalErrorResponse('An error occurred while regenerating the API key');
        }
    }

//    #[Route('/{unique_id}/share', name: 'share', methods: ['POST'])]
    public function shareSensor(string $unique_id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
        if (!$sensor) {
            return $this->notFoundResponse('Sensor not found');
        }

        $this->denyAccessUnlessGranted('SENSOR_SHARE', $sensor);

        $data = json_decode($request->getContent(), true);
        $targetUser = $em->getRepository(User::class)->find($data['userId']);

        if (!$targetUser) {
            return $this->notFoundResponse('Target user not found');
        }

        // Create new access permission
        $access = new SensorAccess();
        $access->setSensor($sensor);
        $access->setUser($targetUser);
        $access->setAccessLevel($data['accessLevel'] ?? 'READ');
        $access->setGrantedBy($this->getUser());

        $em->persist($access);
        $em->flush();

        return $this->successResponse(['message' => 'Sensor shared successfully']);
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
            'username' => ($sensor->getUser()?->getFirstName() ?? 'No') . ' ' . ($sensor->getUser()?->getLastName() ?? 'name')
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
            $tagArray['created_at'] = $tag->getCreatedAt()?->format('Y-m-d H:i:s');
            $tagsArray[] = $tagArray;
        }
        $newArray['tags'] = $tagsArray;

        return $newArray;
    }
}
