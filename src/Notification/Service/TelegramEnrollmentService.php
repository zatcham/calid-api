<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

class TelegramEnrollmentService
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly string $telegramBotUsername
    ) {
    }

    public function enrollUser(User $user): string
    {
        $code = Uuid::v4();

        $user->setTelegramEnrollmentCode($code);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return sprintf('https://t.me/%s?start=%s', $this->telegramBotUsername, $code);
    }
}