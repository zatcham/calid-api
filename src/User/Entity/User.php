<?php

declare(strict_types=1);

namespace App\User\Entity;

use App\Alerts\Entity\AlertCondition;
use App\Sensor\Entity\Sensor;
use App\Sensor\Entity\SensorTags;
use App\Shared\Audit\Auditable;
use App\Shared\Entity\Organisation;
use App\Shared\Trait\SoftDeleteTrait;
use App\Subscription\Entity\Subscription;
use App\User\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'There is already an account with this email')]
#[Auditable(label: 'User')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use SoftDeleteTrait;
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private ?string $email = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var string The hashed password
     */
    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column]
    private bool $isVerified = false;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $firstName = null;

    #[ORM\Column(length: 255)]
    private ?string $lastName = null;

    /**
     * @var Collection<int, Sensor>
     */
    #[ORM\OneToMany(targetEntity: Sensor::class, mappedBy: 'user')]
    private Collection $sensors;

    /**
     * @var Collection<int, SensorTags>
     */
    #[ORM\OneToMany(targetEntity: SensorTags::class, mappedBy: 'user')]
    private Collection $sensorTags;

    #[ORM\OneToOne(cascade: ['persist', 'remove'])]
    private ?UserAddress $address = null;

    #[ORM\OneToOne(mappedBy: 'user', cascade: ['persist', 'remove'])]
    private ?UserSettings $userSettings = null;

    /**
     * @var Collection<int, LoginAttempt>
     */
    #[ORM\OneToMany(targetEntity: LoginAttempt::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $loginAttempts;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $plan = null;

    /**
     * @var Collection<int, Notification>
     */
    #[ORM\OneToMany(targetEntity: Notification::class, mappedBy: 'user')]
    private Collection $notifications;

    #[ORM\OneToMany(targetEntity: AlertCondition::class, mappedBy: 'user')]
    private Collection $alertConditions;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $telegramChatId;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $telegramEnrollmentCode;

    #[ORM\OneToMany(targetEntity: Subscription::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    private Collection $subscriptions;

    #[ORM\Column(type: 'boolean')]
    private bool $hasActiveSubscription = false;

    #[ORM\ManyToOne(targetEntity: Organisation::class, inversedBy: 'members')]
    private ?Organisation $organisation = null;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $twoFactorEnabled = false;

    public function __construct()
    {
        $this->sensors = new ArrayCollection();
        $this->sensorTags = new ArrayCollection();
        $this->loginAttempts = new ArrayCollection();
        $this->notifications = new ArrayCollection();
        $this->alertConditions = new ArrayCollection();
        $this->subscriptions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * @see UserInterface
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * @see UserInterface
     */
    public function eraseCredentials(): void
    {
        // If you store any temporary, sensitive data on the user, clear it here
        // $this->plainPassword = null;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    /**
     * @return Collection<int, Sensor>
     */
    public function getSensors(): Collection
    {
        return $this->sensors;
    }

    public function addSensor(Sensor $sensor): static
    {
        if (!$this->sensors->contains($sensor)) {
            $this->sensors->add($sensor);
            $sensor->setUser($this);
        }

        return $this;
    }

    public function removeSensor(Sensor $sensor): static
    {
        if ($this->sensors->removeElement($sensor)) {
            // set the owning side to null (unless already changed)
            if ($sensor->getUser() === $this) {
                $sensor->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, SensorTags>
     */
    public function getSensorTags(): Collection
    {
        return $this->sensorTags;
    }

    public function addSensorTag(SensorTags $sensorTag): static
    {
        if (!$this->sensorTags->contains($sensorTag)) {
            $this->sensorTags->add($sensorTag);
            $sensorTag->setUser($this);
        }

        return $this;
    }

    public function removeSensorTag(SensorTags $sensorTag): static
    {
        if ($this->sensorTags->removeElement($sensorTag)) {
            // set the owning side to null (unless already changed)
            if ($sensorTag->getUser() === $this) {
                $sensorTag->setUser(null);
            }
        }

        return $this;
    }

    public function getAddress(): ?UserAddress
    {
        return $this->address;
    }

    public function setAddress(?UserAddress $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getUserSettings(): ?UserSettings
    {
        return $this->userSettings;
    }

    public function setUserSettings(?UserSettings $userSettings): static
    {
        // unset the owning side of the relation if necessary
        if ($userSettings === null && $this->userSettings !== null) {
            $this->userSettings->setUser(null);
        }

        // set the owning side of the relation if necessary
        if ($userSettings !== null && $userSettings->getUser() !== $this) {
            $userSettings->setUser($this);
        }

        $this->userSettings = $userSettings;

        return $this;
    }

    /**
     * @return Collection<int, LoginAttempt>
     */
    public function getLoginAttempts(): Collection
    {
        return $this->loginAttempts;
    }

    public function setLoginAttempts(Collection $loginAttempts): static
    {
        $this->loginAttempts = $loginAttempts;
        return $this;
    }

    public function addLoginAttempt(LoginAttempt $loginAttempt): static
    {
        if (!$this->loginAttempts->contains($loginAttempt)) {
            $this->loginAttempts->add($loginAttempt);
            $loginAttempt->setUser($this);
        }

        return $this;
    }

    public function removeLoginAttempt(LoginAttempt $loginAttempt): static
    {
        if ($this->loginAttempts->removeElement($loginAttempt)) {
            // set the owning side to null (unless already changed)
            if ($loginAttempt->getUser() === $this) {
                $loginAttempt->setUser(null);
            }
        }

        return $this;
    }

    public function getPlan(): ?string
    {
        return $this->plan;
    }

    public function setPlan(string $plan): self
    {
        $this->plan = $plan;

        return $this;
    }

    /**
     * @return Collection<int, Notification>
     */
    public function getNotifications(): Collection
    {
        return $this->notifications;
    }

    public function addNotification(Notification $notification): static
    {
        if (!$this->notifications->contains($notification)) {
            $this->notifications->add($notification);
            $notification->setUser($this);
        }

        return $this;
    }

    public function removeNotification(Notification $notification): static
    {
        if ($this->notifications->removeElement($notification)) {
            // set the owning side to null (unless already changed)
            if ($notification->getUser() === $this) {
                $notification->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, AlertCondition>
     */
    public function getAlertConditions(): Collection
    {
        return $this->alertConditions;
    }

    public function addAlertCondition(AlertCondition $alertCondition): static
    {
        if (!$this->alertConditions->contains($alertCondition)) {
            $this->alertConditions->add($alertCondition);
            $alertCondition->setUser($this);
        }

        return $this;
    }

    public function removeAlertCondition(AlertCondition $alertCondition): static
    {
        if ($this->alertConditions->removeElement($alertCondition)) {
            // set the owning side to null (unless already changed)
            if ($alertCondition->getUser() === $this) {
                $alertCondition->setUser(null);
            }
        }

        return $this;
    }

    public function getTelegramChatId(): ?string
    {
        return $this->telegramChatId;
    }

    public function setTelegramChatId(string $telegramChatId): self
    {
        $this->telegramChatId = $telegramChatId;
        return $this;
    }

    public function getTelegramEnrollmentCode(): ?string
    {
        return $this->telegramEnrollmentCode;
    }

    public function setTelegramEnrollmentCode(string $telegramEnrollmentCode): self
    {
        $this->telegramEnrollmentCode = $telegramEnrollmentCode;
        return $this;
    }

    public function getSubscriptions(): Collection
    {
        return $this->subscriptions;
    }

    public function addSubscription(Subscription $subscription): self
    {
        if (!$this->subscriptions->contains($subscription)) {
            $this->subscriptions->add($subscription);
            $subscription->setUser($this);
        }

        return $this;
    }

    public function removeSubscription(Subscription $subscription): self
    {
        if ($this->subscriptions->removeElement($subscription)) {
            // set the owning side to null (unless already changed)
            if ($subscription->getUser() === $this) {
                $subscription->setUser(null);
            }
        }

        return $this;
    }

    public function hasActiveSubscription(): bool
    {
        return $this->hasActiveSubscription;
    }

    public function setHasActiveSubscription(bool $hasActiveSubscription): self
    {
        $this->hasActiveSubscription = $hasActiveSubscription;
        return $this;
    }

    public function getOrganisation(): ?Organisation
    {
        return $this->organisation;
    }

    public function setOrganisation(?Organisation $organisation): self
    {
        $this->organisation = $organisation;
        return $this;
    }

    public function isTwoFactorEnabled(): bool
    {
        return $this->twoFactorEnabled;
    }

    public function setTwoFactorEnabled(bool $twoFactorEnabled): self
    {
        $this->twoFactorEnabled = $twoFactorEnabled;
        return $this;
    }
}
