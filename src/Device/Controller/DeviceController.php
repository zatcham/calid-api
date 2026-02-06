<?php

declare(strict_types=1);

namespace App\Device\Controller;

use App\Device\Dto\DeviceProvisioningDto;
use App\Device\Dto\DeviceUpdateDto;
use App\Device\Entity\Device;
use App\Device\Enum\DeviceType;
use App\Device\Enum\SensorType;
use App\Device\Repository\DeviceRepository;
use App\Device\Service\DeviceCommandService;
use App\Device\Service\DeviceProvisioningService;
use App\Shared\Audit\AuditLog;
use App\Shared\Audit\AuditService;
use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

#[Route('/api/v1/devices', name: 'api.v1.devices.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Devices', description: 'Physical device and pin management')]
class DeviceController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly DeviceRepository $deviceRepository,
        private readonly DeviceProvisioningService $provisioningService,
        private readonly DeviceCommandService $commandService,
        private readonly EntityManagerInterface $entityManager,
        private readonly SerializerInterface $serializer,
        private readonly AuditService $auditService,
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(summary: 'List all devices', description: 'Returns all devices owned by the authenticated user')]
    #[OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', default: 1))]
    #[OA\Parameter(name: 'limit', in: 'query', schema: new OA\Schema(type: 'integer', default: 20, maximum: 100))]
    #[OA\Response(response: 200, description: 'List of devices')]
    public function list(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));

        $result = $this->deviceRepository->findByUserPaginated($user, $page, $limit);
        $data = $this->serializer->normalize($result->items, null, ['groups' => 'device:read']);

        return $this->successResponse(['devices' => $data], meta: $result->toMeta());
    }

    #[Route('/{id}', name: 'get', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[OA\Get(summary: 'Get device details', description: 'Returns detailed information about a specific device')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))]
    #[OA\Response(response: 200, description: 'Device details')]
    #[OA\Response(response: 404, description: 'Device not found')]
    public function get(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $data = $this->serializer->normalize($device, null, ['groups' => ['device:read', 'device:config']]);

        return $this->successResponse(['device' => $data]);
    }

    #[Route('', name: 'provision', methods: ['POST'])]
    #[OA\Post(summary: 'Provision a new device', description: 'Register and provision a new hardware device')]
    #[OA\Response(response: 201, description: 'Device provisioned successfully')]
    #[OA\Response(response: 400, description: 'Invalid request or device already exists')]
    public function provision(#[MapRequestPayload] DeviceProvisioningDto $dto, #[CurrentUser] User $user): JsonResponse
    {
        $deviceType = DeviceType::tryFrom($dto->device_type);
        // MapRequestPayload validates existence, but Enum mapping might fail if not strict? 
        // DTO has #[Assert\Choice] so it should be valid string.
        if (!$deviceType) {
            return $this->validationErrorResponse('Invalid device_type');
        }

        try {
            $device = $this->provisioningService->provisionDevice(
                $user,
                $dto->hardware_id,
                $deviceType,
                $dto->name,
                $dto->config
            );

            $deviceData = $this->serializer->normalize($device, null, ['groups' => ['device:read', 'device:config']]);

            return $this->createdResponse([
                'device' => $deviceData,
                'credentials' => [
                    'mqtt_client_id' => $device->getMqttClientId(),
                    'api_key' => $device->getApiKey(),
                ],
            ]);
        } catch (\RuntimeException $e) {
            return $this->errorResponse(ApiErrorCode::BAD_REQUEST, $e->getMessage());
        }
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[OA\Put(summary: 'Update device', description: 'Update device name or configuration')]
    public function update(int $id, #[MapRequestPayload] DeviceUpdateDto $dto, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        if ($dto->name !== null) {
            $device->setName($dto->name);
        }
        if ($dto->reporting_interval !== null) {
            $device->setReportingInterval($dto->reporting_interval);
        }
        if ($dto->config !== null) {
            $device->setConfig($dto->config);
        }

        $this->entityManager->flush();

        $data = $this->serializer->normalize($device, null, ['groups' => ['device:read', 'device:config']]);

        return $this->successResponse(['device' => $data]);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[OA\Delete(summary: 'Delete device', description: 'Remove a device and all its pin configurations')]
    public function delete(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $this->entityManager->remove($device);
        $this->entityManager->flush();

        return $this->successResponse(['message' => 'Device deleted']);
    }

    #[Route('/{id}/regenerate-key', name: 'regenerate_key', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[OA\Post(summary: 'Regenerate API key', description: 'Generate a new API key for the device')]
    public function regenerateKey(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $newKey = $device->regenerateApiKey();
        $this->entityManager->flush();

        $this->auditService->log(
            $user,
            AuditLog::EVENT_ROTATED,
            $device,
            ['api_key' => ['old' => '***', 'new' => '***']],
            ['action' => 'api_key_regeneration']
        );

        return $this->successResponse([
            'api_key' => $newKey,
        ]);
    }

    #[Route('/{id}/pins', name: 'pins_list', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[OA\Get(summary: 'Get device pins', description: 'Returns all pin configurations for a device')]
    public function getPins(int $id, #[CurrentUser] User $user): JsonResponse
    {
        // Use eager loading to avoid N+1 queries
        $device = $this->deviceRepository->findWithPins($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $pins = [];
        foreach ($device->getPins() as $pin) {
            $pins[] = [
                'id' => $pin->getId(),
                'pin' => $pin->getPinIdentifier(),
                'label' => $pin->getLabel(),
                'sensor_type' => $pin->getSensorType()?->value,
                'sensor_type_display' => $pin->getSensorType()?->getDisplayName(),
                'sensor_id' => $pin->getSensor()?->getUniqueId(),
                'pin_role' => $pin->getPinRole(),
                'mode' => $pin->getMode(),
                'enabled' => $pin->isEnabled(),
                'capabilities' => $pin->getCapabilities(),
                'data_types' => $pin->getDataTypes(),
                'config' => $pin->getConfig(),
                'last_value' => $pin->getLastValue(),
                'last_read_at' => $pin->getLastReadAt()?->format('c'),
            ];
        }

        return $this->successResponse(['pins' => $pins]);
    }

    #[Route('/{id}/pins/{pinId}', name: 'pin_configure', methods: ['PUT'], requirements: ['id' => '\d+', 'pinId' => '\d+'])]
    #[OA\Put(summary: 'Configure a pin', description: 'Configure a pin with a sensor type')]
    #[OA\RequestBody(
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'sensor_type', type: 'string', description: 'Sensor type (e.g., dht22, bme280)'),
            new OA\Property(property: 'label', type: 'string', description: 'Human-readable label'),
            new OA\Property(property: 'pin_role', type: 'string', description: 'Pin role for multi-pin sensors'),
            new OA\Property(property: 'enabled', type: 'boolean'),
            new OA\Property(property: 'config', type: 'object', description: 'Sensor-specific configuration'),
        ])
    )]
    public function configurePin(int $id, int $pinId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $pin = null;
        foreach ($device->getPins() as $p) {
            if ($p->getId() === $pinId) {
                $pin = $p;
                break;
            }
        }

        if (!$pin) {
            return $this->notFoundResponse('Pin not found');
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['sensor_type'])) {
            $sensorType = SensorType::tryFrom($data['sensor_type']);
            if (!$sensorType) {
                return $this->validationErrorResponse('Invalid sensor_type');
            }
            $pin->setSensorType($sensorType);
        }

        if (isset($data['label'])) {
            $pin->setLabel($data['label']);
        }
        if (isset($data['pin_role'])) {
            $pin->setPinRole($data['pin_role']);
        }
        if (isset($data['enabled'])) {
            $pin->setEnabled((bool)$data['enabled']);
        }
        if (isset($data['config'])) {
            $pin->setConfig($data['config']);
        }

        $this->entityManager->flush();

        return $this->successResponse(['message' => 'Pin configured']);
    }

    #[Route('/{id}/pins/{pinId}/create-sensor', name: 'pin_create_sensor', methods: ['POST'], requirements: ['id' => '\d+', 'pinId' => '\d+'])]
    #[OA\Post(summary: 'Create sensor from pin', description: 'Create a logical sensor entity linked to this pin')]
    public function createSensorFromPin(int $id, int $pinId, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $pin = null;
        foreach ($device->getPins() as $p) {
            if ($p->getId() === $pinId) {
                $pin = $p;
                break;
            }
        }

        if (!$pin) {
            return $this->notFoundResponse('Pin not found');
        }

        if ($pin->getSensor()) {
            return $this->errorResponse(ApiErrorCode::BAD_REQUEST, 'Pin already linked to a sensor');
        }

        $sensor = $this->provisioningService->createSensorFromPin($pin);

        return $this->createdResponse([
            'sensor' => [
                'id' => $sensor->getId(),
                'unique_id' => $sensor->getUniqueId(),
                'name' => $sensor->getName(),
                'data_types' => $sensor->getDataTypes(),
            ],
        ]);
    }

    #[Route('/{id}/commands/config', name: 'send_config', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[OA\Post(summary: 'Send configuration to device', description: 'Push current configuration to the device via MQTT')]
    public function sendConfig(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $command = $this->commandService->generateConfigCommand($device);

        return $this->successResponse([
            'topic' => $this->commandService->getConfigTopic($device),
            'payload' => $command,
            'message' => 'Configuration command generated. Send via MQTT.',
        ]);
    }

    #[Route('/{id}/commands/reboot', name: 'send_reboot', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[OA\Post(summary: 'Reboot device', description: 'Send a reboot command to the device')]
    public function sendReboot(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $command = $this->commandService->generateRebootCommand();

        return $this->successResponse([
            'topic' => $this->commandService->getCommandTopic($device),
            'payload' => $command,
        ]);
    }

    #[Route('/{id}/commands/identify', name: 'send_identify', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[OA\Post(summary: 'Identify device', description: 'Make the device identify itself (flash LED, beep)')]
    public function sendIdentify(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $command = $this->commandService->generateIdentifyCommand();

        return $this->successResponse([
            'topic' => $this->commandService->getCommandTopic($device),
            'payload' => $command,
        ]);
    }

    #[Route('/{id}/commands/ota', name: 'send_ota', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[OA\Post(summary: 'Trigger OTA update', description: 'Trigger an over-the-air firmware update on the device')]
    #[OA\RequestBody(
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'version', type: 'string', description: 'Target firmware version (optional, uses stable if not specified)'),
        ])
    )]
    #[OA\Response(response: 200, description: 'OTA update scheduled')]
    #[OA\Response(response: 404, description: 'Device or firmware not found')]
    public function sendOta(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $targetVersion = $data['version'] ?? null;

        // If no version specified, use the stable release
        $firmwareRepo = $this->entityManager->getRepository(\App\Device\Entity\FirmwareRelease::class);

        if ($targetVersion) {
            $release = $firmwareRepo->findOneBy(['version' => $targetVersion]);
        } else {
            $release = $firmwareRepo->findOneBy(['isStable' => true]);
        }

        if (!$release) {
            return $this->errorResponse(ApiErrorCode::NOT_FOUND, 'Firmware release not found');
        }

        // Check if device already has this version
        if ($device->getFirmwareVersion() === $release->getVersion()) {
            return $this->successResponse([
                'message' => 'Device already running this firmware version',
                'current_version' => $device->getFirmwareVersion(),
            ]);
        }

        // Schedule the update
        $device->setTargetFirmwareVersion($release->getVersion());
        $device->setOtaStatus('scheduled');
        $device->setOtaProgress(0);
        $this->entityManager->flush();

        // Generate the OTA command
        $firmwareUrl = $release->getFilePath(); // URL will be resolved by device
        $command = $this->commandService->generateFirmwareUpdateCommand($firmwareUrl, $release->getVersion());

        $this->auditService->log(
            $user,
            'ota_scheduled',
            $device,
            ['target_version' => $release->getVersion()],
            ['action' => 'firmware_update']
        );

        return $this->successResponse([
            'message' => 'OTA update scheduled',
            'target_version' => $release->getVersion(),
            'current_version' => $device->getFirmwareVersion(),
            'topic' => $this->commandService->getCommandTopic($device),
            'payload' => $command,
        ]);
    }

    #[Route('/{id}/export', name: 'export_config', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[OA\Get(summary: 'Export device configuration', description: 'Export device configuration as JSON for backup')]
    #[OA\Response(response: 200, description: 'Device configuration export')]
    public function exportConfig(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->findWithPins($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $export = [
            'export_version' => '1.0',
            'exported_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            'device' => [
                'name' => $device->getName(),
                'device_type' => $device->getDeviceType()->value,
                'reporting_interval' => $device->getReportingInterval(),
                'config' => $device->getConfig(),
            ],
            'pins' => [],
        ];

        foreach ($device->getPins() as $pin) {
            $export['pins'][] = [
                'pin_identifier' => $pin->getPinIdentifier(),
                'label' => $pin->getLabel(),
                'sensor_type' => $pin->getSensorType()?->value,
                'pin_role' => $pin->getPinRole(),
                'mode' => $pin->getMode(),
                'enabled' => $pin->isEnabled(),
                'config' => $pin->getConfig(),
            ];
        }

        return $this->successResponse($export);
    }

    #[Route('/types', name: 'device_types', methods: ['GET'])]
    #[OA\Get(summary: 'Get device types', description: 'Returns all supported device types and their pin configurations')]
    public function getDeviceTypes(): JsonResponse
    {
        $types = [];
        foreach (DeviceType::cases() as $type) {
            $types[] = [
                'value' => $type->value,
                'display_name' => $type->getDisplayName(),
                'default_pins' => $type->getDefaultPins(),
            ];
        }

        return $this->successResponse(['device_types' => $types]);
    }

    #[Route('/sensor-types', name: 'sensor_types', methods: ['GET'])]
    #[OA\Get(summary: 'Get sensor types', description: 'Returns all supported sensor types')]
    public function getSensorTypes(): JsonResponse
    {
        $types = [];
        foreach (SensorType::cases() as $type) {
            $types[] = [
                'value' => $type->value,
                'display_name' => $type->getDisplayName(),
                'protocol' => $type->getProtocol(),
                'data_types' => $type->getDataTypes(),
                'required_pins' => $type->getRequiredPins(),
            ];
        }

        return $this->successResponse(['sensor_types' => $types]);
    }
}
