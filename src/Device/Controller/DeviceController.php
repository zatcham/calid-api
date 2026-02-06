<?php

namespace App\Device\Controller;

use App\Device\Entity\Device;
use App\Device\Enum\DeviceType;
use App\Device\Enum\SensorType;
use App\Device\Repository\DeviceRepository;
use App\Device\Service\DeviceCommandService;
use App\Device\Service\DeviceProvisioningService;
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
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(summary: 'List all devices', description: 'Returns all devices owned by the authenticated user')]
    #[OA\Response(response: 200, description: 'List of devices')]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        $devices = $this->deviceRepository->findByUser($user);

        return $this->successResponse([
            'devices' => array_map(fn(Device $d) => $this->serializeDevice($d), $devices),
        ]);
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

        return $this->successResponse([
            'device' => $this->serializeDevice($device, true),
        ]);
    }

    #[Route('', name: 'provision', methods: ['POST'])]
    #[OA\Post(summary: 'Provision a new device', description: 'Register and provision a new hardware device')]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['hardware_id', 'device_type', 'name'],
            properties: [
                new OA\Property(property: 'hardware_id', type: 'string', description: 'Unique hardware ID (MAC address or chip ID)'),
                new OA\Property(property: 'device_type', type: 'string', enum: ['esp32', 'esp8266', 'raspberry_pi', 'raspberry_pi_pico', 'arduino', 'custom']),
                new OA\Property(property: 'name', type: 'string', description: 'Friendly name for the device'),
                new OA\Property(property: 'config', type: 'object', description: 'Initial device configuration'),
            ]
        )
    )]
    #[OA\Response(response: 201, description: 'Device provisioned successfully')]
    #[OA\Response(response: 400, description: 'Invalid request or device already exists')]
    public function provision(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $hardwareId = $data['hardware_id'] ?? null;
        $deviceTypeValue = $data['device_type'] ?? null;
        $name = $data['name'] ?? null;
        $config = $data['config'] ?? null;

        if (!$hardwareId || !$deviceTypeValue || !$name) {
            return $this->validationErrorResponse('hardware_id, device_type, and name are required');
        }

        $deviceType = DeviceType::tryFrom($deviceTypeValue);
        if (!$deviceType) {
            return $this->validationErrorResponse('Invalid device_type');
        }

        try {
            $device = $this->provisioningService->provisionDevice(
                $user,
                $hardwareId,
                $deviceType,
                $name,
                $config
            );

            return $this->successResponse([
                'device' => $this->serializeDevice($device, true),
                'credentials' => [
                    'mqtt_client_id' => $device->getMqttClientId(),
                    'api_key' => $device->getApiKey(),
                ],
            ], Response::HTTP_CREATED);
        } catch (\RuntimeException $e) {
            return $this->errorResponse(ApiErrorCode::BAD_REQUEST, $e->getMessage());
        }
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[OA\Put(summary: 'Update device', description: 'Update device name or configuration')]
    public function update(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['name'])) {
            $device->setName($data['name']);
        }
        if (isset($data['reporting_interval'])) {
            $device->setReportingInterval((int)$data['reporting_interval']);
        }
        if (isset($data['config'])) {
            $device->setConfig($data['config']);
        }

        $this->entityManager->flush();

        return $this->successResponse([
            'device' => $this->serializeDevice($device),
        ]);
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

        return $this->successResponse([
            'api_key' => $newKey,
        ]);
    }

    #[Route('/{id}/pins', name: 'pins_list', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[OA\Get(summary: 'Get device pins', description: 'Returns all pin configurations for a device')]
    public function getPins(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $device = $this->deviceRepository->find($id);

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

        return $this->successResponse([
            'sensor' => [
                'id' => $sensor->getId(),
                'unique_id' => $sensor->getUniqueId(),
                'name' => $sensor->getName(),
                'data_types' => $sensor->getDataTypes(),
            ],
        ], Response::HTTP_CREATED);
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

    private function serializeDevice(Device $device, bool $includePins = false): array
    {
        $data = [
            'id' => $device->getId(),
            'name' => $device->getName(),
            'hardware_id' => $device->getHardwareId(),
            'device_type' => $device->getDeviceType()->value,
            'device_type_display' => $device->getDeviceType()->getDisplayName(),
            'status' => $device->getStatus(),
            'firmware_version' => $device->getFirmwareVersion(),
            'mqtt_client_id' => $device->getMqttClientId(),
            'reporting_interval' => $device->getReportingInterval(),
            'ip_address' => $device->getIpAddress(),
            'wifi_ssid' => $device->getWifiSsid(),
            'wifi_rssi' => $device->getWifiRssi(),
            'created_at' => $device->getCreatedAt()->format('c'),
            'last_seen_at' => $device->getLastSeenAt()?->format('c'),
            'provisioned_at' => $device->getProvisionedAt()?->format('c'),
        ];

        if ($includePins) {
            $data['pins'] = [];
            foreach ($device->getPins() as $pin) {
                $data['pins'][] = [
                    'id' => $pin->getId(),
                    'pin' => $pin->getPinIdentifier(),
                    'label' => $pin->getLabel(),
                    'sensor_type' => $pin->getSensorType()?->value,
                    'sensor_type_display' => $pin->getSensorType()?->getDisplayName(),
                    'sensor_id' => $pin->getSensor()?->getUniqueId(),
                    'enabled' => $pin->isEnabled(),
                    'capabilities' => $pin->getCapabilities(),
                    'data_types' => $pin->getDataTypes(),
                ];
            }
            $data['config'] = $device->getConfig();
        }

        return $data;
    }
}
