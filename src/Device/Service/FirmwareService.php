<?php

declare(strict_types=1);

namespace App\Device\Service;

use App\Device\Entity\Device;
use App\Device\Entity\FirmwareRelease;
use App\Device\Repository\DeviceRepository;
use App\Device\Repository\FirmwareReleaseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class FirmwareService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FirmwareReleaseRepository $firmwareReleaseRepository,
        private readonly DeviceRepository $deviceRepository,
        private readonly string $firmwareUploadDir,
        private readonly FirmwareUrlResolver $urlResolver,
    ) {}

    public function uploadFirmware(UploadedFile $file, string $version, ?array $metadata = null, bool $isStable = false): FirmwareRelease
    {
        $filename = sprintf('%s_%s', $version, $file->getClientOriginalName());
        $targetPath = rtrim($this->firmwareUploadDir, '/') . '/' . $filename;
        $file->move($this->firmwareUploadDir, $filename);

        $checksum = hash_file('sha256', $targetPath);

        $release = (new FirmwareRelease())
            ->setVersion($version)
            ->setFilePath($targetPath)
            ->setChecksum($checksum)
            ->setMetadata($metadata)
            ->setIsStable($isStable);

        $this->entityManager->persist($release);
        $this->entityManager->flush();

        if ($isStable) {
            $this->markOnlyReleaseStable($release);
        }

        return $release;
    }

    public function scheduleRollout(FirmwareRelease $release, array $deviceIds): void
    {
        $devices = $deviceIds ? $this->deviceRepository->findBy(['id' => $deviceIds]) : $this->deviceRepository->findBy(['targetFirmwareVersion' => $release->getVersion()]);
        foreach ($devices as $device) {
            $device->setTargetFirmwareVersion($release->getVersion());
            $device->setOtaStatus('scheduled');
            $device->setOtaProgress(0);
        }
        $this->entityManager->flush();
    }

    public function markOnlyReleaseStable(FirmwareRelease $release): void
    {
        $currentStable = $this->firmwareReleaseRepository->findStable();
        if ($currentStable && $currentStable->getId() !== $release->getId()) {
            $currentStable->setIsStable(false);
        }
        $release->setIsStable(true);
        $this->entityManager->flush();
    }

    public function getStableRelease(): ?FirmwareRelease
    {
        return $this->firmwareReleaseRepository->findStable();
    }

    public function rollbackToStable(Device $device): void
    {
        $stable = $this->firmwareReleaseRepository->findStable();
        if (!$stable) {
            return;
        }
        $device->setTargetFirmwareVersion($stable->getVersion());
        $device->setOtaStatus('rollback_scheduled');
        $device->setOtaProgress(0);
        $this->entityManager->flush();
    }

    public function resolveDownloadUrl(FirmwareRelease $release): string
    {
        return $this->urlResolver->resolve($release);
    }
}
