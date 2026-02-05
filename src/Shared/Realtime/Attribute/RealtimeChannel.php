<?php

declare(strict_types=1);

namespace App\Shared\Realtime\Attribute;

use Attribute;

/**
 * Define realtime channels for SSE subscriptions.
 * 
 * Channel patterns can include dynamic parameters:
 * - 'sensors.{sensorId}' - sensor-specific channel
 * - 'user.{userId}' - user-specific channel
 * - 'alerts' - global alerts channel
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class RealtimeChannel
{
    public function __construct(
        public readonly string $channel,
        public readonly bool $authenticated = true,
        public readonly ?string $permission = null,
    ) {}
}
