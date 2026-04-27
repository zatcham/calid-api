<?php

declare(strict_types=1);
// src/Shared/Service/UnitConversionService.php

namespace App\Shared\Service;

use App\Shared\Enum\Unit;
use InvalidArgumentException;

/**
 * Service for unit conversion operations. It supports two main functions:
 * 1. `convertToCanonical`: Used during data ingestion to normalize all incoming
 * data to a standard unit (e.g., all temperatures to Celsius).
 * 2. `convertToImperial`: Used for display purposes to show data in imperial
 * units for users who have selected that preference.
 */
class UnitConversionService
{
    private function resolveUnit(Unit|string $unit): Unit
    {
        if ($unit instanceof Unit) {
            return $unit;
        }

        $unitEnum = Unit::fromString($unit);
        if ($unitEnum === null) {
            throw new InvalidArgumentException(sprintf('Unsupported unit "%s"', $unit));
        }

        return $unitEnum;
    }

    /**
     * Converts a given value from its original unit to the system's canonical unit.
     * This is essential for data normalization.
     *
     * @param float $value The numeric value to convert.
     * @param string $unit The original unit of the value (e.g., 'F', 'hPa').
     * @return float The converted value in its canonical unit.
     */
    public function convertToCanonical(float $value, Unit|string $unit): float
    {
        $unitEnum = $this->resolveUnit($unit);

        return $unitEnum->toCanonicalValue($value);
    }

    /**
     * Converts a canonical value to its imperial equivalent for display.
     *
     * @param float $value The value in its canonical unit (e.g., Celsius).
     * @param string $canonicalUnit The canonical unit of the value (e.g., 'C').
     * @return float The converted value in its imperial equivalent.
     */
    public function convertToImperial(float $value, Unit|string $canonicalUnit): float
    {
        $unitEnum = $this->resolveUnit($canonicalUnit)->canonical();

        return $unitEnum->toImperialValue($value);
    }

    /**
     * Returns the corresponding imperial unit symbol for a given canonical unit.
     *
     * @param string $canonicalUnit The canonical unit (e.g., 'C').
     * @return string The imperial unit symbol (e.g., 'F').
     */
    public function convertUnitToImperial(Unit|string $canonicalUnit): string
    {
        try {
            $unitEnum = $this->resolveUnit($canonicalUnit)->canonical();

            return $unitEnum->imperialSymbol();
        } catch (InvalidArgumentException) {
            return is_string($canonicalUnit) ? $canonicalUnit : '';
        }
    }

    /**
     * Returns the canonical unit string for a given unit.
     *
     * @param Unit|string $unit The unit to resolve (e.g., 'F', 'C').
     * @return string The canonical unit string (e.g., 'C').
     */
    public function canonicalUnit(Unit|string $unit): string
    {
        return $this->resolveUnit($unit)->canonical()->value;
    }
}