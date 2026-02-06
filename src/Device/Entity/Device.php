<?php

declare(strict_types=1);

namespace App\Device\Entity;

use App\Device\Enum\DeviceType;
use App\Device\Repository\DeviceRepository;
use App\Shared\Audit\Auditable;
use App\User\Entity\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Serializer\Annotation\SerializedName;

#[ORM\Entity(repositoryClass: DeviceRepository::class)]
#[ORM\Table(name: 'device')]
#[ORM\Index(columns: ['hardware_id'], name: 'idx_device_hardware_id')]
#[Auditable(label: 'Device')]
class Device
{
    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_PROVISIONING = 'provisioning';
    public const STATUS_ERROR = 'error';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['device:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\Column(length: 255)]
    #[Groups(['device:read'])]
    private ?string $name = null;

    /**
     * Unique hardware identifier (MAC address or chip ID).
     */
    #[ORM\Column(length: 64, unique: true)]
    #[Groups(['device:read'])]
    #[SerializedName('hardware_id')]
    private ?string $hardwareId = null;

    #[ORM\Column(length: 32, enumType: DeviceType::class)]
    #[Groups(['device:read'])]
    #[SerializedName('device_type')]
    private DeviceType $deviceType;

    #[ORM\Column(length: 32)]
    #[Groups(['device:read'])]
    private string $status = self::STATUS_OFFLINE;

    /**
     * Firmware version running on device.
     */
    #[ORM\Column(length: 32, nullable: true)]
    #[Groups(['device:read'])]
    #[SerializedName('firmware_version')]
    private ?string $firmwareVersion = null;

    /**
     * Target firmware version for staged rollout.
     */
    #[ORM\Column(length: 32, nullable: true)]
    #[Groups(['device:read'])]
    #[SerializedName('target_firmware_version')]
    private ?string $targetFirmwareVersion = null;

    /**
     * OTA status (idle, scheduled, in_progress, failed, rolled_back, completed).
     */
    #[ORM\Column(length: 32, nullable: true)]
    #[Groups(['device:read'])]
    #[SerializedName('ota_status')]
    private ?string $otaStatus = null;

    /**
     * OTA progress percentage (0-100).
     */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Groups(['device:read'])]
    #[SerializedName('ota_progress')]
    private ?int $otaProgress = null;

    /**
     * API key for device authentication.
     */
    #[ORM\Column(length: 128)]
    private ?string $apiKey = null;

    /**
     * MQTT client ID for this device.
     */
    #[ORM\Column(length: 64, unique: true)]
    #[Groups(['device:read'])]
    #[SerializedName('mqtt_client_id')]
    private ?string $mqttClientId = null;

    /**
     * Data reporting interval in seconds.
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 60])]
    #[Groups(['device:read', 'device:config'])]
    #[SerializedName('reporting_interval')]
    private int $reportingInterval = 60;

    /**
     * IP address of the device (last known).
     */
    #[ORM\Column(length: 45, nullable: true)]
    #[Groups(['device:read'])]
    #[SerializedName('ip_address')]
    private ?string $ipAddress = null;

    /**
     * WiFi SSID the device is connected to.
     */
    #[ORM\Column(length: 64, nullable: true)]
    #[Groups(['device:read'])]
    #[SerializedName('wifi_ssid')]
    private ?string $wifiSsid = null;

    /**
     * WiFi signal strength (RSSI).
     */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Groups(['device:read'])]
    #[SerializedName('wifi_rssi')]
    private ?int $wifiRssi = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['device:read'])]
    #[SerializedName('created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['device:read'])]
    #[SerializedName('last_seen_at')]
    private ?\DateTimeImmutable $lastSeenAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $provisionedAt = null;

    /**
     * Device configuration (JSON).
     * Stores custom settings like timezone, display settings, etc.
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['device:config'])]
    private ?array $config = null;

    /**
     * @var Collection<int, DevicePin>
     */
    #[ORM\OneToMany(targetEntity: DevicePin::class, mappedBy: 'device', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Groups(['device:read'])]
    private Collection $pins;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->pins = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;
        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getHardwareId(): ?string
    {
        return $this->hardwareId;
    }

    public function setHardwareId(string $hardwareId): static
    {
        $this->hardwareId = $hardwareId;
        return $this;
    }

    public function getDeviceType(): DeviceType
    {
        return $this->deviceType;
    }

    #[Groups(['device:read'])]
    #[SerializedName('device_type_display')]
    public function getDeviceTypeDisplay(): string
    {
        return $this->deviceType->getDisplayName();
    }

    public function setDeviceType(DeviceType $deviceType): static
    {
        $this->deviceType = $deviceType;
        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;
        return $this;
    }

    public function isOnline(): bool
    {
        return $this->status === self::STATUS_ONLINE;
    }

    public function getFirmwareVersion(): ?string
    {
        return $this->firmwareVersion;
    }

    public function setFirmwareVersion(?string $firmwareVersion): static
    {
        $this->firmwareVersion = $firmwareVersion;
        return $this;
    }

    public function getTargetFirmwareVersion(): ?string
    {
        return $this->targetFirmwareVersion;
    }

    public function setTargetFirmwareVersion(?string $targetFirmwareVersion): static
    {
        $this->targetFirmwareVersion = $targetFirmwareVersion;
        return $this;
    }

    public function getOtaStatus(): ?string
    {
        return $this->otaStatus;
    }

    public function setOtaStatus(?string $otaStatus): static
    {
        $this->otaStatus = $otaStatus;
        return $this;
    }

    public function getOtaProgress(): ?int
    {
        return $this->otaProgress;
    }

    public function setOtaProgress(?int $otaProgress): static
    {
        $this->otaProgress = $otaProgress;
        return $this;
    }

    public function getApiKey(): ?string
    {
        return $this->apiKey;
    }

    public function setApiKey(string $apiKey): static
    {
        $this->apiKey = $apiKey;
        return $this;
    }

    public function getMqttClientId(): ?string
    {
        return $this->mqttClientId;
    }

    public function setMqttClientId(string $mqttClientId): static
    {
        $this->mqttClientId = $mqttClientId;
        return $this;
    }

    public function getReportingInterval(): int
    {
        return $this->reportingInterval;
    }

    public function setReportingInterval(int $reportingInterval): static
    {
        $this->reportingInterval = $reportingInterval;
        return $this;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): static
    {
        $this->ipAddress = $ipAddress;
        return $this;
    }

    public function getWifiSsid(): ?string
    {
        return $this->wifiSsid;
    }

    public function setWifiSsid(?string $wifiSsid): static
    {
        $this->wifiSsid = $wifiSsid;
        return $this;
    }

    public function getWifiRssi(): ?int
    {
        return $this->wifiRssi;
    }

    public function setWifiRssi(?int $wifiRssi): static
    {
        $this->wifiRssi = $wifiRssi;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function setLastSeenAt(?\DateTimeImmutable $lastSeenAt): static
    {
        $this->lastSeenAt = $lastSeenAt;
        return $this;
    }

    public function updateLastSeen(): static
    {
        $this->lastSeenAt = new \DateTimeImmutable();
        return $this;
    }

    public function getProvisionedAt(): ?\DateTimeImmutable
    {
        return $this->provisionedAt;
    }

    public function setProvisionedAt(?\DateTimeImmutable $provisionedAt): static
    {
        $this->provisionedAt = $provisionedAt;
        return $this;
    }

    public function getConfig(): ?array
    {
        return $this->config;
    }

    public function setConfig(?array $config): static
    {
        $this->config = $config;
        return $this;
    }

    /**
     * @return Collection<int, DevicePin>
     */
    public function getPins(): Collection
    {
        return $this->pins;
    }

    public function addPin(DevicePin $pin): static
    {
        if (!$this->pins->contains($pin)) {
            $this->pins->add($pin);
            $pin->setDevice($this);
        }
        return $this;
    }

    public function removePin(DevicePin $pin): static
    {
        if ($this->pins->removeElement($pin)) {
            if ($pin->getDevice() === $this) {
                $pin->setDevice(null);
            }
        }
        return $this;
    }

    /**
     * Get the MQTT topic prefix for this device.
     */
    public function getMqttTopicPrefix(): string
    {
        return 'devices/' . $this->mqttClientId;
    }

    /**
     * Generate a new API key for this device.
     */
    public function regenerateApiKey(): string
    {
        $this->apiKey = bin2hex(random_bytes(32));
        return $this->apiKey;
    }
}
