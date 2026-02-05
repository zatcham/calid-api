<?php

declare(strict_types=1);

namespace App\Shared\EventBus\Events;

use App\Shared\EventBus\Event;

class SensorReadingReceived extends Event
{
    public function __construct(
        public readonly int $sensorId,
        public readonly string $dataType,
        public readonly float $value,
        public readonly \DateTimeImmutable $timestamp,
    ) {
        parent::__construct();
    }

    public function getEventName(): string
    {
        return 'sensor.reading.received';
    }

    protected function getPayload(): array
    {
        return [
            'sensor_id' => $this->sensorId,
            'data_type' => $this->dataType,
            'value' => $this->value,
            'timestamp' => $this->timestamp->format(\DateTimeInterface::RFC3339_EXTENDED),
        ];
    }

    public function getAggregateId(): string
    {
        return 'sensor_' . $this->sensorId;
    }
}
