<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\Alerts\Entity\SensorAlert;
use App\User\Entity\Notification;
use App\User\Entity\User;
use App\User\Repository\NotificationRepository;
use App\User\Repository\UserRepository;
use App\User\Repository\UserSettingsRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class NotificationService {
    private EntityManagerInterface $entityManager;
    private NotificationRepository $notificationRepository;
    private UserRepository $userRepository;
    private UserSettingsRepository $userSettingsRepository;
    private MailerInterface $mailer;

    public function __construct(EntityManagerInterface $entityManager, MailerInterface $mailer, NotificationRepository $notificationRepository, UserRepository $userRepository)
    {
        $this->entityManager = $entityManager;
        $this->notificationRepository = $notificationRepository;
        $this->userRepository = $userRepository;
        $this->mailer = $mailer;
    }

    public function createAlertNotification(User $user, SensorAlert $alert, string $icon = 'fa fa-exclamation-circle', string $severity = 'warning', bool $isGlobal = false): void
    {
        // Front-end Notification
        $notification = new \App\User\Entity\Notification();
        $notification->setMessage($alert->getMessage());
        $notification->setCreatedAt(new \DateTimeImmutable());
        $notification->setIcon($icon);
        $notification->setRead(false);
        $notification->setGlobal($isGlobal);
        $notification->setSeverity($severity);
        $notification->setUser($user);

        $this->em->persist($notification);
        $this->em->flush();

        // Send notifications based on user preferences
        $this->sendBasedOnPreference($user, $notification);
    }

    private function sendBasedOnPreference(User $user, Notification $notification) {
        $settings = $this->userSettingsRepository->findOneBy(['user' => $user]);
        if ($settings) {
            if ($settings->isNotifyByEmail()) {
                $this->sendEmailNotification($user, $notification);
            }
            if ($settings->isNotifyBySms()) {
                $this->sendSmsNotification($user, $notification);
            }
            if ($settings->isNotifyByPush()) {
                $this->sendPushNotification($user, $notification);
            }
        }
    }

    public function getNotificationsForUser(User $user): array
    {
        return $this->notificationRepository->findBy(['user' => $user]);
    }

    public function markNotificationAsRead(Notification $notification): void
    {
        $notification->setRead(true);
        $this->entityManager->persist($notification);
        $this->entityManager->flush();
    }

    private function sendEmailNotification(User $user, Notification $notification): void
    {
        $email = (new Email())
            ->from('calid@zm-it.co.uk')
            ->to($user->getEmail())
            ->subject('New Alert Notification')
            ->text($notification->getMessage());

        $this->mailer->send($email);
    }

    private function sendSmsNotification(User $user, Notification $notification): void
    {
        // Implement SMS notification logic here
    }

    private function sendPushNotification(User $user, Notification $notification): void
    {
        // Implement push notification logic here
    }


}