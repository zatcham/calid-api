<?php

declare(strict_types=1);

namespace App\Shared\Webhook;

class WebhookSignatureVerifier
{
    public function __construct(private readonly int $toleranceSeconds = 300)
    {
    }

    /**
     * Verify HMAC signatures with a timestamp to prevent replay attacks.
     *
     * @param string $payload Raw request body
     * @param string $signatureHeader e.g. "t=timestamp,v1=hex"
     * @param string $secret Shared secret
     * @param string $algo Hash algo, default sha256
     */
    public function verify(string $payload, string $signatureHeader, string $secret, string $algo = 'sha256'): bool
    {
        [$timestamp, $signature] = $this->parseHeader($signatureHeader);
        if (!$timestamp || !$signature) {
            return false;
        }

        if (abs(time() - $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $signedPayload = sprintf('%d.%s', $timestamp, $payload);
        $expected = hash_hmac($algo, $signedPayload, $secret);
        return hash_equals($expected, $signature);
    }

    private function parseHeader(string $header): array
    {
        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', $part, 2), 2, null);
            $parts[trim($k)] = $v;
        }

        return [
            isset($parts['t']) ? (int)$parts['t'] : null,
            $parts['v1'] ?? null,
        ];
    }
}
