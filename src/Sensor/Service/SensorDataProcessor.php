<?php

declare(strict_types=1);

namespace App\Sensor\Service;

use App\Shared\Enum\UnitSystem;
use App\Shared\Service\UnitSystemConversionService;
use App\Sensor\Repository\SensorRepository;
use App\Sensor\Service\CalibrationService;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Processes raw InfluxDB query results into clean API-ready arrays.
 */
class SensorDataProcessor
{
    public function __construct(
        private readonly UnitSystemConversionService $unitSystemConversionService,
        private readonly CalibrationService $calibrationService,
        private readonly SensorRepository $sensorRepository,
    ) {}

    /**
     * Processes a standard time-series result set.
     */
    public function process(array $tables, UserInterface $user): array
    {
        if (empty($tables)) {
            return [];
        }

        $processedData = [];
        if ($user === null || $user->getUserSettings() === null) {
            return $processedData;
        }
        $unitPreference = $user->getUserSettings()->getUnits();

        $records = array_merge(...array_map(fn ($table): array => $table->records, $tables));
        $values = array_map(fn ($record): array => $record->values, $records);

        foreach ($values as $value) {
            $unit = $value['unit'];
            $dataValue = $value['_value'];

            $sensorId = $value['sensor_id'] ?? null;
            if ($sensorId) {
                $sensor = $this->sensorRepository->findOneBy(['unique_id' => $sensorId]);
                if ($sensor) {
                    $calibration = $this->calibrationService->getLatestCalibration($sensor, $value['data_type'] ?? null);
                    $dataValue = $this->calibrationService->applyCalibration($calibration, (float) $dataValue);
                }
            }

            if (in_array($unitPreference, ['imperial', 'us'], true)) {
                $system = $unitPreference === 'us' ? UnitSystem::US : UnitSystem::IMPERIAL;
                $converted = $this->unitSystemConversionService->convert($dataValue, $unit, $system);
                $dataValue = $converted['value'];
                $unit = $converted['unit'];
            }

            $processedData[] = [
                'time' => $value['_time'],
                'data_type' => ucfirst($value['data_type']),
                'unit' => $unit,
                'sensor_id' => $value['sensor_id'],
                'value' => is_float($dataValue) ? round($dataValue, 2) : $dataValue,
            ];
        }
        return $processedData;
    }

    /**
     * Processes the result set from an averages query.
     */
    public function processAverages(array $tables): array
    {
        if (empty($tables)) {
            return [];
        }

        $monthlyAverages = [];
        foreach ($tables as $table) {
            foreach ($table->records as $record) {
                $monthlyAverages[] = [
                    'time' => $record->getTime(),
                    'value' => round($record->getValue(), 2)
                ];
            }
        }
        return $monthlyAverages;
    }
}
