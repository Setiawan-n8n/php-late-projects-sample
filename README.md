# Late projects in a mold/die job shop (plain PHP)

[![tests](https://github.com/Setiawan-n8n/php-late-projects-sample/actions/workflows/tests.yml/badge.svg)](https://github.com/Setiawan-n8n/php-late-projects-sample/actions/workflows/tests.yml)

A small, framework-free PHP 8 sample that answers one question a shop
planner asks every morning: **which jobs are going to miss their due date?**

It is a short, self-contained rewrite of an idea from a scheduling app I work
on for mold and die shops. It contains none of that app's code or data; every
customer and part in `sql/seed.sql` is made up.

## What it shows

- **Plain PHP 8.1+, no framework.** PSR-4 autoloading via Composer, strict types, enums, readonly properties.
- **PDO with prepared statements only.** All SQL sits in one class (`ProjectRepository`).
- **MariaDB/MySQL schema** with keys, a foreign key and an index for the main query (`sql/schema.sql`).
- **Business logic kept apart from I/O.** `LateProjectDetector` is pure and fully unit tested.
- **A small JSON REST API** with input validation and safe error output.
- **A signed webhook receiver**, the way marketplace and courier APIs call you back:
  HMAC-SHA256 check with `hash_equals`, a replay window, and idempotency through stored event ids.
- **PHPUnit tests** (24) that run on in-memory SQLite, plus GitHub Actions on PHP 8.1 to 8.3.

## How "late" is decided

Each project has a due date and a list of operations (CNC, EDM, polishing...)
with planned and done hours. For a given day:

1. Remaining hours = sum of (planned - done) for unfinished operations.
2. Estimated finish = the working day (Mon-Fri) on which those hours run out,
   at `DAILY_CAPACITY_HOURS` per day, starting today.
3. Status:
   - `late`: the due date has passed and work is still left
   - `at_risk`: not due yet, but the estimated finish is after the due date
   - `on_track`: everything else
4. `slack_days` = working days between estimated finish and due date (negative means after). Results are sorted by slack, most urgent first.

The fixed daily capacity is a deliberate simplification; a real scheduler
would load machines and shifts.

## Project layout

```
public/index.php            front controller (wires config, PDO and the router)
src/Api.php                 router and endpoint handlers
src/LateProjectDetector.php the scheduling rule (no database)
src/ProjectRepository.php   all SQL, prepared statements, transaction
src/WebhookVerifier.php     HMAC signature + replay window
src/Config.php              env vars / .env, no secrets in code
sql/schema.sql, seed.sql    MariaDB schema and made-up demo data
tests/                      PHPUnit tests on in-memory SQLite
```

## Run it

Requirements: PHP 8.1+ with `pdo_mysql`, Composer, MariaDB 10.6+ or MySQL 8.

```bash
composer install
cp .env.example .env            # then set DB_* and WEBHOOK_SECRET

mysql -u root -p -e "CREATE DATABASE jobshop_sample CHARACTER SET utf8mb4"
mysql -u root -p jobshop_sample < sql/schema.sql
mysql -u root -p jobshop_sample < sql/seed.sql

composer serve                  # http://127.0.0.1:8080
composer test                   # runs PHPUnit, no database needed
```

## API

### `GET /api/projects/late`

Late and at-risk open projects. `as_of=YYYY-MM-DD` is optional (defaults to today);
the seed data is written for `2027-01-11`.

```bash
curl 'http://127.0.0.1:8080/api/projects/late?as_of=2027-01-11'
```

```json
{
    "as_of": "2027-01-11",
    "count": 2,
    "projects": [
        {
            "id": 1,
            "code": "MLD-2401",
            "customer": "Demo Plastics",
            "due_date": "2027-01-08",
            "remaining_hours": 12,
            "operations_done": "1/3",
            "estimated_finish": "2027-01-12",
            "slack_days": -2,
            "status": "late"
        },
        {
            "id": 2,
            "code": "MLD-2402",
            "customer": "Sample Auto Parts",
            "due_date": "2027-01-13",
            "remaining_hours": 30,
            "operations_done": "1/4",
            "estimated_finish": "2027-01-14",
            "slack_days": -1,
            "status": "at_risk"
        }
    ]
}
```

### `GET /api/projects`

Same shape, every open project.

### `POST /webhooks/operation-progress`

Called by a shop-floor terminal (or any outside system) when an operation's
done hours change. The body is signed with the shared `WEBHOOK_SECRET`:

```bash
SECRET='change-me-to-a-long-random-string'
TS=$(date +%s)
BODY='{"event_id":"evt_1001","operation_id":5,"done_hours":14}'
SIG="sha256=$(printf '%s' "$TS.$BODY" | openssl dgst -sha256 -hmac "$SECRET" | awk '{print $2}')"

curl -X POST http://127.0.0.1:8080/webhooks/operation-progress \
     -H "X-Timestamp: $TS" -H "X-Signature: $SIG" -d "$BODY"
# {"result": "updated"}   - sending the same event_id again returns "duplicate"
```

| Response | When |
|---|---|
| `200 updated` | signature valid, hours saved (capped at planned hours) |
| `200 duplicate` | this `event_id` was already applied, nothing changed |
| `401` | missing or wrong signature, or timestamp older than 5 minutes |
| `422` | body fields missing or the wrong type |
| `404` | unknown operation |

After the call above, `MLD-2402` has 18 h left, finishes on its due date and
drops off the late list.

## Notes

- Errors are logged server-side; clients only see a short message.
- `PDO::ATTR_EMULATE_PREPARES` is off, so MariaDB gets real prepared statements.
- The repository SQL avoids MariaDB-only functions so the same queries run in the SQLite tests.

## How this was written

I wrote this sample with an AI coding assistant, then reviewed every file,
ran the tests and checked the endpoints by hand. That is also how I work day
to day: AI for speed, my own review and tests for correctness.

## License

MIT
