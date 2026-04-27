<?php

declare(strict_types=1);

namespace App\Shared\Entity;

use App\Shared\Repository\ApiRequestLogRepository;
use App\User\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ApiRequestLogRepository::class)]
#[ORM\Table(name: 'api_request_log')]
#[ORM\Index(columns: ['created_at'], name: 'idx_api_request_log_created_at')]
#[ORM\Index(columns: ['user_id'], name: 'idx_api_request_log_user_id')]
#[ORM\Index(columns: ['endpoint'], name: 'idx_api_request_log_endpoint')]
#[ORM\Index(columns: ['status_code'], name: 'idx_api_request_log_status_code')]
class ApiRequestLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    #[ORM\Column(length: 10)]
    private string $method;

    #[ORM\Column(length: 500)]
    private string $endpoint;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $statusCode;

    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $userAgent = null;

    #[ORM\Column(type: Types::INTEGER)]
    private int $responseTimeMs;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $requestSize = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $responseSize = null;

    #[ORM\Column(length: 36, nullable: true)]
    private ?string $requestId = null;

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

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;
        return $this;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function setMethod(string $method): static
    {
        $this->method = $method;
        return $this;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    public function setEndpoint(string $endpoint): static
    {
        $this->endpoint = substr($endpoint, 0, 500);
        return $this;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function setStatusCode(int $statusCode): static
    {
        $this->statusCode = $statusCode;
        return $this;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): static
    {
        $this->ipAddress = $ipAddress;
        return $this;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function setUserAgent(?string $userAgent): static
    {
        $this->userAgent = $userAgent ? substr($userAgent, 0, 500) : null;
        return $this;
    }

    public function getResponseTimeMs(): int
    {
        return $this->responseTimeMs;
    }

    public function setResponseTimeMs(int $responseTimeMs): static
    {
        $this->responseTimeMs = $responseTimeMs;
        return $this;
    }

    public function getRequestSize(): ?int
    {
        return $this->requestSize;
    }

    public function setRequestSize(?int $requestSize): static
    {
        $this->requestSize = $requestSize;
        return $this;
    }

    public function getResponseSize(): ?int
    {
        return $this->responseSize;
    }

    public function setResponseSize(?int $responseSize): static
    {
        $this->responseSize = $responseSize;
        return $this;
    }

    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    public function setRequestId(?string $requestId): static
    {
        $this->requestId = $requestId;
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
