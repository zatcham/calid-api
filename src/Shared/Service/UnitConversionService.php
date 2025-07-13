<?php

namespace App\Shared\Service;

/**
 * Service for unit conversion operations.
 *
 */
class UnitConversionService
{
    public function convertToImperial(float $value, string $unit): float
    {
        return match($unit) {
            'm' => $value * 3.28084,
            'C', 'Celsius', 'celcius' => $value * 9 / 5 + 32,
            'L' => $value * 0.264172,
            'KG' => $value * 2.20462,
            default => $value
        };
    }

    public function convertUnitToImperial(string $unit): string
    {
        return match($unit) {
            'm' => 'ft',
            'C', 'Celsius', 'celcius' => 'F',
            'L' => 'gal',
            'KG' => 'lbs',
            default => $unit
        };
    }

}
