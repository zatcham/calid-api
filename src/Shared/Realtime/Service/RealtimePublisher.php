<?php

declare(strict_types=1);

namespace App\Shared\Realtime\Service;

use App\Alerts\Entity\SensorAlert;
use App\Sensor\Entity\Sensor;
use App\Shared\Realtime\RealtimeHubInterface;
use App\Shared\Realtime\RealtimeMessage;
use App\User\Entity\Notification;
use App\User\Entity\User;

/**
 * Service for publishing realtime messages to channels.
 */
class RealtimePublisher
{
    public function __construct(
        private readonly RealtimeHubInterface $hub,
    ) {}

    /**
     * Publish a sensor data update.
     * 
     * @param array<string, mixed> $data
     */
    public function publishSensorUpdate(Sensor $sensor, array $data): void
    {
        $sensorId = $sensor->getId();
        $message = new RealtimeMessage('sensor.update', [
            'sensor_id' => $sensorId,
            'sensor_name' => $sensor->getName(),
            ...$data,
        ]);

        // Publish to sensor-specific channel
        $this->hub->publish("sensors.{$sensorId}", $message);

        // Also publish to user's global channel
        $userId = $sensor->getUser()?->getId();
        if ($userId !== null) {
            $this->hub->publish("user.{$userId}", $message);
        }
    }

    /**
     * Publish sensor status change.
     */
    public function publishSensorStatus(Sensor $sensor, string $oldStatus, string $newStatus): void
    {
        $sensorId = $sensor->getId();
        $message = new RealtimeMessage('sensor.status', [
            'sensor_id' => $sensorId,
            'sensor_name' => $sensor->getName(),
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
        ]);

        $this->hub->publish("sensors.{$sensorId}", $message);

        $userId = $sensor->getUser()?->getId();
        if ($userId !== null) {
            $this->hub->publish("user.{$userId}", $message);
        }
    }

    /**
     * Publish a new alert.
     */
    public function publishAlert(SensorAlert $alert): void
    {
        $sensor = $alert->getSensor();
        if ($sensor === null) {
            return;
        }

        $userId = $sensor->getUser()?->getId();
        if ($userId === null) {
            return;
        }

        $message = new RealtimeMessage('alert.new', [
            'alert_id' => $alert->getId(),
            'sensor_id' => $sensor->getId(),
            'sensor_name' => $sensor->getName(),
            'message' => $alert->getMessage(),
            'created_at' => $alert->getCreatedAt()?->format(\DateTimeInterface::RFC3339),
        ]);

        // Publish to user's channel
        $this->hub->publish("user.{$userId}", $message);

        // Also publish to sensor-specific channel
        $this->hub->publish("sensors.{$sensor->getId()}", $message);
    }

    /**
     * Publish a new notification.
     */
    public function publishNotification(User $user, Notification $notification): void
    {
        $userId = $user->getId();
        if ($userId === null) {
            return;
        }

        $message = new RealtimeMessage('notification.new', [
            'id' => $notification->getId(),
            'message' => $notification->getMessage(),
            'severity' => $notification->getSeverity(),
            'icon' => $notification->getIcon(),
            'created_at' => $notification->getCreatedAt()?->format(\DateTimeInterface::RFC3339),
        ]);

        $this->hub->publish("user.{$userId}", $message);
    }

    /**
     * Publish a custom event to a channel.
     * 
     * @param array<string, mixed> $data
     */
    public function publish(string $channel, string $event, array $data): void
    {
        $this->hub->publish($channel, new RealtimeMessage($event, $data));
    }

    /**
     * Publish to multiple user channels.
     * 
     * @param array<User> $users
     * @param array<string, mixed> $data
     */
    public function publishToUsers(array $users, string $event, array $data): void
    {
        $message = new RealtimeMessage($event, $data);

        foreach ($users as $user) {
            $userId = $user->getId();
            if ($userId !== null) {
                $this->hub->publish("user.{$userId}", $message);
            }
        }
    }

    /**
     * Broadcast to all subscribers of a sensor's users.
     * 
     * @param array<string, mixed> $data
     */
    public function broadcastSensorEvent(Sensor $sensor, string $event, array $data): void
    {
        $message = new RealtimeMessage($event, [
            'sensor_id' => $sensor->getId(),
            'sensor_name' => $sensor->getName(),
            ...$data,
        ]);

        // Publish to sensor channel
        $this->hub->publish("sensors.{$sensor->getId()}", $message);

        // Publish to owner
        $userId = $sensor->getUser()?->getId();
        if ($userId !== null) {
            $this->hub->publish("user.{$userId}", $message);
        }

        // Publish to users with access permissions
        foreach ($sensor->getAccessPermissions() as $access) {
            $accessUserId = $access->getUser()?->getId();
            if ($accessUserId !== null) {
                $this->hub->publish("user.{$accessUserId}", $message);
            }
        }
    }
}
