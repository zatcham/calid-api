<?php

declare(strict_types=1);

namespace App\Device\Controller;

use App\Device\Repository\DeviceRepository;
use App\Device\Repository\FirmwareReleaseRepository;
use App\Device\Service\DeviceCommandService;
use App\Device\Service\FirmwareService;
use App\Shared\Response\ApiResponseTrait;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/firmware', name: 'api.v1.firmware.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Firmware', description: 'Firmware management and OTA rollouts')]
class FirmwareController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly FirmwareService $firmwareService,
        private readonly FirmwareReleaseRepository $releaseRepository,
        private readonly DeviceRepository $deviceRepository,
        private readonly DeviceCommandService $commandService,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    #[Route('/upload', name: 'upload', methods: ['POST'])]
    public function upload(Request $request): JsonResponse
    {
        /** @var UploadedFile|null $file */
        $file = $request->files->get('file');
        $version = $request->request->get('version');
        $isStable = filter_var($request->request->get('is_stable', false), FILTER_VALIDATE_BOOLEAN);
        $metadata = $request->request->all('metadata') ?: null;

        if (!$file || !$version) {
            return $this->validationErrorResponse('file and version are required');
        }

        $release = $this->firmwareService->uploadFirmware($file, $version, $metadata, $isStable);

        return $this->successResponse([
            'id' => $release->getId(),
            'version' => $release->getVersion(),
            'checksum' => $release->getChecksum(),
            'stable' => $release->isStable(),
        ], Response::HTTP_CREATED);
    }

    #[Route('/{version}/rollout', name: 'rollout', methods: ['POST'])]
    public function rollout(string $version, Request $request): JsonResponse
    {
        $deviceIds = $request->toArray()['device_ids'] ?? [];
        if (empty($deviceIds)) {
            return $this->validationErrorResponse('device_ids is required');
        }

        $release = $this->releaseRepository->findOneBy(['version' => $version]);
        if (!$release) {
            return $this->notFoundResponse('Firmware version not found');
        }

        $this->firmwareService->scheduleRollout($release, $deviceIds);

        return $this->successResponse([
            'version' => $release->getVersion(),
            'devices_scheduled' => count($deviceIds),
        ]);
    }

    #[Route('/rollback', name: 'rollback', methods: ['POST'])]
    public function rollback(Request $request): JsonResponse
    {
        $deviceIds = $request->toArray()['device_ids'] ?? [];
        if (empty($deviceIds)) {
            return $this->validationErrorResponse('device_ids is required');
        }

        $devices = $this->deviceRepository->findBy(['id' => $deviceIds]);
        foreach ($devices as $device) {
            $this->firmwareService->rollbackToStable($device);
        }

        return $this->successResponse([
            'devices_rollback_scheduled' => count($devices),
        ]);
    }
}
