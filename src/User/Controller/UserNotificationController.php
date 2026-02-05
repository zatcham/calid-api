<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\Notification\Service\TelegramEnrollmentService;
use App\User\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use OpenApi\Attributes as OA;

/**
 * API controller for user notifications.
 * All endpoints require authentication.
 */
#[Route('/api/v1/user/notifications', name: 'api.user.notifications.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'User - Notifications', description: 'Endpoints for managing user notifications')]
class UserNotificationController extends AbstractController
{
    #[Route('', name: 'get', methods: ['GET'])]
    #[OA\Get(summary: 'Get user notifications')]
    public function getNotifications(NotificationRepository $repository): Response
    {
        $user = $this->getUser();

        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }

        $notifications = $repository->findForUser($user);
        $notificationsArray = array();

        foreach ($notifications as $notification) {
            $notificationArray = array();
            $notificationArray['id'] = $notification->getId();
            $notificationArray['message'] = $notification->getMessage();
            $notificationArray['created_at'] = $notification->getCreatedAt();
            $notificationArray['icon'] = $notification->getIcon();
            $notificationArray['is_read'] = $notification->isRead();
            $notificationArray['is_global'] = $notification->isGlobal();
            $notificationArray['severity'] = $notification->getSeverity();
            $notificationsArray[] = $notificationArray;
        }

        return new JsonResponse($notificationsArray, 200);
    }

    #[Route('/{id}/clear', name: 'delete', methods: ['POST'])]
    #[OA\Post(summary: 'Clear user notification')]
    public function clearNotification(int $id, NotificationRepository $notificationRepository, EntityManagerInterface $entityManager): JsonResponse
    {
        $notification = $notificationRepository->find($id);

        if (!$notification) {
            return new JsonResponse(['error' => 'Notification not found'], Response::HTTP_NOT_FOUND);
        }

        if ($notification->getUser() !== $this->getUser()) {
            return new JsonResponse(['error' => 'Not authorized'], Response::HTTP_FORBIDDEN);
        }

        $notification->setRead(true);
        $entityManager->persist($notification);
        $entityManager->flush();

        return new JsonResponse(['message' => 'Notification cleared successfully']);
    }

    #[Route('/telegram/enroll', name: 'enroll.telegram', methods: ['POST'])]
    #[OA\Post(summary: 'Enroll user in Telegram notifications')]
    public function notifyTelegramEnroll(EntityManagerInterface $entityManager, TelegramEnrollmentService $telegramEnrollmentService): JsonResponse
    {
        $user = $this->getUser();

        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }

        $link = $telegramEnrollmentService->enrollUser($user);

        return new JsonResponse(['message' => 'success', 'link' => $link], Response::HTTP_OK);
    }

}
