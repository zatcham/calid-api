<?php

declare(strict_types=1);

namespace App\Shared\Realtime;

use Psr\Log\LoggerInterface;

/**
 * Redis pub/sub implementation of the realtime hub.
 */
class RedisRealtimeHub implements RealtimeHubInterface
{
    private const CHANNEL_PREFIX = 'realtime:';
    private const MESSAGE_TTL = 300; // 5 minutes

    public function __construct(
        private readonly \Redis $redis,
        private readonly LoggerInterface $logger,
    ) {}

    public function publish(string $channel, RealtimeMessage $message): void
    {
        $prefixedChannel = self::CHANNEL_PREFIX . $channel;
        $payload = json_encode($message, JSON_THROW_ON_ERROR);

        // Publish to Redis pub/sub
        $this->redis->publish($prefixedChannel, $payload);

        // Also store in a list for late-joining subscribers
        $listKey = $prefixedChannel . ':messages';
        $this->redis->rPush($listKey, $payload);
        $this->redis->lTrim($listKey, -100, -1); // Keep last 100 messages
        $this->redis->expire($listKey, self::MESSAGE_TTL);

        $this->logger->debug('Published realtime message', [
            'channel' => $channel,
            'event' => $message->event,
            'id' => $message->id,
        ]);
    }

    public function subscribe(string $channel): \Generator
    {
        $prefixedChannel = self::CHANNEL_PREFIX . $channel;

        // Create a new Redis connection for subscription
        $subscriber = new \Redis();
        $subscriber->connect(
            $this->redis->getHost() ?: 'localhost',
            $this->redis->getPort() ?: 6379
        );

        $subscriber->subscribe([$prefixedChannel], function (\Redis $redis, string $chan, string $msg): void {
            // This callback is invoked for each message
            // We'll use a different approach with psubscribe for the generator
        });

        // Alternative: use blocking pop for polling
        while (true) {
            $result = $subscriber->blPop([$prefixedChannel . ':queue'], 1);
            if ($result !== false && isset($result[1])) {
                $data = json_decode($result[1], true);
                if ($data !== null) {
                    yield new RealtimeMessage(
                        $data['event'] ?? 'unknown',
                        $data['data'] ?? [],
                        $data['id'] ?? null,
                        $data['retry'] ?? null,
                    );
                }
            }
        }
    }

    public function getSubscriberCount(string $channel): int
    {
        $prefixedChannel = self::CHANNEL_PREFIX . $channel;
        $result = $this->redis->pubsub('numsub', [$prefixedChannel]);

        return (int) ($result[$prefixedChannel] ?? 0);
    }

    public function getMessages(string $channel, ?string $lastMessageId = null): array
    {
        $listKey = self::CHANNEL_PREFIX . $channel . ':messages';
        $messages = [];

        $rawMessages = $this->redis->lRange($listKey, 0, -1);
        $foundLast = $lastMessageId === null;

        foreach ($rawMessages as $raw) {
            $data = json_decode($raw, true);
            if ($data === null) {
                continue;
            }

            // Skip until we find the last seen message
            if (!$foundLast) {
                if (($data['id'] ?? null) === $lastMessageId) {
                    $foundLast = true;
                }
                continue;
            }

            $messages[] = new RealtimeMessage(
                $data['event'] ?? 'unknown',
                $data['data'] ?? [],
                $data['id'] ?? null,
                $data['retry'] ?? null,
            );
        }

        return $messages;
    }
}
