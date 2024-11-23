<?php

namespace App\Service;

use App\Service\InfluxDBService;

class TrendAnalysisService
{
    private InfluxDBService $influxDBService;
    private UnitConversionService $unitConversionService;

    public function __construct(InfluxDBService $influxDBService, UnitConversionService $unitConversionService)
    {
        $this->influxDBService = $influxDBService;
        $this->unitConversionService = $unitConversionService;
    }

    public function getTemperatureTrendsPastMonth($user): array
    {
        $currentMonthQuery = sprintf(
            'from(bucket: "%s")
                    |> range(start: -30d)
                    |> filter(fn: (r) => r._measurement == "temperature")
                    |> mean()',
            $_ENV['INFLUXDB_BUCKET']
        );
        $currentMonthData = $this->influxDBService->queryData($currentMonthQuery);

        $previousMonthQuery = sprintf(
            'from(bucket: "%s")
                    |> range(start: -60d, stop: -30d)
                    |> filter(fn: (r) => r._measurement == "temperature")
                    |> mean()',
            $_ENV['INFLUXDB_BUCKET']
        );
        $previousMonthData = $this->influxDBService->queryData($previousMonthQuery);

        $currentTemperature = $currentMonthData[0]['_value'] ?? 0;
        $previousTemperature = $previousMonthData[0]['_value'] ?? 0;
        $temperatureDifference = $currentTemperature - $previousTemperature;

        $trendMessages = [ // TODO : check if all sensors near user etc
            $temperatureDifference > 0 ? "You might want to turn on the AC" : "You might want to turn on the heater",
            $temperatureDifference > 0 ? "It's getting hotter this month" : "It's getting cooler across all your sensors"
        ];

        // Convert temperatures if user prefers imperial units
        if ($user->getUserSettings()->getUnits() === 'imperial') {
            $currentTemperature = $this->unitConversionService->convertToImperial($currentTemperature, 'C');
            $previousTemperature = $this->unitConversionService->convertToImperial($previousTemperature, 'C');
            $temperatureDifference = $currentTemperature - $previousTemperature;
            $trendMessages[] = $temperatureDifference > 0 ? sprintf("%.1f°F hotter this month", $temperatureDifference)
                : sprintf("%.1f°F cooler this month", abs($temperatureDifference));
        } else {
            $trendMessages[] = $temperatureDifference > 0 ? sprintf("%.1f°C hotter this month", $temperatureDifference)
                : sprintf("%.1f°C cooler this month", abs($temperatureDifference));
        }

        return [
            'current_temperature' => $currentTemperature,
            'previous_temperature' => $previousTemperature,
            'temperature_difference' => $temperatureDifference,
            'trend_messages' => $trendMessages
        ];

        // TODO : Add user_id field to Influx
    }
}