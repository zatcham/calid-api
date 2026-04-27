<?php

declare(strict_types=1);

namespace App\Sensor\Entity;

use App\Sensor\Repository\SensorCalibrationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: SensorCalibrationRepository::class)]
class SensorCalibration
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['calibration:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    private ?Sensor $sensor = null;

    #[ORM\Column(type: 'json')]
    #[Groups(['calibration:read'])]
    private array $coefficients = [];

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['calibration:read'])]
    private ?string $appliedDataType = null;

    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['calibration:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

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

    public function getCoefficients(): array
    {
        return $this->coefficients;
    }

    public function setCoefficients(array $coefficients): static
    {
        $this->coefficients = $coefficients;
        return $this;
    }

    public function getAppliedDataType(): ?string
    {
        return $this->appliedDataType;
    }

    public function setAppliedDataType(?string $appliedDataType): static
    {
        $this->appliedDataType = $appliedDataType;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
