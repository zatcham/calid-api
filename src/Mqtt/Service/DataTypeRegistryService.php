<?php

declare(strict_types=1);
// src/Mqtt/Service/DataTypeRegistryService.php

namespace App\Mqtt\Service;

use App\Shared\Enum\Unit;

/**
 * A centralized service that acts as the source of truth for all valid
 * data types and their canonical units. In a real-world application,
 * this data might be loaded from a database or a configuration file.
 */
class DataTypeRegistryService
{
    private const DATA_TYPES = [
        'temperature' => [
            'canonical_unit' => Unit::CELSIUS->value,
            'valid_units' => [Unit::CELSIUS->value, Unit::FAHRENHEIT->value, Unit::KELVIN->value],
        ],
        'humidity' => [
            'canonical_unit' => Unit::PERCENT->value,
            'valid_units' => [Unit::PERCENT->value],
        ],
        'pressure' => [
            'canonical_unit' => Unit::HECTOPASCAL->value,
            'valid_units' => [Unit::HECTOPASCAL->value, Unit::PASCAL->value, Unit::BAR->value],
        ],
        'co2' => [
            'canonical_unit' => Unit::PARTS_PER_MILLION->value,
            'valid_units' => [Unit::PARTS_PER_MILLION->value],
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

        $unitEnum = Unit::fromString($unit);
        if ($unitEnum === null) {
            return false;
        }

        return in_array($unitEnum->value, self::DATA_TYPES[$dataType]['valid_units'], true);
    }

    public function getCanonicalUnitFor(string $dataType): ?string
    {
        return self::DATA_TYPES[$dataType]['canonical_unit'] ?? null;
    }
}