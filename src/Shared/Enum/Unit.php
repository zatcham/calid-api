<?php

declare(strict_types=1);

namespace App\Shared\Enum;

/**
 * Enumerates supported units along with helpers to normalize and display them.
 */
enum Unit: string
{
    case CELSIUS = 'C';
    case FAHRENHEIT = 'F';
    case KELVIN = 'K';

    case HECTOPASCAL = 'hPa';
    case PASCAL = 'Pa';
    case BAR = 'bar';

    case PERCENT = '%';
    case PARTS_PER_MILLION = 'ppm';

    case METER = 'm';
    case LITER = 'L';
    case KILOGRAM = 'kg';

    private const ALIASES = [
        'C' => self::CELSIUS,
        'CELSIUS' => self::CELSIUS,
        'F' => self::FAHRENHEIT,
        'FAHRENHEIT' => self::FAHRENHEIT,
        'K' => self::KELVIN,
        'KELVIN' => self::KELVIN,
        'HPA' => self::HECTOPASCAL,
        'HECTOPASCAL' => self::HECTOPASCAL,
        'PA' => self::PASCAL,
        'PASCAL' => self::PASCAL,
        'BAR' => self::BAR,
        '%' => self::PERCENT,
        'PERCENT' => self::PERCENT,
        'RH' => self::PERCENT,
        'PPM' => self::PARTS_PER_MILLION,
        'PARTS_PER_MILLION' => self::PARTS_PER_MILLION,
        'M' => self::METER,
        'METER' => self::METER,
        'METRE' => self::METER,
        'L' => self::LITER,
        'LITER' => self::LITER,
        'LITRE' => self::LITER,
        'KG' => self::KILOGRAM,
        'KILOGRAM' => self::KILOGRAM,
    ];

    public static function fromString(string $unit): ?self
    {
        $key = strtoupper(trim($unit));

        return self::ALIASES[$key] ?? null;
    }

    public function canonical(): self
    {
        return match ($this) {
            self::FAHRENHEIT, self::KELVIN => self::CELSIUS,
            self::PASCAL, self::BAR => self::HECTOPASCAL,
            default => $this,
        };
    }

    public function toCanonicalValue(float $value): float
    {
        return match ($this) {
            self::FAHRENHEIT => ($value - 32) * 5 / 9,
            self::KELVIN => $value - 273.15,
            self::PASCAL => $value / 100,
            self::HECTOPASCAL => $value,
            self::BAR => $value * 1000,
            default => $value,
        };
    }

    public function toImperialValue(float $canonicalValue): float
    {
        return match ($this->canonical()) {
            self::CELSIUS => ($canonicalValue * 9 / 5) + 32,
            self::METER => $canonicalValue * 3.28084,
            self::LITER => $canonicalValue * 0.264172,
            self::KILOGRAM => $canonicalValue * 2.20462,
            self::HECTOPASCAL => $canonicalValue * 0.0145038,
            default => $canonicalValue,
        };
    }

    public function imperialSymbol(): string
    {
        return match ($this->canonical()) {
            self::CELSIUS => 'F',
            self::METER => 'ft',
            self::LITER => 'gal',
            self::KILOGRAM => 'lbs',
            self::HECTOPASCAL => 'psi',
            default => $this->value,
        };
    }
}
