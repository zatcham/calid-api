<?php

declare(strict_types=1);

namespace App\Shared\Realtime;

use App\Sensor\Entity\Sensor;
use App\Sensor\Repository\SensorRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Authorizes users to subscribe to realtime channels.
 */
class ChannelAuthorizer
{
    /** @var array<string, string> */
    private const CHANNEL_PATTERNS = [
        'sensors.{sensorId}' => 'sensor',
        'user.{userId}' => 'user',
        'alerts' => 'alerts',
        'notifications' => 'notifications',
    ];

    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $em,
        private readonly SensorRepository $sensorRepository,
    ) {}

    /**
     * Check if user can subscribe to channel.
     * Parses channel pattern: 'sensors.123' against 'sensors.{sensorId}'
     */
    public function canSubscribe(string $channel, ?UserInterface $user): bool
    {
        // Global channels that don't require auth
        if ($channel === 'public') {
            return true;
        }

        // Most channels require authentication
        if ($user === null) {
            return false;
        }

        // Parse channel to determine type and parameters
        foreach (self::CHANNEL_PATTERNS as $pattern => $type) {
            $params = $this->parseChannel($channel, $pattern);
            if ($params !== null) {
                return $this->authorizeByType($type, $params, $user);
            }
        }

        // Unknown channel pattern - deny by default
        return false;
    }

    /**
     * Extract parameters from channel: 'sensors.123' -> ['sensorId' => '123']
     * 
     * @return array<string, string>|null Returns null if pattern doesn't match
     */
    public function parseChannel(string $channel, string $pattern): ?array
    {
        // Convert pattern to regex: 'sensors.{sensorId}' -> '/^sensors\.(?P<sensorId>[^.]+)$/'
        $regex = $this->patternToRegex($pattern);
        
        if (preg_match($regex, $channel, $matches)) {
            return array_filter($matches, fn ($key) => is_string($key), ARRAY_FILTER_USE_KEY);
        }

        return null;
    }

    /**
     * Get all channel patterns for documentation.
     * 
     * @return array<string, string>
     */
    public function getChannelPatterns(): array
    {
        return self::CHANNEL_PATTERNS;
    }

    /**
     * Convert channel pattern to regex.
     */
    private function patternToRegex(string $pattern): string
    {
        $escaped = preg_quote($pattern, '/');
        $regex = preg_replace('/\\\{(\w+)\\\}/', '(?P<$1>[^.]+)', $escaped);
        
        return '/^' . $regex . '$/';
    }

    /**
     * Authorize by channel type.
     * 
     * @param array<string, string> $params
     */
    private function authorizeByType(string $type, array $params, UserInterface $user): bool
    {
        return match ($type) {
            'sensor' => $this->authorizeSensorChannel($params, $user),
            'user' => $this->authorizeUserChannel($params, $user),
            'alerts', 'notifications' => true, // User is authenticated, can see their own
            default => false,
        };
    }

    /**
     * Authorize sensor channel subscription.
     * 
     * @param array<string, string> $params
     */
    private function authorizeSensorChannel(array $params, UserInterface $user): bool
    {
        $sensorId = $params['sensorId'] ?? null;
        if ($sensorId === null) {
            return false;
        }

        $sensor = $this->sensorRepository->find($sensorId);
        if ($sensor === null) {
            return false;
        }

        // Owner can always subscribe
        if ($sensor->getUser()?->getUserIdentifier() === $user->getUserIdentifier()) {
            return true;
        }

        // Public sensors can be subscribed to
        if ($sensor->isPublic()) {
            return true;
        }

        // Check for shared access
        foreach ($sensor->getAccessPermissions() as $access) {
            if ($access->getUser()?->getUserIdentifier() === $user->getUserIdentifier()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Authorize user channel subscription.
     * 
     * @param array<string, string> $params
     */
    private function authorizeUserChannel(array $params, UserInterface $user): bool
    {
        $userId = $params['userId'] ?? null;
        if ($userId === null) {
            return false;
        }

        // Users can only subscribe to their own channel
        // Note: This assumes user ID is the same as the identifier. Adjust if using different ID types.
        return $user->getUserIdentifier() === $userId 
            || (method_exists($user, 'getId') && (string) $user->getId() === $userId);
    }
}
