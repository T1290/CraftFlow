# CraftFlow Database Migrations

**Directory:** `database/migrations/`  
**Database:** `craftflow` (MariaDB 10.11.19)

---

## Migration Files (apply in order)

| File | Description | Order | Depends On |
|---|---|---|---|
| `001_initial_schema.sql` | Seven core domain entities (`users`, `orders`, `materials`, `stock_transactions`, `production_tasks`, `payments`, `notifications`) | 1 | — |
| `002_audit_logs.sql` | Accountability / audit trail table (`audit_logs`) | 2 | `001` (users) |
| `003_services.sql` | Services lookup table for appointments | 3 | — |
| `004_appointments.sql` | Appointments table (customer consultations) | 4 | `001` (users), `003` (services) |
| `005_appointment_status_history.sql` | Appointment status/scheduling change history | 5 | `001` (users), `004` (appointments) |
| `006_audit_logs_extension.sql` | Extends `audit_logs.action` CHECK constraint with appointment actions | 6 | `002` (audit_logs) |

Migrations must be applied **in order** (1 → 6) because of foreign key dependencies.

---

## Appointment Management Tables (new)

| Table | Purpose |
|---|---|
| `services` | Available workshop services (consultation, measurement, workshop visit) |
| `appointments` | Appointment records with customer, service, worker, date/time, status |
| `appointment_status_history` | Preserves status and scheduling change history |

## Audit Log Extension

Migration `006` extends the existing `audit_logs.action` CHECK constraint to include appointment-specific actions:
`APPOINTMENT_CREATE`, `APPOINTMENT_APPROVE`, `APPOINTMENT_REJECT`, `APPOINTMENT_RESCHEDULE`, `APPOINTMENT_CANCEL`, `APPOINTMENT_COMPLETE`, `APPOINTMENT_NO_SHOW`.

---

## How to Apply

The schema is non-destructive (`CREATE TABLE IF NOT EXISTS`). No existing data is dropped or modified.

### Option A — Apply the full schema at once

```bash
mariadb -h 127.0.0.1 -P 3333 -u root craftflow < database/schema.sql
```

### Option B — Apply migrations individually (version-controlled)

```bash
mariadb -h 127.0.0.1 -P 3333 -u root craftflow < database/migrations/001_initial_schema.sql
mariadb -h 127.0.0.1 -P 3333 -u root craftflow < database/migrations/002_audit_logs.sql
mariadb -h 127.0.0.1 -P 3333 -u root craftflow < database/migrations/003_services.sql
mariadb -h 127.0.0.1 -P 3333 -u root craftflow < database/migrations/004_appointments.sql
mariadb -h 127.0.0.1 -P 3333 -u root craftflow < database/migrations/005_appointment_status_history.sql
mariadb -h 127.0.0.1 -P 3333 -u root craftflow < database/migrations/006_audit_logs_extension.sql
```

### Option C — Via PHP / Doctrine DBAL

Use the project's existing connection (`backend/core/Database.php`) to execute the SQL files, or run each statement through `Connection::executeStatement()`.

---

## Safety Rules

- Do **not** run `DROP DATABASE` or `DROP TABLE` without explicit approval.
- Migrations use `CREATE TABLE IF NOT EXISTS` so re-applying is safe.
- Migration `006` uses `ALTER TABLE ... DROP CHECK` / `ADD CONSTRAINT` — this is safe on an existing `audit_logs` table but should be applied only once.
- Apply to the local development database (`craftflow`, port `3333`) first.
- Back up the database before applying to any environment with real data.
- Do not modify an already-applied migration file; create a new numbered migration for changes instead.

---

## Verification

After applying, run the verification suite:

```bash
php tests/db_verification_test.php
```

Expected result: all tests pass. Evidence is saved in `evidence/db_verification_results.md`.
