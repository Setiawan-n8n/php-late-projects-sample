<?php

declare(strict_types=1);

namespace Tests;

use PDO;

/**
 * In-memory SQLite copy of sql/schema.sql, filled with sql/seed.sql.
 * The repository SQL is portable, so the same queries run here and on MariaDB.
 */
final class SqliteDatabase
{
    public static function withSeedData(): PDO
    {
        $db = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $db->exec(<<<'SQL'
            CREATE TABLE projects (
                id INTEGER PRIMARY KEY,
                code TEXT NOT NULL UNIQUE,
                customer TEXT NOT NULL,
                part_name TEXT NOT NULL,
                due_date TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'open'
            );
            CREATE TABLE operations (
                id INTEGER PRIMARY KEY,
                project_id INTEGER NOT NULL REFERENCES projects (id),
                seq INTEGER NOT NULL,
                name TEXT NOT NULL,
                planned_hours REAL NOT NULL,
                done_hours REAL NOT NULL DEFAULT 0,
                UNIQUE (project_id, seq)
            );
            CREATE TABLE webhook_events (
                event_id TEXT PRIMARY KEY,
                received_at TEXT NOT NULL
            );
            SQL);

        $db->exec((string) file_get_contents(__DIR__ . '/../sql/seed.sql'));

        return $db;
    }
}
