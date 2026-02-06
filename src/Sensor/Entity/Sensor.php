<?php

declare(strict_types=1);

namespace App\Sensor\Entity;

use App\Alerts\Entity\SensorAlert;
use App\Sensor\Repository\SensorRepository;
use App\Shared\Audit\Auditable;
use App\User\Entity\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: SensorRepository::class)]
#[Auditable(label: 'Sensor')]
class Sensor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['sensor:read', 'alert_condition:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'sensors')]
    private ?User $user = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['sensor:read', 'alert_condition:read'])]
    private ?string $name = null;

    #[ORM\Column(length: 20, unique: true)]
    #[Groups(['sensor:read', 'alert_condition:read'])]
    private ?string $unique_id;
    // TODO
    #[ORM\Column(type: Types::GUID, nullable: true)]
    private ?string $uuid = null;

    #[ORM\Column(type: Types::ARRAY, nullable: true)]
    #[Groups(['sensor:read'])]
    private ?array $data_types = null;

    #[ORM\Column(length: 255)]
    private ?string $status = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $location = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private ?bool $protected = false;

    #[ORM\ManyToMany(targetEntity: SensorTags::class, inversedBy: 'sensors')]
    private Collection $tags;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $api_key = null;

    #[ORM\Column(nullable: true)]
    private ?bool $shownOnAverage = null;

    /**
     * @var Collection<int, SensorAlert>
     */
    #[ORM\OneToMany(targetEntity: SensorAlert::class, mappedBy: 'sensor', orphanRemoval: true)]
    private Collection $sensorAlerts;

    #[ORM\OneToMany(targetEntity: SensorAccess::class, mappedBy: 'sensor', orphanRemoval: true)]
    private Collection $accessPermissions;

    #[ORM\Column(options: ['default' => false])]
    private bool $isPublic = false;

    public function __construct()
    {
        $this->tags = new ArrayCollection();
        $this->sensorAlerts = new ArrayCollection();
        $this->accessPermissions = new ArrayCollection();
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

    public function getUniqueId(): ?string
    {
        return $this->unique_id;
    }

    public function setUniqueId(string $unique_id): static
    {
        $this->unique_id = $unique_id;

        return $this;
    }

    public function getUuid(): ?string
    {
        return $this->uuid;
    }

    public function setUuid(string $uuid): static
    {
        $this->uuid = $uuid;

        return $this;
    }

    public function getDataTypes(): ?array
    {
        return $this->data_types;
    }

    public function setDataTypes(?array $data_types): static
    {
        $this->data_types = $data_types;

        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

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

    public function isProtected(): bool
    {
        return $this->protected;
    }

    public function setProtected(bool $protected): static
    {
        $this->protected = $protected;
        return $this;
    }

    /**
     * @return Collection<int, SensorTags>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    public function addTag(SensorTags $tag): static
    {
        if (!$this->tags->contains($tag)) {
            $this->tags->add($tag);
        }

        return $this;
    }

    public function removeTag(SensorTags $tag): static
    {
        $this->tags->removeElement($tag);

        return $this;
    }

    public function getApiKey(): ?string
    {
        return $this->api_key;
    }

    public function setApiKey(string $api_key): static
    {
        $this->api_key = $api_key;
        return $this;
    }

    public function isShownOnAverage(): ?bool
    {
        return $this->shownOnAverage;
    }

    public function setShownOnAverage(?bool $shownOnAverage): static
    {
        $this->shownOnAverage = $shownOnAverage;

        return $this;
    }

    /**
     * Returns the sensor alerts
     * @return Collection<int, SensorAlert>
     */
    public function getSensorAlerts(): Collection
    {
        return $this->sensorAlerts;
    }

    /**
     * Add a sensor alert to the sensor
     * @param SensorAlert $sensorAlert
     * @return $this
     */
    public function addSensorAlert(SensorAlert $sensorAlert): static
    {
        if (!$this->sensorAlerts->contains($sensorAlert)) {
            $this->sensorAlerts->add($sensorAlert);
            $sensorAlert->setSensor($this);
        }

        return $this;
    }

    /**
     * Remove a sensor alert from the sensor
     * @param SensorAlert $sensorAlert
     * @return $this
     */
    public function removeSensorAlert(SensorAlert $sensorAlert): static
    {
        if ($this->sensorAlerts->removeElement($sensorAlert)) {
            // set the owning side to null (unless already changed)
            if ($sensorAlert->getSensor() === $this) {
                $sensorAlert->setSensor(null);
            }
        }

        return $this;
    }

    public function getAccessPermissions(): Collection
    {
        return $this->accessPermissions;
    }

    public function addAccessPermission(SensorAccess $access): self
    {
        if (!$this->accessPermissions->contains($access)) {
            $this->accessPermissions->add($access);
        }
        return $this;
    }

    public function removeAccessPermission(SensorAccess $access): self
    {
        $this->accessPermissions->removeElement($access);
        return $this;
    }

    public function isPublic(): bool
    {
        return $this->isPublic;
    }

    public function setIsPublic(bool $isPublic): self
    {
        $this->isPublic = $isPublic;
        return $this;
    }

}
