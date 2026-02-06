<?php

declare(strict_types=1);

namespace App\Device\Entity;

use App\Device\Repository\DeviceGroupRepository;
use App\Shared\Audit\Auditable;
use App\User\Entity\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: DeviceGroupRepository::class)]
#[ORM\Table(name: 'device_group')]
#[Auditable(label: 'DeviceGroup')]
class DeviceGroup
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['device_group:read', 'device_group:list'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\Column(length: 100)]
    #[Groups(['device_group:read', 'device_group:list'])]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['device_group:read'])]
    private ?string $description = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Groups(['device_group:read', 'device_group:list'])]
    private ?string $location = null;

    #[ORM\Column(length: 7, nullable: true)]
    #[Groups(['device_group:read', 'device_group:list'])]
    private ?string $color = null;

    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['device_group:read', 'device_group:list'])]
    private ?string $icon = null;

    #[ORM\ManyToMany(targetEntity: Device::class, inversedBy: 'groups')]
    #[ORM\JoinTable(name: 'device_group_devices')]
    #[Groups(['device_group:read'])]
    private Collection $devices;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['device_group:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->devices = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): static
    {
        $this->location = $location;
        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): static
    {
        $this->color = $color;
        return $this;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function setIcon(?string $icon): static
    {
        $this->icon = $icon;
        return $this;
    }

    /**
     * @return Collection<int, Device>
     */
    public function getDevices(): Collection
    {
        return $this->devices;
    }

    public function addDevice(Device $device): static
    {
        if (!$this->devices->contains($device)) {
            $this->devices->add($device);
        }
        return $this;
    }

    public function removeDevice(Device $device): static
    {
        $this->devices->removeElement($device);
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    #[Groups(['device_group:read', 'device_group:list'])]
    public function getDeviceCount(): int
    {
        return $this->devices->count();
    }

    #[Groups(['device_group:list'])]
    public function getOnlineDeviceCount(): int
    {
        return $this->devices->filter(fn(Device $d) => $d->isOnline())->count();
    }
}
