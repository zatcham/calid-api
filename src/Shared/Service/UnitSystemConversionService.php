<?php

declare(strict_types=1);

namespace App\Shared\Service;

use App\Shared\Enum\Unit;
use App\Shared\Enum\UnitSystem;
use InvalidArgumentException;

/**
 * Converts between unit systems (metric, imperial, US) while keeping canonical metric storage.
 */
class UnitSystemConversionService
{
    public function __construct(private UnitConversionService $unitConversionService)
    {
    }

    /**
     * Convert a value from an input unit to the target system.
     * Returns value and target unit symbol.
     */
    public function convert(float $value, Unit|string $fromUnit, UnitSystem|string $toSystem): array
    {
        $system = $this->resolveSystem($toSystem);

        // Always normalise to canonical metric first
        $canonicalValue = $this->unitConversionService->convertToCanonical($value, $fromUnit);
        $canonicalUnit = $this->unitConversionService->canonicalUnit($fromUnit);

        if ($system === UnitSystem::METRIC) {
            return ['value' => $canonicalValue, 'unit' => $canonicalUnit];
        }

        // Imperial and US share the same conversions currently
        $convertedValue = $this->unitConversionService->convertToImperial($canonicalValue, $canonicalUnit);
        $convertedUnit = $this->unitConversionService->convertUnitToImperial($canonicalUnit);

        return ['value' => $convertedValue, 'unit' => $convertedUnit];
    }

    /**
     * Return the preferred display unit symbol for a canonical unit in a system.
     */
    public function displayUnit(Unit|string $canonicalUnit, UnitSystem|string $system): string
    {
        $targetSystem = $this->resolveSystem($system);
        $canonicalEnum = $this->resolveUnit($canonicalUnit)->canonical();

        return match ($targetSystem) {
            UnitSystem::METRIC => $canonicalEnum->value,
            UnitSystem::IMPERIAL, UnitSystem::US => $this->unitConversionService->convertUnitToImperial($canonicalEnum),
        };
    }

    private function resolveSystem(UnitSystem|string $system): UnitSystem
    {
        if ($system instanceof UnitSystem) {
            return $system;
        }

        return match (strtolower(trim($system))) {
            'metric' => UnitSystem::METRIC,
            'imperial' => UnitSystem::IMPERIAL,
            'us', 'us_customary' => UnitSystem::US,
            default => throw new InvalidArgumentException(sprintf('Unsupported unit system "%s"', $system)),
        };
    }

    private function resolveUnit(Unit|string $unit): Unit
    {
        if ($unit instanceof Unit) {
            return $unit;
        }

        $resolved = Unit::fromString($unit);
        if ($resolved === null) {
            throw new InvalidArgumentException(sprintf('Unsupported unit "%s"', $unit));
        }

        return $resolved;
    }
}
