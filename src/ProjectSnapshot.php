<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;

/**
 * What we know about one open project, as read from the database.
 */
final class ProjectSnapshot
{
    public function __construct(
        public readonly int $id,
        public readonly string $code,
        public readonly string $customer,
        public readonly DateTimeImmutable $dueDate,
        public readonly float $remainingHours,
        public readonly int $totalOperations,
        public readonly int $doneOperations,
    ) {
    }
}
