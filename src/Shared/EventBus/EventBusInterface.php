<?php

declare(strict_types=1);

namespace App\Shared\EventBus;

interface EventBusInterface
{
    public function dispatch(Event $event): void;

    public function dispatchAsync(Event $event): void;

    /**
     * @param Event[] $events
     */
    public function dispatchBatch(array $events): void;
}
