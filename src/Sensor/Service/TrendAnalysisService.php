<?php

declare(strict_types=1);

namespace App\Sensor\Service;

use App\Sensor\Entity\Sensor;
use App\Shared\Exception\NoDataException;
use App\Shared\Service\InfluxDBService;
use App\Shared\Service\UnitConversionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\User\UserInterface;

class TrendAnalysisService
{
    public function __construct(
        private readonly InfluxDBService $influxDBService,
        private readonly UnitConversionService $unitConversionService,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%env(INFLUXDB_BUCKET)%')] private readonly string $influxDbBucket,
    ) {
    }

    public function getTrendsForDataTypePastMonth(UserInterface $user, string $dataType): array
    {
        // 1. Get the list of sensor IDs for the current user from the main database.
        $sensorRepo = $this->entityManager->getRepository(Sensor::class);
        $sensors = $sensorRepo->findBy(['user' => $user]);

        // If the user has no sensors, we can stop here.
        if (empty($sensors)) {
            throw new NoDataException('No sensors found for this user.');
        }

        // Create a simple array of just the sensor IDs.
        $sensorIds = array_map(static fn(Sensor $sensor) => $sensor->getUniqueId(), $sensors);

        // 2. Build and execute the InfluxDB query filtered by the user's sensor IDs.
        $safeDataType = htmlspecialchars($dataType, ENT_QUOTES, 'UTF-8');

        // This Flux query now filters by a specific list of sensor IDs.
        $fluxQuery = '
            from(bucket: "%s")
                |> range(start: %s)
                |> filter(fn: (r) => r._measurement == "sensorData" and r.data_type == "%s")
                |> filter(fn: (r) => contains(value: r.sensor_id, set: %s))
                |> mean()';

        // Format the PHP array of IDs into a Flux-compatible array string.
        $sensorIdsFluxArray = json_encode($sensorIds);

        $currentMonthQuery = sprintf($fluxQuery, $this->influxDbBucket, '-30d', $safeDataType, $sensorIdsFluxArray);
        $previousMonthQuery = sprintf($fluxQuery, $this->influxDbBucket, '-60d, stop: -30d', $safeDataType, $sensorIdsFluxArray);

        $currentMonthData = $this->influxDBService->queryData($currentMonthQuery);
        $previousMonthData = $this->influxDBService->queryData($previousMonthQuery);

        // Throw our custom exception if no data is found for the user's sensors.
        if (empty($currentMonthData) || empty($previousMonthData) || !isset($currentMonthData[0]['_value']) || !isset($previousMonthData[0]['_value'])) {
            throw new NoDataException('Trend data is not yet available for your sensors.');
        }

        $currentValue = $currentMonthData[0]['_value'];
        $previousValue = $previousMonthData[0]['_value'];
        $difference = $currentValue - $previousValue;
        $userSettings = $user->getUserSettings();

        if ($dataType === 'temperature' && $userSettings && $userSettings->getUnits() === 'imperial') {
            $currentValue = $this->unitConversionService->convertToImperial($currentValue, 'C');
            $previousValue = $this->unitConversionService->convertToImperial($previousValue, 'C');
            $difference = $currentValue - $previousValue;
        }

        return [
            'data_type' => $safeDataType,
            'current_period_average' => $currentValue,
            'previous_period_average' => $previousValue,
            'difference' => $difference,
        ];
    }
}