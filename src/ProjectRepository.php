<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use PDO;
use PDOException;

/**
 * All SQL lives here. Every query uses prepared statements, and the SQL is
 * kept portable so the tests can run on SQLite while production runs on
 * MariaDB.
 */
final class ProjectRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return list<ProjectSnapshot> */
    public function openProjects(): array
    {
        $sql = <<<'SQL'
            SELECT p.id, p.code, p.customer, p.due_date,
                   COALESCE(SUM(CASE WHEN o.done_hours < o.planned_hours
                                     THEN o.planned_hours - o.done_hours ELSE 0 END), 0) AS remaining_hours,
                   COUNT(o.id) AS total_ops,
                   COALESCE(SUM(CASE WHEN o.done_hours >= o.planned_hours THEN 1 ELSE 0 END), 0) AS done_ops
              FROM projects p
              LEFT JOIN operations o ON o.project_id = p.id
             WHERE p.status = :status
             GROUP BY p.id, p.code, p.customer, p.due_date
             ORDER BY p.due_date, p.code
            SQL;

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['status' => 'open']);

        $projects = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $projects[] = new ProjectSnapshot(
                id: (int) $row['id'],
                code: (string) $row['code'],
                customer: (string) $row['customer'],
                dueDate: new DateTimeImmutable((string) $row['due_date']),
                remainingHours: (float) $row['remaining_hours'],
                totalOperations: (int) $row['total_ops'],
                doneOperations: (int) $row['done_ops'],
            );
        }

        return $projects;
    }

    /**
     * Apply one "operation progress" event from the shop floor.
     * The event id is stored in the same transaction, so a webhook that is
     * delivered twice changes the data only once.
     */
    public function recordProgress(string $eventId, int $operationId, float $doneHours, DateTimeImmutable $receivedAt): ProgressResult
    {
        $this->db->beginTransaction();
        try {
            $find = $this->db->prepare('SELECT planned_hours FROM operations WHERE id = :id');
            $find->execute(['id' => $operationId]);
            $planned = $find->fetchColumn();
            if ($planned === false) {
                $this->db->rollBack();
                return ProgressResult::OperationNotFound;
            }

            try {
                $this->db->prepare('INSERT INTO webhook_events (event_id, received_at) VALUES (:event_id, :received_at)')
                    ->execute(['event_id' => $eventId, 'received_at' => $receivedAt->format('Y-m-d H:i:s')]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') { // unique key: we have seen this event before
                    $this->db->rollBack();
                    return ProgressResult::Duplicate;
                }
                throw $e;
            }

            // Never record more hours than planned; overtime belongs in a separate report.
            $hours = min(max($doneHours, 0.0), (float) $planned);
            $this->db->prepare('UPDATE operations SET done_hours = :done WHERE id = :id')
                ->execute(['done' => number_format($hours, 2, '.', ''), 'id' => $operationId]);

            $this->db->commit();
            return ProgressResult::Updated;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
