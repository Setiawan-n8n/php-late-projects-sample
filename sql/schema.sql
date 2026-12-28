-- MariaDB 10.6+ / MySQL 8 schema for the sample.
-- All data in sql/seed.sql is made up.

CREATE TABLE IF NOT EXISTS projects (
    id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    code        VARCHAR(20)   NOT NULL,
    customer    VARCHAR(100)  NOT NULL,
    part_name   VARCHAR(100)  NOT NULL,
    due_date    DATE          NOT NULL,
    status      ENUM('open', 'closed') NOT NULL DEFAULT 'open',
    PRIMARY KEY (id),
    UNIQUE KEY uq_projects_code (code),
    KEY idx_projects_status_due (status, due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per routing step (CNC, EDM, grinding, fitting, ...).
CREATE TABLE IF NOT EXISTS operations (
    id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    project_id    INT UNSIGNED  NOT NULL,
    seq           SMALLINT UNSIGNED NOT NULL,
    name          VARCHAR(60)   NOT NULL,
    planned_hours DECIMAL(6,2)  NOT NULL,
    done_hours    DECIMAL(6,2)  NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_operations_project_seq (project_id, seq),
    CONSTRAINT fk_operations_project FOREIGN KEY (project_id)
        REFERENCES projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Remembers webhook event ids so a retried delivery is applied only once.
CREATE TABLE IF NOT EXISTS webhook_events (
    event_id    VARCHAR(64)   NOT NULL,
    received_at DATETIME      NOT NULL,
    PRIMARY KEY (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
