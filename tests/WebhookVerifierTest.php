<?php

declare(strict_types=1);

namespace Tests;

use App\WebhookVerifier;
use PHPUnit\Framework\TestCase;

final class WebhookVerifierTest extends TestCase
{
    private const SECRET = 'test-secret-0123456789';
    private const NOW = 1800000000;

    public function testAcceptsCorrectSignature(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);
        $body = '{"event_id":"evt_1"}';

        self::assertTrue($verifier->isValid($body, $verifier->sign($body, self::NOW), (string) self::NOW, self::NOW));
    }

    public function testRejectsChangedBody(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);
        $signature = $verifier->sign('{"done_hours":2}', self::NOW);

        self::assertFalse($verifier->isValid('{"done_hours":20}', $signature, (string) self::NOW, self::NOW));
    }

    public function testRejectsSignatureMadeWithAnotherSecret(): void
    {
        $body = '{"event_id":"evt_1"}';
        $signature = (new WebhookVerifier('another-secret-0123456789'))->sign($body, self::NOW);

        self::assertFalse((new WebhookVerifier(self::SECRET))->isValid($body, $signature, (string) self::NOW, self::NOW));
    }

    public function testRejectsOldTimestampToStopReplays(): void
    {
        $verifier = new WebhookVerifier(self::SECRET, 300);
        $old = self::NOW - 301;
        $body = '{}';

        self::assertFalse($verifier->isValid($body, $verifier->sign($body, $old), (string) $old, self::NOW));
    }

    public function testRejectsMissingOrMalformedHeaders(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);

        self::assertFalse($verifier->isValid('{}', null, (string) self::NOW, self::NOW));
        self::assertFalse($verifier->isValid('{}', 'sha256=abc', null, self::NOW));
        self::assertFalse($verifier->isValid('{}', 'sha256=abc', 'yesterday', self::NOW));
    }
}
