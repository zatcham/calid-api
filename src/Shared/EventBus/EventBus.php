<?php

declare(strict_types=1);

namespace App\Shared\EventBus;

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

class EventBus implements EventBusInterface
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly LoggerInterface $logger,
        private readonly ?EventStoreInterface $eventStore = null,
    ) {}

    public function dispatch(Event $event): void
    {
        $this->logger->info('Dispatching event', [
            'event_id' => $event->eventId,
            'event_name' => $event->getEventName(),
        ]);

        $this->eventStore?->store($event);
        $this->messageBus->dispatch($event);
    }

    public function dispatchAsync(Event $event): void
    {
        $this->logger->info('Dispatching async event', [
            'event_id' => $event->eventId,
            'event_name' => $event->getEventName(),
        ]);

        $this->eventStore?->store($event);
        $this->messageBus->dispatch($event, [new TransportNamesStamp(['async'])]);
    }

    public function dispatchBatch(array $events): void
    {
        foreach ($events as $event) {
            $this->dispatch($event);
        }
    }
}
