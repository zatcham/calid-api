<?php

declare(strict_types=1);

namespace App\Notification\Controller;

use App\Notification\Service\TelegramNotificationService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Notifier\Bridge\Telegram\TelegramOptions;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;

/**
 * Webhook controller for Telegram bot integration.
 * PUBLIC ENDPOINT: Receives webhook callbacks from Telegram.
 * Security is handled by secret token validation in the request.
 */
#[OA\Tag(name: 'Webhooks', description: 'Endpoints for handling webhook callbacks from external services')]
class TelegramWebhookController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly string $telegramBotToken,
        private readonly TelegramNotificationService $telegramNotificationService,
        private readonly ChatterInterface $chatter,
        private readonly string $telegramWebhookSecret,
    ) {
    }

    /**
     * PUBLIC ENDPOINT: Handles incoming Telegram webhook callbacks.
     * Security is validated via X-Telegram-Bot-Api-Secret-Token header.
     */
    #[Route('/api/v1/webhook/telegram', name: 'api.webhook.telegram', methods: ['POST'])]
    #[OA\Post(description: 'Endpoint for Telegram bot webhook callbacks')]
    public function handleWebhook(Request $request): JsonResponse
    {
        // Handle incoming webhook
        if ($request->headers->get('X-Telegram-Bot-Api-Secret-Token') !== $this->telegramWebhookSecret) {
            return new JsonResponse(['error' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['message']['text']) && str_starts_with($data['message']['text'], '/start')) {
            $this->handleStart($data);
        }

        return new JsonResponse(['status' => 'ok'], Response::HTTP_OK);
    }

    private function handleStart(array $data): void
    {
        $chatId = $data['message']['chat']['id'];
        $code = substr($data['message']['text'], 7);

        $user = $this->entityManager->getRepository(User::class)->findOneBy(['telegramEnrollmentCode' => $code]);

        if (!$user) {
            $this->sendTelegramMessage($chatId, 'Invalid or expired enrollment code');
            return;
        }

        $user->setTelegramChatId($chatId);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->sendTelegramMessage($chatId, 'You have been successfully enrolled');
    }

    private function sendTelegramMessage(int $chatId, string $message): void
    {
        // Inject ChatterInterface as a service
        $chatMessage = new ChatMessage($message);

        // Add Telegram-specific options
        $telegramOptions = (new TelegramOptions())
            ->chatId($chatId)
            ->parseMode('HTML');

        $chatMessage->options($telegramOptions);

        try {
            $this->chatter->send($chatMessage);
        } catch (\Symfony\Component\Notifier\Exception\TransportExceptionInterface $exception) {
            // Log or handle the exception as necessary
            throw new \RuntimeException('Failed to send Telegram message: ' . $exception->getMessage(), 0, $exception);
        }
    }

}