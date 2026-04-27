<?php

declare(strict_types=1);

namespace App\Sensor\Entity;

use App\Shared\Entity\Organisation;
use App\User\Entity\User;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class SensorAccess
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: "accessPermissions")]
    #[ORM\JoinColumn(nullable: false)]
    private ?Sensor $sensor = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\ManyToOne]
    private ?Organisation $organization = null;

    #[ORM\Column(length: 20)]
    private string $accessLevel = 'READ'; // READ, WRITE, ADMIN

    #[ORM\Column]
    private \DateTimeImmutable $grantedAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $grantedBy = null;

    public function __construct()
    {
        $this->grantedAt = new \DateTimeImmutable();
    }

    // Add getters and setters

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSensor(): ?Sensor
    {
        return $this->sensor;
    }

    public function setSensor(?Sensor $sensor): self
    {
        $this->sensor = $sensor;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getOrganization(): ?Organisation
    {
        return $this->organization;
    }

    public function setOrganization(?Organisation $organization): self
    {
        $this->organization = $organization;

        return $this;
    }

    public function getAccessLevel(): string
    {
        return $this->accessLevel;
    }

    public function setAccessLevel(string $accessLevel): self
    {
        $this->accessLevel = $accessLevel;

        return $this;
    }

    public function getGrantedAt(): \DateTimeImmutable
    {
        return $this->grantedAt;
    }

    public function setGrantedAt(\DateTimeImmutable $grantedAt): self
    {
        $this->grantedAt = $grantedAt;

        return $this;
    }

    public function getGrantedBy(): ?User
    {
        return $this->grantedBy;
    }

    public function setGrantedBy(?User $grantedBy): self
    {
        $this->grantedBy = $grantedBy;

        return $this;
    }

}