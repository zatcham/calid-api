<?php
// src/DataFixtures/InfluxDBDataFixture.php

namespace App\DataFixtures;

use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use App\Service\InfluxDBService; // Import your InfluxDB service

class SensorDataFixtures extends Fixture
{
    private InfluxDBService $influxDBService;

    public function __construct(InfluxDBService $influxDBService)
    {
        $this->influxDBService = $influxDBService;
    }

    public function load(ObjectManager $manager)
    {
        $iterator = 10; // Number of data points to add
        $sensorIds = ['sensor-1234', 'yYHbMhXfidw6'];
        $now = new \DateTime();
        $past24Hours = new \DateTime('-24 hours');
        for ($i = 0; $i < $iterator; $i++) {

            $rand = mt_rand($past24Hours->getTimestamp(), $now->getTimestamp());
            $randomTimestamp = new \DateTime();
            $randomTimestamp->setTimestamp($rand);
            $pointData = [
                [
                    'measurement' => 'sensorData',
                    'tags' => [
                        'sensor_id' => $sensorIds[array_rand($sensorIds)],
                        'data_type' => 'temperature',
                        'unit' => 'celcius',
                    ],
                    'fields' => [
                        'value' => random_int(100, 300)/10
                    ],
                    'time' => $randomTimestamp->format('Y-m-d H:i:s') // Will be converted into Ns in the service
                ]
            ];
            echo("Writing data point: " . json_encode($pointData) . "\n");
            try {
                $this->influxDBService->writeData($pointData);
            } catch (\Exception $e) {
                echo("Failed to write data point: " . $e->getMessage() . "\n"); // Sometimes we get a column value conflict, TODO: Debug
            }
        }
        // Shouldn't need to flush as it is using Influx and not doctrine
    }
}
