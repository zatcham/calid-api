<?php

declare(strict_types=1);

namespace App\Device\Service;

use App\Device\Entity\Device;
use App\Device\Repository\DeviceRepository;
use App\Mqtt\DTO\MqttControlPayload;
use Psr\Log\LoggerInterface;

/**
 * Service for sending MQTT commands to devices.
 */
class DeviceCommandService
{
    private const TOPIC_COMMAND = 'devices/%s/commands';
    private const TOPIC_CONFIG = 'devices/%s/config';

    public function __construct(
        private readonly DeviceRepository $deviceRepository,
        private readonly DeviceProvisioningService $provisioningService,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Generate a command payload to send device configuration.
     */
    public function generateConfigCommand(Device $device): array
    {
        return [
            'command' => 'CONFIG_UPDATE',
            'command_id' => bin2hex(random_bytes(8)),
            'timestamp' => time(),
            'payload' => $this->provisioningService->generateConfigPayload($device),
        ];
    }

    /**
     * Generate a reboot command.
     */
    public function generateRebootCommand(): array
    {
        return [
            'command' => 'REBOOT',
            'command_id' => bin2hex(random_bytes(8)),
            'timestamp' => time(),
        ];
    }

    /**
     * Generate a command to update reporting interval.
     */
    public function generateSetIntervalCommand(int $intervalSeconds): array
    {
        return [
            'command' => 'SET_INTERVAL',
            'command_id' => bin2hex(random_bytes(8)),
            'timestamp' => time(),
            'payload' => [
                'interval' => $intervalSeconds,
            ],
        ];
    }

    /**
     * Generate a firmware update command.
     */
    public function generateFirmwareUpdateCommand(string $firmwareUrl, string $version): array
    {
        return [
            'command' => 'FIRMWARE_UPDATE',
            'command_id' => bin2hex(random_bytes(8)),
            'timestamp' => time(),
            'payload' => [
                'url' => $firmwareUrl,
                'version' => $version,
            ],
        ];
    }

    /**
     * Generate a command to set a pin output state (for relays, etc.).
     */
    public function generateSetPinCommand(string $pinIdentifier, bool $state): array
    {
        return [
            'command' => 'SET_PIN',
            'command_id' => bin2hex(random_bytes(8)),
            'timestamp' => time(),
            'payload' => [
                'pin' => $pinIdentifier,
                'state' => $state,
            ],
        ];
    }

    /**
     * Generate a command to request immediate sensor reading.
     */
    public function generateReadNowCommand(?string $pinIdentifier = null): array
    {
        $command = [
            'command' => 'READ_NOW',
            'command_id' => bin2hex(random_bytes(8)),
            'timestamp' => time(),
        ];

        if ($pinIdentifier) {
            $command['payload'] = ['pin' => $pinIdentifier];
        }

        return $command;
    }

    /**
     * Generate a command to calibrate a sensor.
     */
    public function generateCalibrateCommand(string $pinIdentifier, array $calibrationData): array
    {
        return [
            'command' => 'CALIBRATE',
            'command_id' => bin2hex(random_bytes(8)),
            'timestamp' => time(),
            'payload' => [
                'pin' => $pinIdentifier,
                'calibration' => $calibrationData,
            ],
        ];
    }

    /**
     * Generate a command to identify the device (flash LED, beep, etc.).
     */
    public function generateIdentifyCommand(int $durationSeconds = 10): array
    {
        return [
            'command' => 'IDENTIFY',
            'command_id' => bin2hex(random_bytes(8)),
            'timestamp' => time(),
            'payload' => [
                'duration' => $durationSeconds,
            ],
        ];
    }

    /**
     * Generate a factory reset command.
     */
    public function generateFactoryResetCommand(): array
    {
        return [
            'command' => 'FACTORY_RESET',
            'command_id' => bin2hex(random_bytes(8)),
            'timestamp' => time(),
        ];
    }

    /**
     * Get the MQTT topic for sending commands to a device.
     */
    public function getCommandTopic(Device $device): string
    {
        return sprintf(self::TOPIC_COMMAND, $device->getMqttClientId());
    }

    /**
     * Get the MQTT topic for sending config to a device.
     */
    public function getConfigTopic(Device $device): string
    {
        return sprintf(self::TOPIC_CONFIG, $device->getMqttClientId());
    }
}
