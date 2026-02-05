<?php

declare(strict_types=1);

namespace App\Shared\EventBus;

use Symfony\Component\Uid\Uuid;

abstract class Event implements \JsonSerializable
{
    public readonly string $eventId;
    public readonly \DateTimeImmutable $occurredAt;
    public readonly int $version;

    public function __construct()
    {
        $this->eventId = Uuid::v7()->toRfc4122();
        $this->occurredAt = new \DateTimeImmutable();
        $this->version = 1;
    }

    abstract public function getEventName(): string;

    public function jsonSerialize(): array
    {
        return [
            'event_id' => $this->eventId,
            'event_name' => $this->getEventName(),
            'occurred_at' => $this->occurredAt->format(\DateTimeInterface::RFC3339_EXTENDED),
            'version' => $this->version,
            'payload' => $this->getPayload(),
        ];
    }

    abstract protected function getPayload(): array;
}
