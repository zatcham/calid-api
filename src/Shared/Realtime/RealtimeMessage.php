<?php

declare(strict_types=1);

namespace App\Shared\Realtime;

use Symfony\Component\Uid\Uuid;

/**
 * Message to broadcast via SSE channels.
 */
class RealtimeMessage implements \JsonSerializable
{
    public readonly string $id;

    public function __construct(
        public readonly string $event,
        public readonly array $data,
        ?string $id = null,
        public readonly ?int $retry = null,
    ) {
        $this->id = $id ?? Uuid::v7()->toRfc4122();
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'data' => $this->data,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::RFC3339_EXTENDED),
        ];
    }

    /**
     * Format message for SSE output.
     */
    public function toSseFormat(): string
    {
        $output = "id: {$this->id}\n";
        $output .= "event: {$this->event}\n";
        $output .= 'data: ' . json_encode($this->data, JSON_THROW_ON_ERROR) . "\n";

        if ($this->retry !== null) {
            $output .= "retry: {$this->retry}\n";
        }

        $output .= "\n";

        return $output;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->event;
    }

    public function getPayload(): array
    {
        return $this->data;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return new \DateTimeImmutable();
    }
}
