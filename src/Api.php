<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use JsonException;

/**
 * A tiny router with three endpoints:
 *
 *   GET  /api/projects                    every open project with its status
 *   GET  /api/projects/late               only late and at-risk projects
 *   POST /webhooks/operation-progress     signed progress update from the shop floor
 *
 * It takes plain values instead of reading $_SERVER, so tests can call it
 * directly without a web server.
 */
final class Api
{
    public function __construct(
        private readonly ProjectRepository $projects,
        private readonly LateProjectDetector $detector,
        private readonly WebhookVerifier $verifier,
        private readonly ?\Closure $clock = null,
    ) {
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers lower-case header names
     */
    public function handle(string $method, string $path, array $query = [], array $headers = [], string $body = ''): Response
    {
        $path = rtrim($path, '/') ?: '/';

        return match ([$method, $path]) {
            ['GET', '/api/projects'] => $this->listProjects($query, false),
            ['GET', '/api/projects/late'] => $this->listProjects($query, true),
            ['POST', '/webhooks/operation-progress'] => $this->operationProgress($headers, $body),
            default => Response::error(404, 'Not found'),
        };
    }

    /** @param array<string, string> $query */
    private function listProjects(array $query, bool $onlyProblems): Response
    {
        $today = $this->now();
        if (isset($query['as_of'])) {
            $asOf = DateTimeImmutable::createFromFormat('!Y-m-d', $query['as_of']);
            if ($asOf === false || $asOf->format('Y-m-d') !== $query['as_of']) {
                return Response::error(422, 'as_of must be a date in YYYY-MM-DD format');
            }
            $today = $asOf;
        }

        $assessments = $this->detector->assessAll($this->projects->openProjects(), $today);
        if ($onlyProblems) {
            $assessments = array_values(array_filter(
                $assessments,
                static fn (ProjectAssessment $a): bool => $a->status !== ProjectStatus::OnTrack,
            ));
        }

        return new Response(200, [
            'as_of' => $today->format('Y-m-d'),
            'count' => count($assessments),
            'projects' => array_map(static fn (ProjectAssessment $a): array => $a->toArray(), $assessments),
        ]);
    }

    /** @param array<string, string> $headers */
    private function operationProgress(array $headers, string $body): Response
    {
        $now = $this->now();
        if (!$this->verifier->isValid($body, $headers['x-signature'] ?? null, $headers['x-timestamp'] ?? null, $now->getTimestamp())) {
            return Response::error(401, 'Invalid signature');
        }

        try {
            $data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return Response::error(400, 'Body must be valid JSON');
        }

        $eventId = $data['event_id'] ?? null;
        $operationId = $data['operation_id'] ?? null;
        $doneHours = $data['done_hours'] ?? null;
        if (!is_string($eventId) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $eventId)
            || !is_int($operationId) || $operationId < 1
            || !(is_int($doneHours) || is_float($doneHours)) || $doneHours < 0) {
            return Response::error(422, 'Expected event_id (string), operation_id (int > 0) and done_hours (number >= 0)');
        }

        $result = $this->projects->recordProgress($eventId, $operationId, (float) $doneHours, $now);

        return match ($result) {
            ProgressResult::Updated => new Response(200, ['result' => $result->value]),
            ProgressResult::Duplicate => new Response(200, ['result' => $result->value]), // 200 so the sender stops retrying
            ProgressResult::OperationNotFound => Response::error(404, 'Operation not found'),
        };
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now');
    }
}
