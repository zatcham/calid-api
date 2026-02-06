<?php

declare(strict_types=1);

namespace App\Alerts\Entity;

use App\Alerts\Repository\SensorAlertRepository;
use App\Sensor\Entity\Sensor;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SensorAlertRepository::class)]
class SensorAlert
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'sensorAlerts')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Sensor $sensor = null;

    #[ORM\Column(length: 255)]
    private ?string $message = null;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\ManyToOne]
    private ?AlertCondition $alert_condition = null;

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
}
