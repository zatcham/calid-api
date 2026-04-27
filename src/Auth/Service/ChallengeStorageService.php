<?php

declare(strict_types=1);

namespace App\Auth\Service;

use Psr\Cache\CacheItemPoolInterface;

/**
 * Cache-based challenge storage for WebAuthn/Passkey operations.
 * Replaces session storage for stateless API compatibility.
 */
class ChallengeStorageService
{
    private const CHALLENGE_TTL = 300; // 5 minutes
    private const PREFIX_REGISTRATION = 'webauthn_reg_';
    private const PREFIX_AUTHENTICATION = 'webauthn_auth_';
    private const PREFIX_2FA = '2fa_challenge_';

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
    ) {}

    public function storeRegistrationChallenge(int $userId, string $challenge): string
    {
        $token = $this->generateToken();
        $key = self::PREFIX_REGISTRATION . $token;

        $item = $this->cache->getItem($key);
        $item->set([
            'user_id' => $userId,
            'challenge' => $challenge,
            'created_at' => time(),
        ]);
        $item->expiresAfter(self::CHALLENGE_TTL);
        $this->cache->save($item);

        return $token;
    }

    public function getRegistrationChallenge(string $token): ?array
    {
        $key = self::PREFIX_REGISTRATION . $token;
        $item = $this->cache->getItem($key);

        if (!$item->isHit()) {
            return null;
        }

        $data = $item->get();
        
        // Delete after retrieval (one-time use)
        $this->cache->deleteItem($key);

        return $data;
    }

    public function storeAuthenticationChallenge(string $challenge, ?string $email = null): string
    {
        $token = $this->generateToken();
        $key = self::PREFIX_AUTHENTICATION . $token;

        $item = $this->cache->getItem($key);
        $item->set([
            'email' => $email,
            'challenge' => $challenge,
            'created_at' => time(),
        ]);
        $item->expiresAfter(self::CHALLENGE_TTL);
        $this->cache->save($item);

        return $token;
    }

    public function getAuthenticationChallenge(string $token): ?array
    {
        $key = self::PREFIX_AUTHENTICATION . $token;
        $item = $this->cache->getItem($key);

        if (!$item->isHit()) {
            return null;
        }

        $data = $item->get();
        
        // Delete after retrieval (one-time use)
        $this->cache->deleteItem($key);

        return $data;
    }

    public function store2FAChallenge(int $userId): string
    {
        $token = $this->generateToken();
        $key = self::PREFIX_2FA . $token;

        $item = $this->cache->getItem($key);
        $item->set([
            'user_id' => $userId,
            'created_at' => time(),
        ]);
        $item->expiresAfter(self::CHALLENGE_TTL);
        $this->cache->save($item);

        return $token;
    }

    public function get2FAChallenge(string $token): ?array
    {
        $key = self::PREFIX_2FA . $token;
        $item = $this->cache->getItem($key);

        if (!$item->isHit()) {
            return null;
        }

        return $item->get();
    }

    public function delete2FAChallenge(string $token): void
    {
        $key = self::PREFIX_2FA . $token;
        $this->cache->deleteItem($key);
    }

    private function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}
