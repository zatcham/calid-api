<?php

declare(strict_types=1);

namespace App\Shared\Controller;

use App\Sensor\Repository\SensorRepository;
use App\Shared\Realtime\ChannelAuthorizer;
use App\Shared\Realtime\RealtimeHubInterface;
use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\User;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/realtime', name: 'api.v1.realtime.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Realtime', description: 'Real-time data streaming')]
class RealtimeController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly RealtimeHubInterface $realtimeHub,
        private readonly ChannelAuthorizer $authorizer,
        private readonly SensorRepository $sensorRepository,
    ) {}

    #[Route('/subscribe', name: 'subscribe', methods: ['GET'])]
    #[OA\Get(
        summary: 'Subscribe to real-time updates',
        description: 'Server-Sent Events stream for real-time sensor data and alerts'
    )]
    #[OA\Parameter(name: 'channels', in: 'query', required: true, schema: new OA\Schema(type: 'string', description: 'Comma-separated channel names'))]
    #[OA\Response(response: 200, description: 'SSE stream')]
    public function subscribe(Request $request, #[CurrentUser] User $user): StreamedResponse
    {
        $channelsParam = $request->query->get('channels', '');
        $channels = array_filter(array_map('trim', explode(',', $channelsParam)));

        if (empty($channels)) {
            return new StreamedResponse(function () {
                echo "event: error\n";
                echo "data: " . json_encode(['error' => 'No channels specified']) . "\n\n";
            }, 400, [
                'Content-Type' => 'text/event-stream',
                'Cache-Control' => 'no-cache',
                'Connection' => 'keep-alive',
            ]);
        }

        // Authorize channels
        $authorizedChannels = [];
        foreach ($channels as $channel) {
            if ($this->authorizer->canAccess($user, $channel)) {
                $authorizedChannels[] = $channel;
            }
        }

        if (empty($authorizedChannels)) {
            return new StreamedResponse(function () {
                echo "event: error\n";
                echo "data: " . json_encode(['error' => 'Not authorized for any of the requested channels']) . "\n\n";
            }, 403, [
                'Content-Type' => 'text/event-stream',
                'Cache-Control' => 'no-cache',
                'Connection' => 'keep-alive',
            ]);
        }

        $response = new StreamedResponse(function () use ($authorizedChannels, $user) {
            // Send initial connection message
            echo "event: connected\n";
            echo "data: " . json_encode([
                'channels' => $authorizedChannels,
                'user_id' => $user->getId(),
                'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            ]) . "\n\n";
            ob_flush();
            flush();

            $lastMessageIds = [];
            $lastHeartbeat = time();

            // Keep connection open and poll for messages
            while (true) {
                // Check for new messages on each channel
                foreach ($authorizedChannels as $channel) {
                    $lastId = $lastMessageIds[$channel] ?? null;
                    $messages = $this->realtimeHub->getMessages($channel, $lastId);

                    foreach ($messages as $message) {
                        echo "event: {$message->getType()}\n";
                        echo "id: {$message->getId()}\n";
                        echo "data: " . json_encode([
                            'channel' => $channel,
                            'payload' => $message->getPayload(),
                            'timestamp' => $message->getCreatedAt()->format(\DateTimeInterface::ATOM),
                        ]) . "\n\n";
                        $lastMessageIds[$channel] = $message->getId();
                    }
                }

                ob_flush();
                flush();

                // Send heartbeat every 30 seconds
                if (time() - $lastHeartbeat >= 30) {
                    echo "event: heartbeat\n";
                    echo "data: " . json_encode(['timestamp' => time()]) . "\n\n";
                    ob_flush();
                    flush();
                    $lastHeartbeat = time();
                }

                // Check if client disconnected
                if (connection_aborted()) {
                    break;
                }

                // Small sleep to prevent CPU spinning
                usleep(100000); // 100ms
            }
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache');
        $response->headers->set('Connection', 'keep-alive');
        $response->headers->set('X-Accel-Buffering', 'no'); // For nginx

        return $response;
    }

    #[Route('/channels', name: 'channels', methods: ['GET'])]
    #[OA\Get(summary: 'Get available channels', description: 'Returns channels the user can subscribe to')]
    public function getChannels(#[CurrentUser] User $user): JsonResponse
    {
        $channels = [];

        // Add user-specific channels
        $channels[] = [
            'name' => "user.{$user->getId()}",
            'type' => 'user',
            'description' => 'Personal notifications and alerts',
        ];

        // Add sensor channels
        $sensors = $this->sensorRepository->findBy(['user' => $user]);
        foreach ($sensors as $sensor) {
            $channels[] = [
                'name' => "sensor.{$sensor->getUniqueId()}",
                'type' => 'sensor',
                'description' => "Real-time data for sensor: {$sensor->getName()}",
                'sensor_id' => $sensor->getId(),
            ];
        }

        // Add device channels (via sensors)
        $deviceIds = [];
        foreach ($sensors as $sensor) {
            $device = $sensor->getDevice();
            if ($device && !in_array($device->getId(), $deviceIds, true)) {
                $deviceIds[] = $device->getId();
                $channels[] = [
                    'name' => "device.{$device->getMqttClientId()}",
                    'type' => 'device',
                    'description' => "Device status updates: {$device->getName()}",
                    'device_id' => $device->getId(),
                ];
            }
        }

        return $this->successResponse(['channels' => $channels]);
    }

    #[Route('/poll', name: 'poll', methods: ['GET'])]
    #[OA\Get(summary: 'Poll for updates', description: 'Long-poll for updates on specified channels')]
    #[OA\Parameter(name: 'channels', in: 'query', required: true)]
    #[OA\Parameter(name: 'last_ids', in: 'query', description: 'JSON object mapping channel to last message ID')]
    public function poll(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $channelsParam = $request->query->get('channels', '');
        $channels = array_filter(array_map('trim', explode(',', $channelsParam)));

        if (empty($channels)) {
            return $this->errorResponse(ApiErrorCode::INVALID_INPUT, 'No channels specified');
        }

        $lastIdsJson = $request->query->get('last_ids', '{}');
        $lastIds = json_decode($lastIdsJson, true) ?: [];

        $results = [];
        foreach ($channels as $channel) {
            if (!$this->authorizer->canAccess($user, $channel)) {
                continue;
            }

            $lastId = $lastIds[$channel] ?? null;
            $messages = $this->realtimeHub->getMessages($channel, $lastId);

            foreach ($messages as $message) {
                $results[] = [
                    'channel' => $channel,
                    'id' => $message->getId(),
                    'type' => $message->getType(),
                    'payload' => $message->getPayload(),
                    'timestamp' => $message->getCreatedAt()->format(\DateTimeInterface::ATOM),
                ];
            }
        }

        return $this->successResponse([
            'messages' => $results,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ]);
    }
}
