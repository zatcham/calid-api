<?php

namespace App\Device\Service;

use App\Device\Repository\FirmwareReleaseRepository;

class FirmwareScheduler
{
    public function __construct(
        private readonly FirmwareService $firmwareService,
        private readonly FirmwareReleaseRepository $releaseRepository,
        private readonly FirmwareRollbackDetector $rollbackDetector,
    ) {}

    /**
     * Runs staged rollout and rollback detection; returns summary.
     */
    public function run(string $version, int $stage): array
    {
        $release = $this->releaseRepository->findOneBy(['version' => $version]);
        if (!$release) {
            throw new \RuntimeException('Firmware version not found');
        }

        $this->firmwareService->scheduleRollout($release, []);
        $rolledBack = $this->rollbackDetector->detectAndRollback($version);

        return [
            'version' => $version,
            'stage' => $stage,
            'rolled_back' => $rolledBack,
        ];
    }
}
