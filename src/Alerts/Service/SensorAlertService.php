<?php
// src/Service/SensorAlertService.php

namespace App\Alerts\Service;

use App\Alerts\Entity\AlertCondition;
use App\Alerts\Entity\SensorAlert;
use App\Alerts\Repository\AlertConditionRepository;
use App\Sensor\Entity\Sensor;
use App\Sensor\Repository\SensorRepository;
use App\User\Entity\Notification;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

class SensorAlertService
{
    private EntityManagerInterface $entityManager;
    private AlertConditionRepository $alertConditionRepository;
    private SensorRepository $sensorRepository;

    public function __construct(EntityManagerInterface $entityManager, AlertConditionRepository $sensorAlertConditionRepository, SensorRepository $sensorRepository)
    {
        $this->entityManager = $entityManager;
        $this->alertConditionRepository = $sensorAlertConditionRepository;
        $this->sensorRepository = $sensorRepository;
    }

    public function checkAndTriggerAlert(string $sensorId, string $dataType, float $value): void
    {
        $sensor = $this->entityManager->getRepository(Sensor::class)->findOneBy(['unique_id' => $sensorId]);
        // TODO : Add data types to AlertCondition entity
        if (!$sensor) {
            return;
        }

        $conditions = $this->alertConditionRepository->findBySensor($sensor);

        foreach ($conditions as $condition) { // Data type must be capitalised / follow same pattern in uploaded data type vs condition
            if ($this->shouldAlert($condition, $value, $dataType)) {
                $this->triggerAlert($condition, $sensor, $value);
            }
        }
    }

    public function checkAlerts(): void
    {
        $conditions = $this->alertConditionRepository->findBy(['enabled' => true]);

        foreach ($conditions as $condition) {
            foreach ($condition->getSensors() as $sensor) {
                $lastValue = $this->getLastSensorValue($sensor);
                $dataType = 'Temperature'; // TODO : Placeholder until cron done

                if ($this->shouldAlert($condition, $lastValue, $dataType)) {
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

    private function shouldAlert(AlertCondition $condition, ?float $lastValue, ?string $dataType): bool
    {
        if ($lastValue === null) {
            return false;
        }

        if ($condition->isEnabled() === false) {
            return false;
        }

        if ($condition->getDataType() !== $dataType) {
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
        $alert->setMessage(sprintf(
            'Sensor %s has value %.2f which is %s threshold %.2f',
            $sensor->getName(),
            $lastValue,
            $condition->getCondition(),
            number_format($condition->getThreshold(), 2))
        );
        $alert->setCreatedAt(new DateTime());
        $alert->setAlertCondition($condition); // Triggered by
        $this->entityManager->persist($alert);

        // TODO : This should be refactored into a seperate service for notifs as user might choose other options ; or do we broadcast all Notification objects to all set up channels?
        $notification = new Notification();
        $notification->setMessage($alert->getMessage());
        $notification->setCreatedAt(new \DateTimeImmutable());
        $notification->setIcon('fa fa-exclamation-circle');
        $notification->setRead(false);
        $notification->setGlobal(false); // TODO : These should be false by default in entity
        $notification->setSeverity('warning');
        $notification->setUser($sensor->getUser());

        $this->entityManager->persist($notification);
        $this->entityManager->flush();

        // Implement logic to notify the user
        // TODO : Finish
    }
}
