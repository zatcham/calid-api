<?php

declare(strict_types=1);

namespace App\Device\Entity;

use App\Device\Enum\SensorType;
use App\Device\Repository\DevicePinRepository;
use App\Sensor\Entity\Sensor;
use App\Shared\Audit\Auditable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: DevicePinRepository::class)]
#[ORM\Table(name: 'device_pin')]
#[ORM\UniqueConstraint(name: 'unique_device_pin', columns: ['device_id', 'pin_identifier'])]
#[Auditable(label: 'DevicePin')]
class DevicePin
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['device:read', 'pin:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Device::class, inversedBy: 'pins')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Device $device = null;

    /**
     * Pin identifier (e.g., "GPIO4", "A0", "D2").
     */
    #[ORM\Column(length: 16)]
    #[Groups(['device:read', 'pin:read'])]
    private ?string $pinIdentifier = null;

    /**
     * Human-readable label for this pin configuration.
     */
    #[ORM\Column(length: 64, nullable: true)]
    #[Groups(['device:read', 'pin:read'])]
    private ?string $label = null;

    /**
     * Type of sensor connected to this pin.
     */
    #[ORM\Column(length: 32, enumType: SensorType::class, nullable: true)]
    #[Groups(['device:read', 'pin:read'])]
    private ?SensorType $sensorType = null;

    /**
     * The logical sensor entity this pin is mapped to.
     */
    #[ORM\ManyToOne(targetEntity: Sensor::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['pin:read'])]
    private ?Sensor $sensor = null;

    /**
     * Pin role for multi-pin sensors (e.g., "data", "trigger", "echo", "sda", "scl").
     */
    #[ORM\Column(length: 32, nullable: true)]
    #[Groups(['device:read', 'pin:read'])]
    private ?string $pinRole = null;

    /**
     * Pin mode: input, output, input_pullup, input_pulldown.
     */
    #[ORM\Column(length: 16, options: ['default' => 'input'])]
    #[Groups(['device:read', 'pin:read'])]
    private string $mode = 'input';

    /**
     * Whether this pin is enabled/active.
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    #[Groups(['device:read', 'pin:read'])]
    private bool $enabled = true;

    /**
     * Pin capabilities from device type.
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['device:read', 'pin:read'])]
    private ?array $capabilities = null;

    /**
     * Custom configuration for this pin (sensor-specific settings).
     * Example: {"calibration_offset": -0.5, "i2c_address": "0x76"}
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['device:read', 'pin:read'])]
    private ?array $config = null;

    /**
     * Data types this pin provides (copied from sensor type or custom).
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['device:read', 'pin:read'])]
    private ?array $dataTypes = null;

    /**
     * Last raw value read from this pin.
     */
    #[ORM\Column(name: '`last_value`', type: Types::FLOAT, nullable: true)]
    private ?float $lastValue = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastReadAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDevice(): ?Device
    {
        return $this->device;
    }

    public function setDevice(?Device $device): static
    {
        $this->device = $device;
        return $this;
    }

    public function getPinIdentifier(): ?string
    {
        return $this->pinIdentifier;
    }

    public function setPinIdentifier(string $pinIdentifier): static
    {
        $this->pinIdentifier = $pinIdentifier;
        return $this;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): static
    {
        $this->label = $label;
        return $this;
    }

    public function getSensorType(): ?SensorType
    {
        return $this->sensorType;
    }

    public function setSensorType(?SensorType $sensorType): static
    {
        $this->sensorType = $sensorType;
        
        // Auto-populate data types from sensor type
        if ($sensorType !== null) {
            $this->dataTypes = $sensorType->getDataTypes();
        }
        
        return $this;
    }

    public function getSensor(): ?Sensor
    {
        return $this->sensor;
    }

    public function setSensor(?Sensor $sensor): static
    {
        $this->sensor = $sensor;
        return $this;
    }

    public function getPinRole(): ?string
    {
        return $this->pinRole;
    }

    public function setPinRole(?string $pinRole): static
    {
        $this->pinRole = $pinRole;
        return $this;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function setMode(string $mode): static
    {
        $this->mode = $mode;
        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;
        return $this;
    }

    public function getCapabilities(): ?array
    {
        return $this->capabilities;
    }

    public function setCapabilities(?array $capabilities): static
    {
        $this->capabilities = $capabilities;
        return $this;
    }

    public function hasCapability(string $capability): bool
    {
        return $this->capabilities !== null && in_array($capability, $this->capabilities, true);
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

    public function getConfigValue(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    public function setConfigValue(string $key, mixed $value): static
    {
        if ($this->config === null) {
            $this->config = [];
        }
        $this->config[$key] = $value;
        return $this;
    }

    public function getDataTypes(): ?array
    {
        return $this->dataTypes;
    }

    public function setDataTypes(?array $dataTypes): static
    {
        $this->dataTypes = $dataTypes;
        return $this;
    }

    public function getLastValue(): ?float
    {
        return $this->lastValue;
    }

    public function setLastValue(?float $lastValue): static
    {
        $this->lastValue = $lastValue;
        $this->lastReadAt = new \DateTimeImmutable();
        return $this;
    }

    public function getLastReadAt(): ?\DateTimeImmutable
    {
        return $this->lastReadAt;
    }
}
