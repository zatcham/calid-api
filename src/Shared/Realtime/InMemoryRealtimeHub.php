<?php

declare(strict_types=1);

namespace App\Shared\Realtime;

/**
 * In-memory implementation of the realtime hub for dev/testing.
 * Uses poll-based message retrieval.
 */
class InMemoryRealtimeHub implements RealtimeHubInterface
{
    private const MAX_MESSAGES_PER_CHANNEL = 100;

    /** @var array<string, array<RealtimeMessage>> */
    private array $messages = [];

    /** @var array<string, int> */
    private array $subscribers = [];

    public function publish(string $channel, RealtimeMessage $message): void
    {
        if (!isset($this->messages[$channel])) {
            $this->messages[$channel] = [];
        }

        $this->messages[$channel][] = $message;

        // Keep only the last N messages
        if (count($this->messages[$channel]) > self::MAX_MESSAGES_PER_CHANNEL) {
            $this->messages[$channel] = array_slice(
                $this->messages[$channel],
                -self::MAX_MESSAGES_PER_CHANNEL
            );
        }
    }

    public function subscribe(string $channel): \Generator
    {
        $this->subscribers[$channel] = ($this->subscribers[$channel] ?? 0) + 1;

        try {
            $lastIndex = 0;
            while (true) {
                $messages = $this->messages[$channel] ?? [];
                
                for ($i = $lastIndex; $i < count($messages); $i++) {
                    yield $messages[$i];
                    $lastIndex = $i + 1;
                }

                // Sleep to prevent tight loop (will be broken by connection close)
                usleep(100000); // 100ms
            }
        } finally {
            $this->subscribers[$channel] = max(0, ($this->subscribers[$channel] ?? 1) - 1);
        }
    }

    public function getSubscriberCount(string $channel): int
    {
        return $this->subscribers[$channel] ?? 0;
    }

    public function getMessages(string $channel, ?string $lastMessageId = null): array
    {
        $messages = $this->messages[$channel] ?? [];

        if ($lastMessageId === null) {
            return $messages;
        }

        $foundLast = false;
        $result = [];

        foreach ($messages as $message) {
            if ($foundLast) {
                $result[] = $message;
            } elseif ($message->id === $lastMessageId) {
                $foundLast = true;
            }
        }

        return $result;
    }

    /**
     * Clear all messages (useful for testing).
     */
    public function clear(): void
    {
        $this->messages = [];
    }

    /**
     * Clear messages for a specific channel.
     */
    public function clearChannel(string $channel): void
    {
        unset($this->messages[$channel]);
    }
}
