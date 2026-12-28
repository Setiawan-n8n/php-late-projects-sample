<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;

/**
 * The result of checking one project against its due date.
 */
final class ProjectAssessment
{
    public function __construct(
        public readonly ProjectSnapshot $project,
        public readonly ProjectStatus $status,
        public readonly DateTimeImmutable $estimatedFinish,
        /** Working days between the estimated finish and the due date (negative = after). */
        public readonly int $slackDays,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->project->id,
            'code' => $this->project->code,
            'customer' => $this->project->customer,
            'due_date' => $this->project->dueDate->format('Y-m-d'),
            'remaining_hours' => round($this->project->remainingHours, 2),
            'operations_done' => sprintf('%d/%d', $this->project->doneOperations, $this->project->totalOperations),
            'estimated_finish' => $this->estimatedFinish->format('Y-m-d'),
            'slack_days' => $this->slackDays,
            'status' => $this->status->value,
        ];
    }
}
