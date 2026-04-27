<?php

declare(strict_types=1);

namespace App\Device\Service;

use App\Device\Entity\Device;
use App\Device\Entity\DevicePin;
use App\Device\Enum\DeviceType;
use App\Device\Enum\SensorType;
use App\Device\Repository\DeviceRepository;
use App\Sensor\Entity\Sensor;
use App\Sensor\Repository\SensorRepository;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class DeviceProvisioningService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DeviceRepository $deviceRepository,
        private readonly SensorRepository $sensorRepository,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Provision a new device for a user.
     * Creates the device and initializes default pin configuration.
     */
    public function provisionDevice(
        User $user,
        string $hardwareId,
        DeviceType $deviceType,
        string $name,
        ?array $initialConfig = null
    ): Device {
        // Check if device already exists
        $existing = $this->deviceRepository->findByHardwareId($hardwareId);
        if ($existing) {
            throw new \RuntimeException('Device with this hardware ID already exists');
        }

        $device = new Device();
        $device->setUser($user);
        $device->setHardwareId($hardwareId);
        $device->setDeviceType($deviceType);
        $device->setName($name);
        $device->setStatus(Device::STATUS_PROVISIONING);
        $device->setMqttClientId($this->generateMqttClientId($hardwareId));
        $device->regenerateApiKey();
        
        if ($initialConfig) {
            $device->setConfig($initialConfig);
        }

        // Initialize default pins for this device type
        $this->initializeDefaultPins($device);

        $this->entityManager->persist($device);
        $this->entityManager->flush();

        $this->logger->info('Device provisioned', [
            'device_id' => $device->getId(),
            'hardware_id' => $hardwareId,
            'type' => $deviceType->value,
            'user_id' => $user->getId(),
        ]);

        return $device;
    }

    /**
     * Complete device provisioning after first successful connection.
     */
    public function completeProvisioning(Device $device, array $deviceInfo): void
    {
        $device->setStatus(Device::STATUS_ONLINE);
        $device->setProvisionedAt(new \DateTimeImmutable());
        $device->updateLastSeen();

        if (isset($deviceInfo['firmware_version'])) {
            $device->setFirmwareVersion($deviceInfo['firmware_version']);
        }
        if (isset($deviceInfo['ip_address'])) {
            $device->setIpAddress($deviceInfo['ip_address']);
        }
        if (isset($deviceInfo['wifi_ssid'])) {
            $device->setWifiSsid($deviceInfo['wifi_ssid']);
        }
        if (isset($deviceInfo['wifi_rssi'])) {
            $device->setWifiRssi((int)$deviceInfo['wifi_rssi']);
        }

        $this->entityManager->flush();

        $this->logger->info('Device provisioning completed', [
            'device_id' => $device->getId(),
            'hardware_id' => $device->getHardwareId(),
        ]);
    }

    /**
     * Initialize default pins based on device type.
     */
    private function initializeDefaultPins(Device $device): void
    {
        $defaultPins = $device->getDeviceType()->getDefaultPins();

        foreach ($defaultPins as $pinConfig) {
            $pin = new DevicePin();
            $pin->setPinIdentifier($pinConfig['pin']);
            $pin->setCapabilities($pinConfig['capabilities']);
            $pin->setEnabled(false); // Disabled by default until configured
            $pin->setMode('input');
            
            $device->addPin($pin);
        }
    }

    /**
     * Configure a pin with a sensor.
     */
    public function configurePin(
        Device $device,
        string $pinIdentifier,
        SensorType $sensorType,
        ?string $label = null,
        ?string $pinRole = null,
        ?array $config = null
    ): DevicePin {
        $pin = $this->findPinByIdentifier($device, $pinIdentifier);
        
        if (!$pin) {
            throw new \RuntimeException("Pin {$pinIdentifier} not found on device");
        }

        $pin->setSensorType($sensorType);
        $pin->setLabel($label);
        $pin->setPinRole($pinRole);
        $pin->setEnabled(true);
        
        if ($config) {
            $pin->setConfig($config);
        }

        // Set appropriate mode based on sensor protocol
        $protocol = $sensorType->getProtocol();
        $pin->setMode(match($protocol) {
            'analog' => 'input',
            'digital', 'digital_pulse', 'one_wire' => 'input',
            'i2c' => $pin->hasCapability('i2c_sda') ? 'i2c_sda' : 'i2c_scl',
            default => 'input',
        });

        $this->entityManager->flush();

        return $pin;
    }

    /**
     * Link a pin configuration to a logical sensor entity.
     */
    public function linkPinToSensor(DevicePin $pin, Sensor $sensor): void
    {
        $pin->setSensor($sensor);
        $this->entityManager->flush();
    }

    /**
     * Create a new sensor entity from a pin configuration.
     */
    public function createSensorFromPin(DevicePin $pin): Sensor
    {
        $device = $pin->getDevice();
        
        $sensor = new Sensor();
        $sensor->setUser($device->getUser());
        $sensor->setName($pin->getLabel() ?? $pin->getSensorType()?->getDisplayName() ?? 'Sensor');
        $sensor->setUniqueId($this->generateSensorUniqueId($device, $pin));
        $sensor->setStatus('pending');
        $sensor->setDataTypes($pin->getDataTypes());
        $sensor->setApiKey(bin2hex(random_bytes(16)));

        $this->entityManager->persist($sensor);
        
        $pin->setSensor($sensor);
        
        $this->entityManager->flush();

        return $sensor;
    }

    /**
     * Generate device configuration payload for MQTT.
     */
    public function generateConfigPayload(Device $device): array
    {
        $pins = [];
        foreach ($device->getPins() as $pin) {
            if (!$pin->isEnabled()) {
                continue;
            }

            $pins[] = [
                'pin' => $pin->getPinIdentifier(),
                'sensor_type' => $pin->getSensorType()?->value,
                'role' => $pin->getPinRole(),
                'mode' => $pin->getMode(),
                'data_types' => $pin->getDataTypes(),
                'config' => $pin->getConfig(),
                'sensor_id' => $pin->getSensor()?->getUniqueId(),
            ];
        }

        return [
            'device_id' => $device->getMqttClientId(),
            'reporting_interval' => $device->getReportingInterval(),
            'pins' => $pins,
            'config' => $device->getConfig(),
            'timestamp' => time(),
        ];
    }

    /**
     * Update device status based on heartbeat/telemetry.
     */
    public function updateDeviceStatus(
        Device $device,
        string $status,
        ?array $networkInfo = null
    ): void {
        $device->setStatus($status);
        $device->updateLastSeen();

        if ($networkInfo) {
            if (isset($networkInfo['ip_address'])) {
                $device->setIpAddress($networkInfo['ip_address']);
            }
            if (isset($networkInfo['wifi_ssid'])) {
                $device->setWifiSsid($networkInfo['wifi_ssid']);
            }
            if (isset($networkInfo['wifi_rssi'])) {
                $device->setWifiRssi((int)$networkInfo['wifi_rssi']);
            }
        }

        $this->entityManager->flush();
    }

    private function findPinByIdentifier(Device $device, string $identifier): ?DevicePin
    {
        foreach ($device->getPins() as $pin) {
            if ($pin->getPinIdentifier() === $identifier) {
                return $pin;
            }
        }
        return null;
    }

    private function generateMqttClientId(string $hardwareId): string
    {
        return 'device_' . substr(hash('sha256', $hardwareId), 0, 16);
    }

    private function generateSensorUniqueId(Device $device, DevicePin $pin): string
    {
        return sprintf(
            '%s_%s_%s',
            substr($device->getHardwareId(), -8),
            $pin->getPinIdentifier(),
            bin2hex(random_bytes(4))
        );
    }
}
