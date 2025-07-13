<?php
// src/DataFixtures/InfluxDBDataFixture.php
// Run this : php bin/console doctrine:fixtures:load --append

namespace App\Shared\DataFixtures;

use App\Alerts\Service\SensorAlertService;
use App\Shared\Service\InfluxDBService;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class SensorDataFixtures extends Fixture
{
    private InfluxDBService $influxDBService;
    private SensorAlertService $alertService;

    public function __construct(InfluxDBService $influxDBService, SensorAlertService $alertService)
    {
        $this->influxDBService = $influxDBService;
        $this->alertService = $alertService;
    }


    /**
     * Load data fixtures with the passed ObjectManager
     * @param ObjectManager $manager
     * @return void
     * @throws \Random\RandomException
     */
    public function load(ObjectManager $manager)
    {
        $iterator = 10; // Number of data points to add
        $sensorIds = ['qBj78fR6ORls', 'yYHbMhXfidw6']; // Add sensor IDs to this array
        $now = new \DateTime();
        $past24Hours = new \DateTime('-24 hours'); // Best way i could think of to generate random timestamps in past 24h
        for ($i = 0; $i < $iterator; $i++) {

            $rand = random_int($past24Hours->getTimestamp(), $now->getTimestamp());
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
                        'value' => (float)random_int(101, 301)/10
                    ],
                    'time' => $randomTimestamp->format('Y-m-d H:i:s') // Will be converted into Ns in the service
                ]
            ];
            $pointData2 = [
                [
                    'measurement' => 'sensorData',
                    'tags' => [
                        'sensor_id' => $sensorIds[array_rand($sensorIds)],
                        'data_type' => 'humidity',
                        'unit' => 'percent',
                    ],
                    'fields' => [
                        'value' => (float)random_int(501, 952) / 10
                    ],
                    'time' => $randomTimestamp->format('Y-m-d H:i:s') // Will be converted into Ns in the service
                ]
            ];
//            echo("Writing data points : " . json_encode($pointData) . "\n" . json_encode($pointData2) . "\n");
            try {
                $this->alertService->checkAndTriggerAlert($pointData[0]['tags']['sensor_id'], $pointData[0]['tags']['data_type'], $pointData[0]['fields']['value']);
                $this->alertService->checkAndTriggerAlert($pointData2[0]['tags']['sensor_id'], $pointData2[0]['tags']['data_type'], $pointData2[0]['fields']['value']);
                $this->influxDBService->writeData($pointData);
                $this->influxDBService->writeData($pointData2);
            } catch (\Exception $e) {
                echo("Failed to write data point: " . $e->getMessage() . "\n"); // Sometimes we get a column value conflict, TODO: Debug
            }
        }
        // Shouldn't need to flush as it is using Influx and not doctrine
    }
}
