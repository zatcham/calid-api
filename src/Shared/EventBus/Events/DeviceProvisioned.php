<?php

declare(strict_types=1);

namespace App\Shared\EventBus\Events;

use App\Shared\EventBus\Event;

class DeviceProvisioned extends Event
{
    public function __construct(
        public readonly int $deviceId,
        public readonly string $deviceType,
        public readonly string $hardwareId,
    ) {
        parent::__construct();
    }

    public function getEventName(): string
    {
        return 'device.provisioned';
    }

    protected function getPayload(): array
    {
        return [
            'device_id' => $this->deviceId,
            'device_type' => $this->deviceType,
            'hardware_id' => $this->hardwareId,
        ];
    }

    public function getAggregateId(): string
    {
        return 'device_' . $this->deviceId;
    }
}
