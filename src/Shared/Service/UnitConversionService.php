<?php
// src/Shared/Service/UnitConversionService.php

namespace App\Shared\Service;

/**
 * Service for unit conversion operations. It supports two main functions:
 * 1. `convertToCanonical`: Used during data ingestion to normalize all incoming
 * data to a standard unit (e.g., all temperatures to Celsius).
 * 2. `convertToImperial`: Used for display purposes to show data in imperial
 * units for users who have selected that preference.
 */
class UnitConversionService
{
    /**
     * Converts a given value from its original unit to the system's canonical unit.
     * This is essential for data normalization.
     *
     * @param float $value The numeric value to convert.
     * @param string $unit The original unit of the value (e.g., 'F', 'hPa').
     * @return float The converted value in its canonical unit.
     */
    public function convertToCanonical(float $value, string $unit): float
    {
        return match (strtoupper($unit)) {
            // Temperature
            'F' => ($value - 32) * 5 / 9, // Fahrenheit to Celsius
            'K' => $value - 273.15,      // Kelvin to Celsius

            // Pressure
            'HPA' => $value * 100,       // Hectopascal to Pascal
            'BAR' => $value * 100000,    // Bar to Pascal

            // Assume other units ('C', '%', 'ppm') are already canonical
            default => $value,
        };
    }

    /**
     * Converts a canonical value to its imperial equivalent for display.
     *
     * @param float $value The value in its canonical unit (e.g., Celsius).
     * @param string $canonicalUnit The canonical unit of the value (e.g., 'C').
     * @return float The converted value in its imperial equivalent.
     */
    public function convertToImperial(float $value, string $canonicalUnit): float
    {
        return match (strtoupper($canonicalUnit)) {
            'C' => ($value * 9 / 5) + 32, // Celsius to Fahrenheit
            'M' => $value * 3.28084,      // Meters to Feet
            'L' => $value * 0.264172,     // Liters to Gallons
            'KG' => $value * 2.20462,     // Kilograms to Pounds
            'PA' => $value / 6895,       // Pascals to PSI (Pounds per square inch)
            default => $value,            // No conversion needed for units like %
        };
    }

    /**
     * Returns the corresponding imperial unit symbol for a given canonical unit.
     *
     * @param string $canonicalUnit The canonical unit (e.g., 'C').
     * @return string The imperial unit symbol (e.g., 'F').
     */
    public function convertUnitToImperial(string $canonicalUnit): string
    {
        return match (strtoupper($canonicalUnit)) {
            'C' => 'F',
            'M' => 'ft',
            'L' => 'gal',
            'KG' => 'lbs',
            'PA' => 'psi',
            default => $canonicalUnit,
        };
    }
}