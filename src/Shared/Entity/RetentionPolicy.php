<?php

declare(strict_types=1);

namespace App\Shared\Entity;

use App\Shared\Repository\RetentionPolicyRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RetentionPolicyRepository::class)]
class RetentionPolicy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64)]
    private string $dataType;

    #[ORM\Column(type: 'integer')]
    private int $retentionDays;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $aggregationInterval = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDataType(): string
    {
        return $this->dataType;
    }

    public function setDataType(string $dataType): static
    {
        $this->dataType = $dataType;
        return $this;
    }

    public function getRetentionDays(): int
    {
        return $this->retentionDays;
    }

    public function setRetentionDays(int $retentionDays): static
    {
        $this->retentionDays = $retentionDays;
        return $this;
    }

    public function getAggregationInterval(): ?string
    {
        return $this->aggregationInterval;
    }

    public function setAggregationInterval(?string $aggregationInterval): static
    {
        $this->aggregationInterval = $aggregationInterval;
        return $this;
    }
}
