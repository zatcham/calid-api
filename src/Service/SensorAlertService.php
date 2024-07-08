<?php
// src/Service/SensorAlertService.php

namespace App\Service;

use App\Entity\SensorAlert;
use App\Entity\AlertCondition;
use App\Repository\AlertConditionRepository;
use App\Repository\SensorRepository;
use Doctrine\ORM\EntityManagerInterface;
use DateTime;

class SensorAlertService
{
    private EntityManagerInterface $entityManager;
    private AlertConditionRepository $sensorAlertConditionRepository;
    private SensorRepository $sensorRepository;

    public function __construct(EntityManagerInterface $entityManager, AlertConditionRepository $sensorAlertConditionRepository, SensorRepository $sensorRepository)
    {
        $this->entityManager = $entityManager;
        $this->sensorAlertConditionRepository = $sensorAlertConditionRepository;
        $this->sensorRepository = $sensorRepository;
    }

    public function checkAlerts(): void
    {
        $conditions = $this->sensorAlertConditionRepository->findBy(['enabled' => true]);

        foreach ($conditions as $condition) {
            foreach ($condition->getSensors() as $sensor) {
                $lastValue = $this->getLastSensorValue($sensor);

                if ($this->shouldAlert($condition, $lastValue)) {
                    $this->triggerAlert($condition, $sensor, $lastValue);
                }
            }
        }
    }

    private function getLastSensorValue(Sensor $sensor): ?float
    {
        // Implement logic to get the last sensor value from the database or external service
        return 42.0; // Placeholder
    }

    private function shouldAlert(AlertCondition $condition, ?float $lastValue): bool
    {
        if ($lastValue === null) {
            return false;
        }

        $conditionType = $condition->getCondition();
        $threshold = $condition->getThreshold();

        return match ($conditionType) {
            'above' => $lastValue > $threshold,
            'below' => $lastValue < $threshold,
            default => false,
        };
    }

    private function triggerAlert(AlertCondition $condition, Sensor $sensor, float $lastValue): void
    {
        $alert = new SensorAlert();
        $alert->setSensor($sensor);
        $alert->setMessage(sprintf('Sensor %s has value %f which is %s threshold %f', $sensor->getName(), $lastValue, $condition->getCondition(), $condition->getThreshold()));
        $alert->setCreatedAt(new DateTime());

        $this->entityManager->persist($alert);
        $this->entityManager->flush();

        // Implement logic to notify the user
        // This could be an email, SMS, push notification, etc.
    }
}
