<?php

declare(strict_types=1);
namespace App\Sensor\Service;

use App\Alerts\Repository\SensorAlertRepository;
use App\Sensor\Entity\Sensor;
use App\Shared\Service\InfluxDBService;
use DateInterval;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

class SensorStatusService
{
    private EntityManagerInterface $entityManager;
    private SensorAlertRepository $alertRepository;
    private InfluxDBService $influxDBService;

    public function __construct(EntityManagerInterface $entityManager, SensorAlertRepository $alertRepository, InfluxDBService $influxDBService)
    {
        $this->entityManager = $entityManager;
        $this->alertRepository = $alertRepository;
        $this->influxDBService = $influxDBService;
    }

    /**
     * Update the status of a sensor based on the last time it was seen in InfluxDB
     * @param Sensor $sensor
     * @throws \Exception
     */
    public function updateSensorStatus(Sensor $sensor): void
    {
        $lastSeen = $this->influxDBService->getLastSeenFromInflux($sensor->getUniqueId());
            echo('Last seen: ' . $lastSeen . PHP_EOL);
//        if ($lastSeen === null) {
//            $sensor->setStatus('pending');
//        } else {
            $now = new DateTime();
            if ($lastSeen === 'Not seen recently') {
                $sensor->setStatus('offline');
            } else {
                $interval = $now->diff(new \DateTime($lastSeen));
                $days = $interval->days;

                if ($days <= 7) {
                    $sensor->setStatus('online');
                } else {
                    $sensor->setStatus('offline');
                }
//            }

        }

        $alerts = $this->alertRepository->findBy(['sensor' => $sensor]);
        foreach ($alerts as $alert) {
            if ($alert->getCreatedAt() >= (new DateTime())->sub(new DateInterval('P7D'))) {
                $sensor->setStatus('alert-pending');
                break;
            }
        }

        $this->entityManager->persist($sensor);
        $this->entityManager->flush();
    }

}
