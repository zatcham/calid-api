<?php

declare(strict_types=1);

namespace App\Device\Entity;

use App\Device\Repository\FirmwareReleaseRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: FirmwareReleaseRepository::class)]
class FirmwareRelease
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['firmware:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 64, unique: true)]
    #[Groups(['firmware:read'])]
    private string $version;

    #[ORM\Column(length: 255)]
    #[Groups(['firmware:read'])]
    private string $filePath;

    #[ORM\Column(length: 64)]
    #[Groups(['firmware:read'])]
    private string $checksum;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    #[Groups(['firmware:read'])]
    private bool $isStable = false;

    #[ORM\Column(type: 'json', nullable: true)]
    #[Groups(['firmware:read'])]
    private ?array $metadata = null;

    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['firmware:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function setVersion(string $version): static
    {
        $this->version = $version;
        return $this;
    }

    public function getFilePath(): string
    {
        return $this->filePath;
    }

    public function setFilePath(string $filePath): static
    {
        $this->filePath = $filePath;
        return $this;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function setChecksum(string $checksum): static
    {
        $this->checksum = $checksum;
        return $this;
    }

    public function isStable(): bool
    {
        return $this->isStable;
    }

    public function setIsStable(bool $isStable): static
    {
        $this->isStable = $isStable;
        return $this;
    }

    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    public function setMetadata(?array $metadata): static
    {
        $this->metadata = $metadata;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
