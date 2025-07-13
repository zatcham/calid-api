<?php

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
     * Builds a generic time-series query from a DTO.
     */
    public function buildQuery(SensorDataQuery $queryDto): string
    {
        $sensorIdsArray = json_encode($queryDto->sensorIds);

        $query = sprintf(
            'from(bucket: "%s") |> range(start: %s, stop: %s) |> filter(fn: (r) => r._measurement == "sensorData" and contains(value: r.sensor_id, set: %s))',
            $this->influxDbBucket,
            $queryDto->startDate->format(\DateTime::RFC3339),
            $queryDto->endDate->format(\DateTime::RFC3339),
            $sensorIdsArray
        );

        if (!empty($queryDto->dataTypes)) {
            $fluxDataTypesArray = json_encode($queryDto->dataTypes);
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
            $this->influxDbBucket,
            $sensor->getId()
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

        $sensorIds = array_map(fn(Sensor $sensor) => $sensor->getId(), $sensors);
        $sensorIdsArray = json_encode($sensorIds);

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
            $this->influxDbBucket,
            $sensorIdsArray,
            htmlspecialchars($dataType, ENT_QUOTES, 'UTF-8')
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