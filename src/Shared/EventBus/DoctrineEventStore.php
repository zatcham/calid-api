<?php

declare(strict_types=1);

namespace App\Shared\EventBus;

use App\Shared\EventBus\Entity\StoredEvent;
use Doctrine\ORM\EntityManagerInterface;

class DoctrineEventStore implements EventStoreInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function store(Event $event): void
    {
        $aggregateId = method_exists($event, 'getAggregateId')
            ? $event->getAggregateId()
            : null;

        $storedEvent = new StoredEvent(
            id: $event->eventId,
            eventName: $event->getEventName(),
            payload: $event->jsonSerialize(),
            occurredAt: $event->occurredAt,
            version: $event->version,
            aggregateId: $aggregateId,
        );

        $this->entityManager->persist($storedEvent);
        $this->entityManager->flush();
    }

    public function getEvents(string $aggregateId, ?string $eventType = null): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from(StoredEvent::class, 'e')
            ->where('e.aggregateId = :aggregateId')
            ->setParameter('aggregateId', $aggregateId)
            ->orderBy('e.occurredAt', 'ASC');

        if ($eventType !== null) {
            $qb->andWhere('e.eventName = :eventType')
                ->setParameter('eventType', $eventType);
        }

        return $qb->getQuery()->getResult();
    }

    public function getEventsSince(\DateTimeInterface $since): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from(StoredEvent::class, 'e')
            ->where('e.occurredAt >= :since')
            ->setParameter('since', $since)
            ->orderBy('e.occurredAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function markProcessed(string $eventId): void
    {
        $storedEvent = $this->entityManager->find(StoredEvent::class, $eventId);

        if ($storedEvent !== null) {
            $storedEvent->markProcessed();
            $this->entityManager->flush();
        }
    }

    public function markFailed(string $eventId, string $error): void
    {
        $storedEvent = $this->entityManager->find(StoredEvent::class, $eventId);

        if ($storedEvent !== null) {
            $storedEvent->markFailed($error);
            $this->entityManager->flush();
        }
    }

    public function getUnprocessedEvents(int $limit = 100): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from(StoredEvent::class, 'e')
            ->where('e.processedAt IS NULL')
            ->andWhere('e.error IS NULL')
            ->orderBy('e.occurredAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function getFailedEvents(int $maxRetries = 3): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from(StoredEvent::class, 'e')
            ->where('e.error IS NOT NULL')
            ->andWhere('e.retryCount < :maxRetries')
            ->setParameter('maxRetries', $maxRetries)
            ->orderBy('e.occurredAt', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
