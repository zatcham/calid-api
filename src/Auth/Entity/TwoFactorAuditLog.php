<?php

declare(strict_types=1);

namespace App\Auth\Entity;

use App\User\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'two_factor_audit_log')]
#[ORM\Index(columns: ['user_id'], name: 'idx_audit_user')]
#[ORM\Index(columns: ['event_type'], name: 'idx_audit_event')]
#[ORM\Index(columns: ['created_at'], name: 'idx_audit_created')]
class TwoFactorAuditLog
{
    public const EVENT_2FA_ENABLED = '2fa_enabled';
    public const EVENT_2FA_DISABLED = '2fa_disabled';
    public const EVENT_TOTP_SETUP_STARTED = 'totp_setup_started';
    public const EVENT_TOTP_SETUP_COMPLETED = 'totp_setup_completed';
    public const EVENT_TOTP_VERIFICATION_SUCCESS = 'totp_verification_success';
    public const EVENT_TOTP_VERIFICATION_FAILED = 'totp_verification_failed';
    public const EVENT_EMAIL_CODE_SENT = 'email_code_sent';
    public const EVENT_EMAIL_VERIFICATION_SUCCESS = 'email_verification_success';
    public const EVENT_EMAIL_VERIFICATION_FAILED = 'email_verification_failed';
    public const EVENT_RECOVERY_CODE_USED = 'recovery_code_used';
    public const EVENT_RECOVERY_CODES_REGENERATED = 'recovery_codes_regenerated';
    public const EVENT_DEVICE_TRUSTED = 'device_trusted';
    public const EVENT_DEVICE_REVOKED = 'device_revoked';
    public const EVENT_ALL_DEVICES_REVOKED = 'all_devices_revoked';
    public const EVENT_PASSKEY_REGISTERED = 'passkey_registered';
    public const EVENT_PASSKEY_DELETED = 'passkey_deleted';
    public const EVENT_PASSKEY_LOGIN_SUCCESS = 'passkey_login_success';
    public const EVENT_PASSKEY_LOGIN_FAILED = 'passkey_login_failed';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 50)]
    private string $eventType;

    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $userAgent = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $metadata = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): self
    {
        $this->user = $user;
        return $this;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    public function setEventType(string $eventType): self
    {
        $this->eventType = $eventType;
        return $this;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): self
    {
        $this->ipAddress = $ipAddress;
        return $this;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function setUserAgent(?string $userAgent): self
    {
        $this->userAgent = $userAgent;
        return $this;
    }

    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    public function setMetadata(?array $metadata): self
    {
        $this->metadata = $metadata;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
