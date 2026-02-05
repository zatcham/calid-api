<?php

declare(strict_types=1);

namespace App\Shared\Realtime;

/**
 * Interface for realtime message hub implementations.
 */
interface RealtimeHubInterface
{
    /**
     * Publish a message to a channel.
     */
    public function publish(string $channel, RealtimeMessage $message): void;

    /**
     * Subscribe to a channel and yield messages.
     * 
     * @return \Generator<RealtimeMessage>
     */
    public function subscribe(string $channel): \Generator;

    /**
     * Get the number of active subscribers for a channel.
     */
    public function getSubscriberCount(string $channel): int;

    /**
     * Get pending messages for a channel (poll-based).
     * 
     * @return array<RealtimeMessage>
     */
    public function getMessages(string $channel, ?string $lastMessageId = null): array;
}
