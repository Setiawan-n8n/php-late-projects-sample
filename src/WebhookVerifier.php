<?php

declare(strict_types=1);

namespace App;

/**
 * Checks the HMAC-SHA256 signature on incoming webhook calls.
 *
 * The sender signs "<timestamp>.<raw body>" with the shared secret and sends
 *   X-Timestamp: 1767225600
 *   X-Signature: sha256=<hex digest>
 * Old timestamps are rejected so a captured request cannot be replayed later.
 */
final class WebhookVerifier
{
    public function __construct(
        private readonly string $secret,
        private readonly int $toleranceSeconds = 300,
    ) {
        if (strlen($secret) < 16) {
            throw new \InvalidArgumentException('Webhook secret must be at least 16 characters.');
        }
    }

    public function sign(string $body, int $timestamp): string
    {
        return 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $this->secret);
    }

    public function isValid(string $body, ?string $signature, ?string $timestamp, int $now): bool
    {
        if ($signature === null || $timestamp === null || !ctype_digit($timestamp)) {
            return false;
        }
        if (abs($now - (int) $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        // hash_equals compares in constant time, so the check leaks nothing through timing.
        return hash_equals($this->sign($body, (int) $timestamp), $signature);
    }
}
