<?php

declare(strict_types=1);

namespace App\Shared\EventBus\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'event_store')]
#[ORM\Index(columns: ['event_name', 'occurred_at'], name: 'idx_event_name_occurred')]
#[ORM\Index(columns: ['aggregate_id'], name: 'idx_aggregate_id')]
#[ORM\Index(columns: ['processed_at'], name: 'idx_processed_at')]
class StoredEvent
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(length: 255)]
    private string $eventName;

    #[ORM\Column(type: 'json')]
    private array $payload;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $occurredAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $error = null;

    #[ORM\Column(type: 'integer')]
    private int $retryCount = 0;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $aggregateId = null;

    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    public function __construct(
        string $id,
        string $eventName,
        array $payload,
        \DateTimeImmutable $occurredAt,
        int $version = 1,
        ?string $aggregateId = null,
    ) {
        $this->id = $id;
        $this->eventName = $eventName;
        $this->payload = $payload;
        $this->occurredAt = $occurredAt;
        $this->version = $version;
        $this->aggregateId = $aggregateId;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getEventName(): string
    {
        return $this->eventName;
    }

    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getProcessedAt(): ?\DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function markProcessed(): void
    {
        $this->processedAt = new \DateTimeImmutable();
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function markFailed(string $error): void
    {
        $this->error = $error;
        $this->retryCount++;
    }

    public function getRetryCount(): int
    {
        return $this->retryCount;
    }

    public function getAggregateId(): ?string
    {
        return $this->aggregateId;
    }

    public function getVersion(): int
    {
        return $this->version;
    }
}
