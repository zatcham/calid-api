<?php

declare(strict_types=1);

namespace App\Shared\Realtime\Controller;

use App\Shared\Realtime\ChannelAuthorizer;
use App\Shared\Realtime\RealtimeHubInterface;
use App\Shared\Realtime\RealtimeMessage;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * SSE Controller for realtime channel subscriptions.
 * 
 * JavaScript client usage:
 * ```javascript
 * // Note: SSE doesn't support custom headers natively, use token query param for auth
 * const eventSource = new EventSource('/api/v1/realtime/subscribe?channels=sensors.123,user.456&token=jwt_token');
 * 
 * eventSource.addEventListener('sensor.update', (e) => {
 *     const data = JSON.parse(e.data);
 *     console.log('Sensor update:', data);
 * });
 * 
 * eventSource.addEventListener('alert.new', (e) => {
 *     const data = JSON.parse(e.data);
 *     console.log('New alert:', data);
 * });
 * 
 * eventSource.addEventListener('connected', (e) => {
 *     console.log('Connected to channels:', JSON.parse(e.data).channels);
 * });
 * 
 * eventSource.onerror = (e) => {
 *     console.error('SSE error:', e);
 * };
 * ```
 */
#[Route('/api/v1/realtime')]
class SseController extends AbstractController
{
    private const PING_INTERVAL = 30; // seconds
    private const POLL_INTERVAL = 100000; // microseconds (100ms)

    public function __construct(
        private readonly RealtimeHubInterface $hub,
        private readonly ChannelAuthorizer $authorizer,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * SSE endpoint for subscribing to channels.
     * 
     * GET /api/v1/realtime/subscribe?channels=sensors.123,alerts
     * 
     * For authentication, pass JWT token as query parameter since SSE doesn't support custom headers:
     * GET /api/v1/realtime/subscribe?channels=sensors.123&token=<jwt_token>
     */
    #[Route('/subscribe', name: 'api.v1.realtime.subscribe', methods: ['GET'])]
    public function subscribe(Request $request): StreamedResponse
    {
        $channelsParam = $request->query->get('channels', '');
        $channels = array_filter(array_map('trim', explode(',', $channelsParam)));
        $lastEventId = $request->headers->get('Last-Event-ID');
        $user = $this->getUser();

        if (empty($channels)) {
            throw $this->createNotFoundException('No channels specified');
        }

        // Validate all channels
        foreach ($channels as $channel) {
            if (!$this->authorizer->canSubscribe($channel, $user)) {
                throw $this->createAccessDeniedException("Cannot subscribe to channel: {$channel}");
            }
        }

        $this->logger->info('SSE subscription started', [
            'channels' => $channels,
            'user' => $user?->getUserIdentifier(),
        ]);

        $response = new StreamedResponse(function () use ($channels, $lastEventId): void {
            // Disable output buffering for streaming
            if (ob_get_level()) {
                ob_end_clean();
            }

            // Set headers for SSE (also set on response, but needed for nginx)
            header('Content-Type: text/event-stream');
            header('Cache-Control: no-cache');
            header('Connection: keep-alive');
            header('X-Accel-Buffering: no'); // Disable Nginx buffering

            // Send initial connection message
            $connectedMessage = new RealtimeMessage('connected', [
                'channels' => $channels,
                'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::RFC3339_EXTENDED),
            ]);
            echo $connectedMessage->toSseFormat();
            $this->flush();

            // Track last message IDs per channel
            $lastMessageIds = [];
            foreach ($channels as $channel) {
                $lastMessageIds[$channel] = $lastEventId;
            }

            $lastPing = time();

            // Keep connection alive and stream messages
            while (true) {
                // Check for new messages on each channel
                foreach ($channels as $channel) {
                    $messages = $this->hub->getMessages($channel, $lastMessageIds[$channel] ?? null);
                    
                    foreach ($messages as $message) {
                        echo $message->toSseFormat();
                        $this->flush();
                        $lastMessageIds[$channel] = $message->id;
                    }
                }

                // Send ping every N seconds to keep connection alive
                if (time() - $lastPing >= self::PING_INTERVAL) {
                    echo ": ping\n\n";
                    $this->flush();
                    $lastPing = time();
                }

                // Check if client disconnected
                if (connection_aborted()) {
                    $this->logger->debug('SSE client disconnected', ['channels' => $channels]);
                    break;
                }

                // Small delay to prevent tight loop
                usleep(self::POLL_INTERVAL);
            }
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache');
        $response->headers->set('Connection', 'keep-alive');
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }

    /**
     * Publish to a channel (internal/authenticated endpoint).
     * 
     * POST /api/v1/realtime/publish
     * {
     *     "channel": "sensors.123",
     *     "event": "sensor.update",
     *     "data": {"value": 25.5, "unit": "celsius"}
     * }
     */
    #[Route('/publish', name: 'api.v1.realtime.publish', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function publish(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);

        $channel = $data['channel'] ?? null;
        $event = $data['event'] ?? null;
        $eventData = $data['data'] ?? [];

        if (!$channel || !$event) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Missing required fields: channel, event',
            ], 400);
        }

        $message = new RealtimeMessage($event, $eventData);
        $this->hub->publish($channel, $message);

        $this->logger->info('Message published via API', [
            'channel' => $channel,
            'event' => $event,
            'id' => $message->id,
        ]);

        return new JsonResponse([
            'success' => true,
            'message_id' => $message->id,
        ]);
    }

    /**
     * Get channel information (available channels, patterns).
     */
    #[Route('/channels', name: 'api.v1.realtime.channels', methods: ['GET'])]
    public function channels(): JsonResponse
    {
        return new JsonResponse([
            'patterns' => $this->authorizer->getChannelPatterns(),
            'examples' => [
                'sensors.{sensorId}' => 'Subscribe to updates for a specific sensor',
                'user.{userId}' => 'Subscribe to user-specific notifications',
                'alerts' => 'Subscribe to alert notifications',
            ],
        ]);
    }

    /**
     * Flush output buffers.
     */
    private function flush(): void
    {
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }
}
