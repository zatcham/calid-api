<?php

declare(strict_types=1);

namespace App\Shared\EventBus\Events;

use App\Shared\EventBus\Event;

class AlertTriggered extends Event
{
    public function __construct(
        public readonly int $alertId,
        public readonly int $sensorId,
        public readonly string $condition,
        public readonly float $value,
        public readonly float $threshold,
    ) {
        parent::__construct();
    }

    public function getEventName(): string
    {
        return 'alert.triggered';
    }

    protected function getPayload(): array
    {
        return [
            'alert_id' => $this->alertId,
            'sensor_id' => $this->sensorId,
            'condition' => $this->condition,
            'value' => $this->value,
            'threshold' => $this->threshold,
        ];
    }

    public function getAggregateId(): string
    {
        return 'alert_' . $this->alertId;
    }
}
