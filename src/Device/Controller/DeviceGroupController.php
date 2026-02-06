<?php

declare(strict_types=1);

namespace App\Device\Controller;

use App\Device\Dto\DeviceGroupDto;
use App\Device\Entity\DeviceGroup;
use App\Device\Repository\DeviceGroupRepository;
use App\Device\Repository\DeviceRepository;
use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;

#[Route('/api/v1/device-groups', name: 'api.v1.device_groups.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Device Groups', description: 'Device grouping and organization')]
class DeviceGroupController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly DeviceGroupRepository $groupRepository,
        private readonly DeviceRepository $deviceRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly SerializerInterface $serializer,
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(summary: 'List device groups', description: 'Returns all device groups for the authenticated user')]
    #[OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', default: 1))]
    #[OA\Parameter(name: 'limit', in: 'query', schema: new OA\Schema(type: 'integer', default: 20, maximum: 100))]
    #[OA\Response(response: 200, description: 'List of device groups')]
    public function list(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));

        $result = $this->groupRepository->findByUserPaginated($user, $page, $limit);
        $data = array_map(fn(DeviceGroup $g) => $this->groupToArray($g), $result->items);

        return $this->successResponse(['groups' => $data], meta: $result->toMeta());
    }

    #[Route('/{id}', name: 'get', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[OA\Get(summary: 'Get device group details', description: 'Returns detailed information about a device group')]
    #[OA\Response(response: 200, description: 'Device group details')]
    #[OA\Response(response: 404, description: 'Device group not found')]
    public function get(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $group = $this->groupRepository->findWithDevices($id);

        if (!$group || $group->getUser() !== $user) {
            return $this->notFoundResponse('Device group not found');
        }

        return $this->successResponse(['group' => $this->groupToArray($group, detailed: true)]);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[OA\Post(summary: 'Create device group', description: 'Create a new device group')]
    #[OA\Response(response: 201, description: 'Device group created')]
    public function create(#[MapRequestPayload] DeviceGroupDto $dto, #[CurrentUser] User $user): JsonResponse
    {
        $group = new DeviceGroup();
        $group->setUser($user);
        $group->setName($dto->name);
        $group->setDescription($dto->description);
        $group->setLocation($dto->location);
        $group->setColor($dto->color);
        $group->setIcon($dto->icon);

        if ($dto->device_ids) {
            $this->addDevicesToGroup($group, $dto->device_ids, $user);
        }

        $this->entityManager->persist($group);
        $this->entityManager->flush();

        return $this->createdResponse(['group' => $this->groupToArray($group, detailed: true)]);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[OA\Put(summary: 'Update device group', description: 'Update a device group')]
    #[OA\Response(response: 200, description: 'Device group updated')]
    public function update(int $id, #[MapRequestPayload] DeviceGroupDto $dto, #[CurrentUser] User $user): JsonResponse
    {
        $group = $this->groupRepository->find($id);

        if (!$group || $group->getUser() !== $user) {
            return $this->notFoundResponse('Device group not found');
        }

        $group->setName($dto->name);
        $group->setDescription($dto->description);
        $group->setLocation($dto->location);
        $group->setColor($dto->color);
        $group->setIcon($dto->icon);
        $group->setUpdatedAt(new \DateTimeImmutable());

        if ($dto->device_ids !== null) {
            // Clear and re-add devices
            foreach ($group->getDevices()->toArray() as $device) {
                $group->removeDevice($device);
            }
            $this->addDevicesToGroup($group, $dto->device_ids, $user);
        }

        $this->entityManager->flush();

        return $this->successResponse(['group' => $this->groupToArray($group, detailed: true)]);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[OA\Delete(summary: 'Delete device group', description: 'Delete a device group (does not delete devices)')]
    #[OA\Response(response: 200, description: 'Device group deleted')]
    public function delete(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $group = $this->groupRepository->find($id);

        if (!$group || $group->getUser() !== $user) {
            return $this->notFoundResponse('Device group not found');
        }

        $this->entityManager->remove($group);
        $this->entityManager->flush();

        return $this->successResponse(['message' => 'Device group deleted']);
    }

    #[Route('/{id}/devices', name: 'add_devices', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[OA\Post(summary: 'Add devices to group', description: 'Add one or more devices to a group')]
    #[OA\RequestBody(
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'device_ids', type: 'array', items: new OA\Items(type: 'integer')),
        ])
    )]
    public function addDevices(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $group = $this->groupRepository->find($id);

        if (!$group || $group->getUser() !== $user) {
            return $this->notFoundResponse('Device group not found');
        }

        $data = json_decode($request->getContent(), true);
        $deviceIds = $data['device_ids'] ?? [];

        if (empty($deviceIds)) {
            return $this->errorResponse(ApiErrorCode::INVALID_INPUT, 'No device IDs provided');
        }

        $added = $this->addDevicesToGroup($group, $deviceIds, $user);
        $this->entityManager->flush();

        return $this->successResponse([
            'message' => sprintf('%d devices added to group', $added),
            'added_count' => $added,
        ]);
    }

    #[Route('/{id}/devices/{deviceId}', name: 'remove_device', methods: ['DELETE'], requirements: ['id' => '\d+', 'deviceId' => '\d+'])]
    #[OA\Delete(summary: 'Remove device from group', description: 'Remove a device from a group')]
    public function removeDevice(int $id, int $deviceId, #[CurrentUser] User $user): JsonResponse
    {
        $group = $this->groupRepository->findWithDevices($id);

        if (!$group || $group->getUser() !== $user) {
            return $this->notFoundResponse('Device group not found');
        }

        $device = $this->deviceRepository->find($deviceId);

        if (!$device || $device->getUser() !== $user) {
            return $this->notFoundResponse('Device not found');
        }

        $group->removeDevice($device);
        $this->entityManager->flush();

        return $this->successResponse(['message' => 'Device removed from group']);
    }

    #[Route('/{id}/commands/reboot', name: 'bulk_reboot', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[OA\Post(summary: 'Reboot all devices in group', description: 'Send reboot command to all devices in the group')]
    public function bulkReboot(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $group = $this->groupRepository->findWithDevices($id);

        if (!$group || $group->getUser() !== $user) {
            return $this->notFoundResponse('Device group not found');
        }

        $commands = [];
        foreach ($group->getDevices() as $device) {
            $commands[] = [
                'device_id' => $device->getId(),
                'device_name' => $device->getName(),
                'topic' => sprintf('devices/%s/commands', $device->getMqttClientId()),
                'payload' => [
                    'command' => 'REBOOT',
                    'command_id' => bin2hex(random_bytes(8)),
                    'timestamp' => time(),
                ],
            ];
        }

        return $this->successResponse([
            'message' => sprintf('Reboot commands generated for %d devices', count($commands)),
            'commands' => $commands,
        ]);
    }

    private function addDevicesToGroup(DeviceGroup $group, array $deviceIds, User $user): int
    {
        $added = 0;
        foreach ($deviceIds as $deviceId) {
            $device = $this->deviceRepository->find($deviceId);
            if ($device && $device->getUser() === $user) {
                $group->addDevice($device);
                $added++;
            }
        }
        return $added;
    }

    private function groupToArray(DeviceGroup $group, bool $detailed = false): array
    {
        $data = [
            'id' => $group->getId(),
            'name' => $group->getName(),
            'location' => $group->getLocation(),
            'color' => $group->getColor(),
            'icon' => $group->getIcon(),
            'device_count' => $group->getDeviceCount(),
            'online_device_count' => $group->getOnlineDeviceCount(),
            'created_at' => $group->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ];

        if ($detailed) {
            $data['description'] = $group->getDescription();
            $data['devices'] = [];
            foreach ($group->getDevices() as $device) {
                $data['devices'][] = [
                    'id' => $device->getId(),
                    'name' => $device->getName(),
                    'status' => $device->getStatus(),
                    'device_type' => $device->getDeviceType()->value,
                    'last_seen_at' => $device->getLastSeenAt()?->format(\DateTimeInterface::ATOM),
                ];
            }
        }

        return $data;
    }
}
