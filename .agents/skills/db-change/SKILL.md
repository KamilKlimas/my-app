---
name: db-change
description: Make a PostgreSQL schema change in DuelLab - a new numbered migration in database/migrations/, explicit ON DELETE choices with a COMMENT, constraints and column types, repository mapping in PHP and the worker, dev seed data, and the docs that describe the schema. Use for any new or changed table, column, constraint, index, view, function, trigger or seed data.
---

# Database change

Follow the conventions in `AGENTS.md`. Schema changes are graded on design, constraints, ON DELETE reasoning, the ERD and the export, so every step below matters.
Every migration is **[ASK]**: propose the SQL and explain each choice, then wait for the owner before writing the file.

## 0. Where things stand

- PostgreSQL 17 runs in the `db` service. Tables today: `users`, `maps`, `demos` (`database/migrations/001`–`005`). The next free number is in `docs/todo-m4.md`
  (or: the highest file in `database/migrations/` plus one).
- `bin/migrate.php` (`App\Database\MigrationRunner`) applies every file not yet listed in `schema_migrations`, in name order, each in its own transaction together with its row,
  under `pg_advisory_lock`. `docker/php/entrypoint.sh` runs it before `php-fpm`, so restarting `php` applies new files; a failing file stops the container.
- The data lives in the named volume `pg-data`, so it survives `docker compose down` and `up`. Nothing needs `down -v` for a schema change.
- `database/seeds/demo_accounts.sql` holds dev-only data: the runner executes it after the migrations only when `APP_ENV=dev`, on every run, not recorded in `schema_migrations`.
- Inside the Docker network the database is `db:5432`; from the host `localhost:5433`. pgAdmin: http://localhost:5050.
- Run the shell examples below in Git Bash: PowerShell 5.1 has no `<` redirection and `>` adds a BOM or writes UTF-16.
- Strategy and its reasons: `docs/architecture.md` → Migrations. The planned tables: `docs/architecture.md` → Data model and `docs/todo-m4.md` → Phase 2.

## 1. Design first

- Decide which table owns the data. Keep it normalised: no repeated groups, no copied columns that can drift apart.
- Types, as the existing migrations use them:
  - primary keys: `BIGINT GENERATED ALWAYS AS IDENTITY`; foreign keys `BIGINT`;
  - points in time: `TIMESTAMPTZ`;
  - map calibration and world coordinates: `DOUBLE PRECISION` (as `maps.pos_x`); measured values compared with a threshold: `NUMERIC` or `DOUBLE PRECISION`, chosen deliberately;
  - fixed sets: `VARCHAR(n)` with a `CHECK (... IN (...))` (as `demos.status`), or a lookup table when rows carry extra data (`diagnosis_types` with `severity`, `trainable`, `threshold`, `unit`);
  - flags: `BOOLEAN`, not `SMALLINT`; a SteamID64 fits `BIGINT`.
- Constraints: `NOT NULL` by default, `UNIQUE` where the domain requires it, `CHECK` for ranges (`scale > 0`, `progress BETWEEN 0 AND 100`),
  named `CONSTRAINT <table>_<rule>` when the rule spans columns (`demos_failed_has_error`).
- Every foreign key states `ON DELETE`, and its reason goes in a `COMMENT ON COLUMN` starting with the action (as in `004_create_demos.sql`):
  - `CASCADE`: the child means nothing without the parent (demo → duels, duel → diagnoses);
  - `RESTRICT`: deleting the parent would break data elsewhere (a map that has demos, a diagnosis type in use);
  - `SET NULL`: the child survives without the link (only when the column is nullable and that makes sense).
- Ownership: every user-owned row reaches `users.id` through its foreign keys, so a repository can filter by `user_id` in the SQL.
- Mock data in the controllers shows what the screens need (`DemoController`, `HotspotController`, `TrainingController`, `AdminController`); design tables that can feed them,
  but follow the decisions in `docs/todo-m4.md` where they differ from a mock.

## 2. Write the migration

Create `database/migrations/NNN_verb_object.sql` (three digits, e.g. `008_create_duels.sql`, `012_update_map_calibration.sql`).

```sql
CREATE TABLE duel_diagnoses (
    duel_id           BIGINT  NOT NULL REFERENCES duels (id) ON DELETE CASCADE,
    diagnosis_type_id BIGINT  NOT NULL REFERENCES diagnosis_types (id) ON DELETE RESTRICT,
    measured_value    NUMERIC NOT NULL,
    PRIMARY KEY (duel_id, diagnosis_type_id)
);

COMMENT ON COLUMN duel_diagnoses.duel_id IS 'CASCADE: a diagnosis means nothing without its duel.';
COMMENT ON COLUMN duel_diagnoses.diagnosis_type_id IS 'RESTRICT: a diagnosis type in use cannot be deleted.';
```

- No `BEGIN`/`COMMIT` in the file and nothing that cannot run in a transaction (`CREATE INDEX CONCURRENTLY`, `VACUUM`): the runner wraps every file.
- A migration that was applied is never edited. A change is a new file; to change a CHECK, drop it and add it again by name (`005_relax_demos_worker_rules.sql`).
- Reference data every environment needs is a migration (`003_seed_maps.sql`, the six `diagnosis_types`); demo accounts and sample demos are seed data (step 4).
- Views are named `v_*` and list their columns explicitly: a view stores `*` expanded at creation time, so a later column would silently be missing.
  Views, functions and triggers only when they serve a real screen or process (`v_tracked_duels`, `v_death_hotspots` feed the demo and Hotspots pages).
- A new demo `error_code` needs a migration for the `demos_error_code_check` CHECK and a `demos.status.failed.<code>` key in both `lang/pl.php` and `lang/en.php`.
- A number the PHP code also uses (the hotspot cell size 256) is written once more in the SQL with a comment naming the PHP constant.

## 3. Apply locally

Existing database, keeps the data:

```bash
docker compose exec -T php php bin/migrate.php
docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "\d duel_diagnoses"'
```

Check the constraints by hand: insert a row that breaks each `CHECK`, `UNIQUE` and foreign key and see it rejected.

The whole chain on an empty database, without touching `pg-data`:

```bash
docker compose exec -T db sh -c 'createdb -U "$POSTGRES_USER" migrate_check'
docker compose exec -T -e DB_NAME=migrate_check php php bin/migrate.php
docker compose exec -T db sh -c 'dropdb -U "$POSTGRES_USER" migrate_check'
```

`docker compose down -v` deletes all local data: only with the owner's explicit OK.

## 4. Code

- SQL lives only in the repositories: `src/Repository/Pdo…Repository.php` behind an interface in PHP, and in the worker the psycopg classes
  (`worker/duellab_worker/maps.py` `MapCatalog`, `demo_queue.py` `DemoQueue`) behind a `Protocol`. Prepared statements with bound parameters, explicit column lists, no `SELECT *`.
- Ownership is a condition in the SQL (`WHERE d.id = :id AND d.user_id = :user_id`, as `PdoDemoRepository::findOwned`), so a missing and a foreign id both end as 404.
- Writes that must succeed together run in one transaction (PHP: `beginTransaction`, `commit`, `rollBack` in `try`/`catch`; worker: `with connection.transaction():`).
- Update everything that maps the changed rows: the `final readonly` model in `src/Model/`, the repository's row mapping, the in-memory twin in `tests/Unit/Fixture/`
  and the fakes in `worker/tests/`, so both test suites keep compiling against the new shape.
- Seed data: extend `database/seeds/demo_accounts.sql` so the pages work end to end (accounts `nightowl@example.com` and `admin@example.com`, sample demos and their data).
  Every insert ends with `ON CONFLICT ... DO NOTHING`, because the file runs on every start. No real personal data; passwords only as bcrypt hashes.

## 5. Documentation (in the same commit)

- `docs/architecture.md` → Data model: the table row (holds, foreign keys with ON DELETE and reason) and the "Migrations so far" list.
- `AGENTS.md` → Current state: the schema sentence (tables, migrations, which repository reads them).
- The Mermaid `erDiagram` in `README.md` and the export `database/duellab.sql` are graded (criteria 6 and 12) but still Roadmap items. Creating them is the owner's call;
  once they exist, update them in the same change. The export comes from a database that holds only migrations and seed data (the `migrate_check` database of step 3, not your uploads):

```bash
docker compose exec -T db sh -c 'pg_dump --no-owner --no-privileges -U "$POSTGRES_USER" migrate_check' > database/duellab.sql
```

  and must import into an empty database (`createdb export_check`, `psql -v ON_ERROR_STOP=1 -q -d export_check < database/duellab.sql`, `dropdb export_check`).

## 6. Verify

- `docker compose exec -T php vendor/bin/phpunit` and the worker tests (`AGENTS.md` → Commands) are green.
- The affected pages show the database data; JOIN queries return exactly what the UI shows.
- Report: the migration file, each ON DELETE choice with its reason, the constraints you tried by hand, and which docs were updated.
