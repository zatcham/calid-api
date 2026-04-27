<?php

declare(strict_types=1);

namespace App\User\Entity;

use App\User\Repository\UserSettingsRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UserSettingsRepository::class)]
class UserSettings
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'userSettings', cascade: ['persist', 'remove'])]
    private ?User $user = null;

    #[ORM\Column]
    private ?bool $darkMode = null;

    #[ORM\Column]
    private ?bool $notify_alerts_by_email = null;

    #[ORM\Column]
    private ?bool $notify_alerts_by_push = null;

    #[ORM\Column(length: 255)]
    private ?string $units = null;

    #[ORM\Column]
    private ?bool $notify_by_sms = null;

    #[ORM\Column]
    private ?bool $get_started_shown = null;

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

    public function isDarkMode(): ?bool
    {
        return $this->darkMode;
    }

    public function setDarkMode(bool $darkMode): static
    {
        $this->darkMode = $darkMode;

        return $this;
    }

    public function isNotifyAlertsByEmail(): ?bool
    {
        return $this->notify_alerts_by_email;
    }

    public function setNotifyAlertsByEmail(bool $notify_alerts_by_email): static
    {
        $this->notify_alerts_by_email = $notify_alerts_by_email;

        return $this;
    }

    public function isNotifyAlertsByPush(): ?bool
    {
        return $this->notify_alerts_by_push;
    }

    public function setNotifyAlertsByPush(bool $notify_alerts_by_push): static
    {
        $this->notify_alerts_by_push = $notify_alerts_by_push;

        return $this;
    }

    public function getUnits(): ?string
    {
        return $this->units;
    }

    public function setUnits(string $units): static
    {
        $this->units = $units;

        return $this;
    }

    public function isNotifyBySms(): ?bool
    {
        return $this->notify_by_sms;
    }

    public function setNotifyBySms(bool $notify_by_sms): static
    {
        $this->notify_by_sms = $notify_by_sms;

        return $this;
    }

    public function isGetStartedShown(): ?bool
    {
        return $this->get_started_shown;
    }

    public function setGetStartedShown(bool $get_started_shown): static
    {
        $this->get_started_shown = $get_started_shown;

        return $this;
    }
}
