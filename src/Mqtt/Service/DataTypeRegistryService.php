<?php
// src/Mqtt/Service/DataTypeRegistryService.php

namespace App\Mqtt\Service;

/**
 * A centralized service that acts as the source of truth for all valid
 * data types and their canonical units. In a real-world application,
 * this data might be loaded from a database or a configuration file.
 */
class DataTypeRegistryService
{
    private const DATA_TYPES = [
        'temperature' => [
            'canonical_unit' => 'C',
            'valid_units' => ['C', 'F', 'K'],
        ],
        'humidity' => [
            'canonical_unit' => '%',
            'valid_units' => ['%'],
        ],
        'pressure' => [
            'canonical_unit' => 'Pa',
            'valid_units' => ['Pa', 'hPa', 'bar'],
        ],
        'co2' => [
            'canonical_unit' => 'ppm',
            'valid_units' => ['ppm'],
        ],
    ];

    public function isValidDataType(string $dataType): bool
    {
        return array_key_exists($dataType, self::DATA_TYPES);
    }

    public function isValidUnitFor(string $dataType, string $unit): bool
    {
        if (!$this->isValidDataType($dataType)) {
            return false;
        }
        return in_array($unit, self::DATA_TYPES[$dataType]['valid_units'], true);
    }

    public function getCanonicalUnitFor(string $dataType): ?string
    {
        return self::DATA_TYPES[$dataType]['canonical_unit'] ?? null;
    }
}