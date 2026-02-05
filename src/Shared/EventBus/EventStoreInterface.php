<?php

declare(strict_types=1);

namespace App\Shared\EventBus;

interface EventStoreInterface
{
    public function store(Event $event): void;

    /**
     * @return Event[]
     */
    public function getEvents(string $aggregateId, ?string $eventType = null): array;

    /**
     * @return Event[]
     */
    public function getEventsSince(\DateTimeInterface $since): array;

    public function markProcessed(string $eventId): void;

    public function markFailed(string $eventId, string $error): void;
}
