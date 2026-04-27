<?php

declare(strict_types=1);
namespace App\Shared\Service;

use App\Mqtt\Service\DataTypeRegistryService;
use App\Shared\Enum\Unit;
use Psr\Log\LoggerInterface;

class DataNormalisationService
{
    public function __construct(
        private readonly DataTypeRegistryService $dataTypeRegistry,
        private readonly UnitConversionService $unitConversionService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Normalise a single reading to its canonical metric unit.
     *
     * @param string $dataType Logical data type identifier (e.g. temperature)
     * @param array{value:mixed,unit?:mixed} $reading Raw reading
     * @return array{data_type:string,unit:string,value:float}|null
     */
    public function normaliseReading(string $dataType, array $reading): ?array
    {
        if (!$this->dataTypeRegistry->isValidDataType($dataType)) {
            $this->logger->warning('Skipping reading for unknown data type.', ['data_type' => $dataType]);
            return null;
        }

        $canonicalUnitSymbol = $this->dataTypeRegistry->getCanonicalUnitFor($dataType);
        $canonicalUnit = $canonicalUnitSymbol ? Unit::fromString($canonicalUnitSymbol) : null;
        if ($canonicalUnit === null) {
            $this->logger->warning('Skipping reading with missing canonical unit.', ['data_type' => $dataType]);
            return null;
        }

        $rawUnit = $reading['unit'] ?? null;
        $parsedUnit = is_string($rawUnit) ? Unit::fromString($rawUnit) : null;
        if ($parsedUnit === null || !$this->dataTypeRegistry->isValidUnitFor($dataType, (string) $rawUnit)) {
            $this->logger->warning('Skipping reading with unsupported unit.', ['data_type' => $dataType, 'unit' => $rawUnit]);
            return null;
        }

        if (!array_key_exists('value', $reading) || !is_numeric($reading['value'])) {
            $this->logger->warning('Skipping reading with non-numeric value.', ['data_type' => $dataType, 'value' => $reading['value'] ?? null]);
            return null;
        }

        $value = (float) $reading['value'];
        if (is_nan($value) || is_infinite($value)) {
            $this->logger->warning('Skipping reading with non-finite value.', ['data_type' => $dataType, 'value' => $reading['value']]);
            return null;
        }

        try {
            $canonicalValue = $this->unitConversionService->convertToCanonical($value, $parsedUnit);
        } catch (\InvalidArgumentException $exception) {
            $this->logger->warning('Skipping reading due to conversion failure.', [
                'data_type' => $dataType,
                'unit' => $rawUnit,
                'error' => $exception->getMessage(),
            ]);
            return null;
        }

        if ($dataType === 'temperature') {
            $canonicalValue = round($canonicalValue, 2);
        }

        return [
            'data_type' => $dataType,
            'unit' => $canonicalUnit->value,
            'value' => $canonicalValue,
        ];
    }
}