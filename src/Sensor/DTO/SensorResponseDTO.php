<?php

declare(strict_types=1);

namespace App\Sensor\DTO;

use App\Sensor\Entity\Sensor;

class SensorResponseDTO
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $location,
        public readonly string $status,
        public readonly string $uniqueId,
        public readonly array $dataTypes,
        public readonly ?string $lastSeen,
        public readonly string $apiKey,
        public readonly array $tags
    ) {
    }

    public static function createFromEntity(Sensor $sensor, ?string $lastSeen): self
    {
        $tags = array_map(
            static fn($tag) => [
                'name' => $tag->getName(),
                'unique_id' => $tag->getUniqueId(),
                'created_at' => $tag->getCreatedAt()->format('Y-m-d H:i:s')
            ],
            $sensor->getTags()->toArray()
        );

        return new self(
            id: $sensor->getId(),
            name: $sensor->getName(),
            location: $sensor->getLocation(),
            status: $sensor->getStatus(),
            uniqueId: $sensor->getUniqueId(),
            dataTypes: $sensor->getDataTypes(),
            lastSeen: $lastSeen,
            apiKey: $sensor->getApiKey(),
            tags: $tags
        );
    }
}