<?php

declare(strict_types=1);

namespace App\Alerts\Entity;

use App\Alerts\Repository\AlertConditionRepository;
use App\Sensor\Entity\Sensor;
use App\Shared\Audit\Auditable;
use App\User\Entity\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: AlertConditionRepository::class)]
#[Auditable(label: 'AlertCondition')]
class AlertCondition
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['alert_condition:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'alertConditions')]
    #[Groups(['alert_condition:read'])]
    private ?User $user = null;

    #[ORM\ManyToMany(targetEntity: Sensor::class)]
    #[Groups(['alert_condition:read'])]
    private Collection $sensors;

    #[ORM\Column(name: '`condition`', length: 255)]
    #[Groups(['alert_condition:read'])]
    private ?string $condition = null;

    #[ORM\Column(type: 'float')]
    #[Groups(['alert_condition:read'])]
    private ?float $threshold = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    #[Groups(['alert_condition:read'])]
    private bool $enabled = true;

    #[ORM\Column(length: 255)]
    #[Groups(['alert_condition:read'])]
    private ?string $data_type = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['alert_condition:read'])]
    private ?string $dslExpression = null;

    public function __construct()
    {
        $this->sensors = new ArrayCollection();
    }

    // Getters and setters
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

    public function getSensors(): Collection
    {
        return $this->sensors;
    }

    public function addSensor(Sensor $sensor): static
    {
        if (!$this->sensors->contains($sensor)) {
            $this->sensors[] = $sensor;
        }
        return $this;
    }

    public function removeSensor(Sensor $sensor): static
    {
        $this->sensors->removeElement($sensor);
        return $this;
    }

    public function getCondition(): ?string
    {
        return $this->condition;
    }

    public function setCondition(string $condition): static
    {
        $this->condition = $condition;
        return $this;
    }

    public function getThreshold(): ?float
    {
        return $this->threshold;
    }

    public function setThreshold(float $threshold): static
    {
        $this->threshold = $threshold;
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

    public function __toString(): string
    {
        return sprintf('Alert condition #%d', $this->id);
    }

    public function getDataType(): ?string
    {
        return $this->data_type;
    }

    public function setDataType(string $data_type): static
    {
        $this->data_type = $data_type;

        return $this;
    }

    public function getDslExpression(): ?string
    {
        return $this->dslExpression;
    }

    public function setDslExpression(?string $dslExpression): static
    {
        $this->dslExpression = $dslExpression;
        return $this;
    }
}
