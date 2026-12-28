<?php

declare(strict_types=1);

namespace Tests;

use App\Api;
use App\LateProjectDetector;
use App\ProjectRepository;
use App\WebhookVerifier;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end through the router, the repository and the seed data.
 */
final class ApiTest extends TestCase
{
    private const SECRET = 'test-secret-0123456789';
    private const NOW = '2027-01-11 09:00:00';

    private PDO $db;
    private Api $api;
    private WebhookVerifier $verifier;

    protected function setUp(): void
    {
        $this->db = SqliteDatabase::withSeedData();
        $this->verifier = new WebhookVerifier(self::SECRET);
        $this->api = new Api(
            new ProjectRepository($this->db),
            new LateProjectDetector(8.0),
            $this->verifier,
            static fn (): DateTimeImmutable => new DateTimeImmutable(self::NOW),
        );
    }

    public function testLateEndpointListsLateAndAtRiskProjects(): void
    {
        $response = $this->api->handle('GET', '/api/projects/late', ['as_of' => '2027-01-11']);

        self::assertSame(200, $response->status);
        self::assertSame(
            [['MLD-2401', 'late'], ['MLD-2402', 'at_risk']],
            array_map(static fn (array $p) => [$p['code'], $p['status']], $response->body['projects']),
        );
    }

    public function testAllProjectsEndpointSkipsClosedProjects(): void
    {
        $response = $this->api->handle('GET', '/api/projects', ['as_of' => '2027-01-11']);

        self::assertSame(4, $response->body['count']);
        self::assertNotContains('DIE-2399', array_column($response->body['projects'], 'code'));
    }

    public function testRejectsBadDate(): void
    {
        self::assertSame(422, $this->api->handle('GET', '/api/projects/late', ['as_of' => '2027-02-30'])->status);
    }

    public function testSignedProgressUpdateCanBringAProjectBackOnTrack(): void
    {
        // Operation 5 is "CNC finishing" on MLD-2402: 2 of 14 h done.
        $response = $this->webhook(['event_id' => 'evt_100', 'operation_id' => 5, 'done_hours' => 14]);
        self::assertSame(['result' => 'updated'], $response->body);

        $late = $this->api->handle('GET', '/api/projects/late', ['as_of' => '2027-01-11']);
        self::assertSame(['MLD-2401'], array_column($late->body['projects'], 'code'));
    }

    public function testSameEventTwiceIsAppliedOnce(): void
    {
        $this->webhook(['event_id' => 'evt_200', 'operation_id' => 5, 'done_hours' => 6]);
        $second = $this->webhook(['event_id' => 'evt_200', 'operation_id' => 5, 'done_hours' => 14]);

        self::assertSame(['result' => 'duplicate'], $second->body);
        self::assertSame(6.0, (float) $this->db->query('SELECT done_hours FROM operations WHERE id = 5')->fetchColumn());
    }

    public function testDoneHoursAreCappedAtPlannedHours(): void
    {
        $this->webhook(['event_id' => 'evt_300', 'operation_id' => 5, 'done_hours' => 99]);

        self::assertSame(14.0, (float) $this->db->query('SELECT done_hours FROM operations WHERE id = 5')->fetchColumn());
    }

    public function testRejectsUnsignedOrInvalidCalls(): void
    {
        $body = json_encode(['event_id' => 'evt_400', 'operation_id' => 5, 'done_hours' => 14]);

        $unsigned = $this->api->handle('POST', '/webhooks/operation-progress', [], [], $body);
        self::assertSame(401, $unsigned->status);

        self::assertSame(422, $this->webhook(['event_id' => 'evt_401', 'operation_id' => 'five', 'done_hours' => 1])->status);
        self::assertSame(404, $this->webhook(['event_id' => 'evt_402', 'operation_id' => 9999, 'done_hours' => 1])->status);
        self::assertSame(404, $this->api->handle('DELETE', '/api/projects')->status);
    }

    /** @param array<string, mixed> $payload */
    private function webhook(array $payload): \App\Response
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (new DateTimeImmutable(self::NOW))->getTimestamp();

        return $this->api->handle('POST', '/webhooks/operation-progress', [], [
            'x-signature' => $this->verifier->sign($body, $timestamp),
            'x-timestamp' => (string) $timestamp,
        ], $body);
    }
}
