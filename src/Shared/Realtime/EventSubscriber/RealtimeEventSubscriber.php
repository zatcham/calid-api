<?php

declare(strict_types=1);

namespace App\Shared\Realtime\EventSubscriber;

use App\Alerts\Entity\SensorAlert;
use App\Shared\Realtime\Service\RealtimePublisher;
use App\User\Entity\Notification;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Events;

/**
 * Automatically publishes realtime events when entities are persisted.
 */
#[AsDoctrineListener(event: Events::postPersist)]
class RealtimeEventSubscriber
{
    public function __construct(
        private readonly RealtimePublisher $publisher,
    ) {}

    public function postPersist(PostPersistEventArgs $args): void
    {
        $entity = $args->getObject();

        if ($entity instanceof SensorAlert) {
            $this->handleSensorAlert($entity);
        } elseif ($entity instanceof Notification) {
            $this->handleNotification($entity);
        }
    }

    private function handleSensorAlert(SensorAlert $alert): void
    {
        $this->publisher->publishAlert($alert);
    }

    private function handleNotification(Notification $notification): void
    {
        $user = $notification->getUser();
        if ($user !== null) {
            $this->publisher->publishNotification($user, $notification);
        }
    }
}
