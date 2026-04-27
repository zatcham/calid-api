<?php

declare(strict_types=1);

namespace App\Subscription\Entity;

use App\Subscription\Repository\SubscriptionDiscountRepository;
use App\User\Entity\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SubscriptionDiscountRepository::class)]
#[ORM\HasLifecycleCallbacks]
class SubscriptionDiscount
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 4, max: 20)]
    private ?string $code = null;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: ['percentage', 'fixed_amount', 'free_months', 'credit'])]
    private string $type;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\Positive]
    private float $value;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private \DateTimeImmutable $validFrom;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $maxUsages = null;

    #[ORM\Column(type: Types::JSON)]
    private array $applicablePlans = [];

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    private ?int $durationMonths = null;

    #[ORM\Column]
    private bool $isActive = true;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $createdBy;

    #[ORM\OneToMany(
        mappedBy: 'discount',
        targetEntity: SubscriptionDiscountUsage::class,
        orphanRemoval: true
    )]
    private Collection $usages;

    public function __construct()
    {
        $this->usages = new ArrayCollection();
        $this->validFrom = new \DateTimeImmutable();
        $this->createdAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = strtoupper($code);
        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function getValue(): float
    {
        return $this->value;
    }

    public function setValue(float $value): static
    {
        $this->value = $value;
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

    public function getValidFrom(): \DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function setValidFrom(\DateTimeImmutable $validFrom): static
    {
        $this->validFrom = $validFrom;
        return $this;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function setValidUntil(?\DateTimeImmutable $validUntil): static
    {
        $this->validUntil = $validUntil;
        return $this;
    }

    public function getMaxUsages(): ?int
    {
        return $this->maxUsages;
    }

    public function setMaxUsages(?int $maxUsages): static
    {
        $this->maxUsages = $maxUsages;
        return $this;
    }

    public function getApplicablePlans(): array
    {
        return $this->applicablePlans;
    }

    public function setApplicablePlans(array $applicablePlans): static
    {
        $this->applicablePlans = $applicablePlans;
        return $this;
    }

    public function getDurationMonths(): ?int
    {
        return $this->durationMonths;
    }

    public function setDurationMonths(?int $durationMonths): static
    {
        $this->durationMonths = $durationMonths;
        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;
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

    public function getCreatedBy(): User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(User $createdBy): static
    {
        $this->createdBy = $createdBy;
        return $this;
    }

    public function getUsages(): Collection
    {
        return $this->usages;
    }

    public function addUsage(SubscriptionDiscountUsage $usage): static
    {
        if (!$this->usages->contains($usage)) {
            $this->usages->add($usage);
            $usage->setDiscount($this);
        }
        return $this;
    }

    public function removeUsage(SubscriptionDiscountUsage $usage): static
    {
        if ($this->usages->removeElement($usage)) {
            if ($usage->getDiscount() === $this) {
                $usage->setDiscount(null);
            }
        }
        return $this;
    }

    public function getUsageCount(): int
    {
        return $this->usages->count();
    }

    public function isValid(): bool
    {
        $now = new \DateTimeImmutable();

        if (!$this->isActive) {
            return false;
        }

        if ($this->validUntil && $now > $this->validUntil) {
            return false;
        }

        if ($now < $this->validFrom) {
            return false;
        }

        if ($this->maxUsages !== null && $this->getUsageCount() >= $this->maxUsages) {
            return false;
        }

        return true;
    }
}