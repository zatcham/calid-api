<?php

declare(strict_types=1);

namespace App\Alerts\Entity;

use App\Alerts\Repository\SensorAlertRepository;
use App\Sensor\Entity\Sensor;
use App\Shared\Audit\Auditable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: SensorAlertRepository::class)]
#[ORM\Index(columns: ['created_at'], name: 'idx_sensor_alert_created_at')]
#[ORM\Index(columns: ['acknowledged'], name: 'idx_sensor_alert_acknowledged')]
#[Auditable(label: 'SensorAlert')]
class SensorAlert
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['alert:read', 'alert:list'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'sensorAlerts')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['alert:read', 'alert:list'])]
    private ?Sensor $sensor = null;

    #[ORM\Column(length: 255)]
    #[Groups(['alert:read', 'alert:list'])]
    private ?string $message = null;

    #[ORM\Column(type: 'datetime')]
    #[Groups(['alert:read', 'alert:list'])]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\ManyToOne]
    #[Groups(['alert:read'])]
    private ?AlertCondition $alert_condition = null;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    #[Groups(['alert:read', 'alert:list'])]
    private bool $acknowledged = false;

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[Groups(['alert:read'])]
    private ?\DateTimeInterface $acknowledgedAt = null;

    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['alert:read', 'alert:list'])]
    private ?string $severity = 'warning';

    public function getId(): ?int
    {
        return $this->id;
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

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(string $message): static
    {
        $this->message = $message;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getAlertCondition(): ?AlertCondition
    {
        return $this->alert_condition;
    }

    public function setAlertCondition(?AlertCondition $alert_condition): static
    {
        $this->alert_condition = $alert_condition;

        return $this;
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged;
    }

    public function setAcknowledged(bool $acknowledged): static
    {
        $this->acknowledged = $acknowledged;

        return $this;
    }

    public function getAcknowledgedAt(): ?\DateTimeInterface
    {
        return $this->acknowledgedAt;
    }

    public function setAcknowledgedAt(?\DateTimeInterface $acknowledgedAt): static
    {
        $this->acknowledgedAt = $acknowledgedAt;

        return $this;
    }

    public function acknowledge(): static
    {
        $this->acknowledged = true;
        $this->acknowledgedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getSeverity(): ?string
    {
        return $this->severity;
    }

    public function setSeverity(?string $severity): static
    {
        $this->severity = $severity;

        return $this;
    }
}
