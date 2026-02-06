<?php

declare(strict_types=1);

namespace App\Alerts\Service;

use App\Alerts\Entity\AlertCondition;
use App\Alerts\Entity\SensorAlert;
use App\Alerts\Repository\AlertConditionRepository;
use App\Alerts\Service\AlertDslEvaluator;
use App\Notification\Service\NotificationDispatchService;
use App\Sensor\Entity\Sensor;
use App\Sensor\Repository\SensorRepository;
use App\Shared\Service\InfluxDBService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class SensorAlertService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AlertConditionRepository $alertConditionRepository,
        private readonly SensorRepository $sensorRepository,
        private readonly NotificationDispatchService $notificationDispatchService,
        private readonly InfluxDBService $influxDBService,
        private readonly LoggerInterface $logger,
        private readonly AlertDslEvaluator $dslEvaluator,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(INFLUXDB_BUCKET)%')] private readonly string $influxDbBucket,
    ) {}

    public function checkAndTriggerAlert(string $sensorId, string $dataType, float $value): void
    {
        $sensor = $this->entityManager->getRepository(Sensor::class)->findOneBy(['unique_id' => $sensorId]);
        if (!$sensor) {
            return;
        }

        $conditions = $this->alertConditionRepository->findBySensor($sensor);

        foreach ($conditions as $condition) {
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
                $dataType = $condition->getDataType();
                $lastValue = $this->getLastSensorValue($sensor, $dataType);

                if ($this->shouldAlert($condition, $lastValue, $dataType)) {
                    $this->triggerAlert($condition, $sensor, $lastValue);
                }
            }
        }
    }

    private function getLastSensorValue(Sensor $sensor, ?string $dataType = null): ?float
    {
        try {
            $bucket = $this->influxDbBucket;
            $sensorId = $sensor->getUniqueId();

            // Build query for the specific data type
            $fieldFilter = $dataType
                ? sprintf(' and r._field == "%s"', $dataType)
                : '';

            $query = sprintf(
                'from(bucket: "%s") |> range(start: -1h) |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s"%s) |> last()',
                $bucket,
                $sensorId,
                $fieldFilter
            );

            $response = $this->influxDBService->queryData($query);

            if (empty($response)) {
                return null;
            }

            $records = array_merge(...array_map(fn($table) => $table->records, $response));

            if (empty($records)) {
                return null;
            }

            $value = $records[0]->values['_value'] ?? null;

            return $value !== null ? (float) $value : null;
        } catch (\Exception $e) {
            $this->logger->error('Error getting last sensor value', [
                'sensorId' => $sensor->getUniqueId(),
                'dataType' => $dataType,
                'error' => $e->getMessage()
            ]);
            return null;
        }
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

        $expression = $condition->getDslExpression() ?: $this->buildExpressionFromThreshold($condition, $dataType);
        if (!$expression) {
            return false;
        }

        try {
            return $this->dslEvaluator->evaluate($expression, [
                $dataType => $lastValue,
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to evaluate alert condition DSL', [
                'condition_id' => $condition->getId(),
                'error' => $e->getMessage(),
            ]);
            return false;
        }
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
        $alert->setAlertCondition($condition);
        $this->entityManager->persist($alert);

        // Dispatch notification using the dedicated service
        $user = $sensor->getUser();
        if ($user) {
            $this->notificationDispatchService->dispatchAlertNotification(
                $user,
                $alert,
                'fa fa-exclamation-circle',
                'warning',
                false
            );
        }

        $this->entityManager->flush();
    }

    private function buildExpressionFromThreshold(AlertCondition $condition, ?string $dataType): ?string
    {
        if (!$dataType || $condition->getThreshold() === null) {
            return null;
        }

        return match ($condition->getCondition()) {
            'above', 'greater_than' => sprintf('%s > %s', $dataType, $condition->getThreshold()),
            'below', 'less_than' => sprintf('%s < %s', $dataType, $condition->getThreshold()),
            'equal', 'equal_to' => sprintf('%s == %s', $dataType, $condition->getThreshold()),
            default => null,
        };
    }
}
