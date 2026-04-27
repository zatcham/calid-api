<?php

declare(strict_types=1);

namespace App\Device\Service;

use App\Device\Repository\FirmwareReleaseRepository;

class FirmwareScheduler
{
    private const STAGES = [10, 50, 100];

    /**
     * @param array<int,int> $stageDelays Seconds to wait between stages (keyed by stage)
     */
    public function __construct(
        private readonly FirmwareService $firmwareService,
        private readonly FirmwareReleaseRepository $releaseRepository,
        private readonly FirmwareRollbackDetector $rollbackDetector,
        private readonly FirmwareRolloutService $rolloutService,
        private readonly array $stageDelays = [10 => 60, 50 => 120, 100 => 0],
    ) {}

    /**
     * Runs staged rollout and rollback detection; returns summary.
     */
    public function run(string $version, int $stage): array
    {
        if (!in_array($stage, self::STAGES, true)) {
            throw new \InvalidArgumentException('Invalid rollout stage');
        }

        $release = $this->releaseRepository->findOneBy(['version' => $version]);
        if (!$release) {
            throw new \RuntimeException('Firmware version not found');
        }

        // Ensure any devices already targeting this version are marked for rollout
        $this->firmwareService->scheduleRollout($release, []);

        $summary = [];
        $startIndex = array_search($stage, self::STAGES, true);

        foreach (array_slice(self::STAGES, $startIndex) as $currentStage) {
            $dispatched = $this->rolloutService->rolloutStage($release, $currentStage);
            $rolledBack = $this->rollbackDetector->detectAndRollback($version);

            $summary[] = [
                'stage' => $currentStage,
                'dispatched' => $dispatched,
                'rolled_back' => $rolledBack,
            ];

            $delay = $this->stageDelays[$currentStage] ?? 0;
            if ($delay > 0 && $currentStage !== 100) {
                sleep($delay);
            }
        }

        return [
            'version' => $version,
            'summary' => $summary,
        ];
    }
}
