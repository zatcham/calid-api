<?php

namespace App\Sensor\Service;

use App\Shared\Service\UnitConversionService;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Processes raw InfluxDB query results into clean API-ready arrays.
 */
class SensorDataProcessor
{
    public function __construct(private readonly UnitConversionService $unitConversionService) {}

    /**
     * Processes a standard time-series result set.
     */
    public function process(array $tables, UserInterface $user): array
    {
        if (empty($tables)) {
            return [];
        }

        $processedData = [];
        $unitPreference = $user->getUserSettings()->getUnits();

        $records = array_merge(...array_map(fn ($table): array => $table->records, $tables));
        $values = array_map(fn ($record): array => $record->values, $records);

        foreach ($values as $value) {
            $unit = $value['unit'];
            $dataValue = $value['_value'];

            if ($unitPreference === 'imperial') {
                $dataValue = $this->unitConversionService->convertToImperial($dataValue, $unit);
                $unit = $this->unitConversionService->convertUnitToImperial($unit);
            }

            $processedData[] = [
                'time' => $value['_time'],
                'data_type' => ucfirst($value['data_type']),
                'unit' => ucfirst($unit),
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