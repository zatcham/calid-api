<?php

declare(strict_types=1);

namespace App\Sensor\Service;

use App\Sensor\DTO\SensorDataQuery;
use App\Sensor\Entity\Sensor;
use App\Shared\Service\InfluxDBService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Builds and executes Flux queries for InfluxDB.
 */
class InfluxQueryBuilder
{
    public function __construct(
        private readonly InfluxDBService $influxDBService,
        private readonly EntityManagerInterface $entityManager,
        private readonly string $influxDbBucket // Injected via services.yaml
    ) {}

    /**
     * Sanitizes a string for safe use in Flux queries.
     * Escapes special characters that could be used for injection.
     */
    private function sanitizeFluxString(string $value): string
    {
        // Escape backslashes first, then double quotes
        $escaped = str_replace('\\', '\\\\', $value);
        $escaped = str_replace('"', '\\"', $escaped);
        // Remove any control characters
        $escaped = preg_replace('/[\x00-\x1F\x7F]/', '', $escaped);
        return $escaped;
    }

    /**
     * Sanitizes an array of IDs for use in Flux queries.
     * Returns a properly formatted Flux array string.
     */
    private function sanitizeIdArray(array $ids): string
    {
        $sanitized = array_map(fn($id) => '"' . $this->sanitizeFluxString((string)$id) . '"', $ids);
        return '[' . implode(', ', $sanitized) . ']';
    }

    /**
     * Builds a generic time-series query from a DTO.
     */
    public function buildQuery(SensorDataQuery $queryDto): string
    {
        $sensorIdsArray = $this->sanitizeIdArray($queryDto->sensorIds);

        $query = sprintf(
            'from(bucket: "%s") |> range(start: %s, stop: %s) |> filter(fn: (r) => r._measurement == "sensorData" and contains(value: r.sensor_id, set: %s))',
            $this->sanitizeFluxString($this->influxDbBucket),
            $queryDto->startDate->format(\DateTime::RFC3339),
            $queryDto->endDate->format(\DateTime::RFC3339),
            $sensorIdsArray
        );

        if (!empty($queryDto->dataTypes)) {
            $fluxDataTypesArray = $this->sanitizeIdArray($queryDto->dataTypes);
            $query .= sprintf(' |> filter(fn: (r) => contains(value: r.data_type, set: %s))', $fluxDataTypesArray);
        }

        return $query;
    }

    /**
     * Builds a query to get the most recent data point for a sensor.
     */
    public function buildLatestQuery(Sensor $sensor): string
    {
        return sprintf(
            'from(bucket: "%s") |> range(start: -30d) |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s") |> last()',
            $this->sanitizeFluxString($this->influxDbBucket),
            $this->sanitizeFluxString((string)$sensor->getId())
        );
    }

    /**
     * Builds a query to get monthly average temperatures for a user's sensors.
     */
    public function buildAveragesQuery(UserInterface $user, string $dataType = 'temperature'): string
    {
        $sensors = $this->entityManager->getRepository(Sensor::class)->findBy(['user' => $user, 'shownOnAverage' => true]);
        if (empty($sensors)) {
            return ''; // Return empty query if no sensors are configured for averages
        }

        $sensorIds = array_map(fn(Sensor $sensor) => (string)$sensor->getId(), $sensors);
        $sensorIdsArray = $this->sanitizeIdArray($sensorIds);

        return sprintf(
            'from(bucket: "%s")
                |> range(start: -1y)
                |> filter(fn: (r) => r._measurement == "sensorData")
                |> filter(fn: (r) => contains(value: r.sensor_id, set: %s))
                |> filter(fn: (r) => r.data_type == "%s")
                |> aggregateWindow(every: 1mo, fn: mean)
                |> group(columns: ["_time"])
                |> mean()
                |> yield(name: "mean")',
            $this->sanitizeFluxString($this->influxDbBucket),
            $sensorIdsArray,
            $this->sanitizeFluxString($dataType)
        );
    }

    /**
     * Executes a given Flux query.
     */
    public function executeQuery(string $query): array
    {
        if (empty($query)) {
            return [];
        }
        return $this->influxDBService->queryData($query);
    }
}