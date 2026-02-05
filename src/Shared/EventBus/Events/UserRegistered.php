<?php

declare(strict_types=1);

namespace App\Shared\EventBus\Events;

use App\Shared\EventBus\Event;

class UserRegistered extends Event
{
    public function __construct(
        public readonly int $userId,
        public readonly string $email,
    ) {
        parent::__construct();
    }

    public function getEventName(): string
    {
        return 'user.registered';
    }

    protected function getPayload(): array
    {
        return [
            'user_id' => $this->userId,
            'email' => $this->email,
        ];
    }

    public function getAggregateId(): string
    {
        return 'user_' . $this->userId;
    }
}
