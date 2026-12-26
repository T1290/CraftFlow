# CraftFlow Database Verification Evidence

**Project:** CraftFlow – Local Workshop Management System  
**Database:** `craftflow` (MariaDB 10.11.19, host `127.0.0.1`, port `3333`)  
**Connection:** Doctrine DBAL (PDO MySQL) via `backend/core/Database.php`  
**Schema file:** `database/schema.sql`  
**Migration files:** `database/migrations/001_*` through `006_*`  
**Test script:** `tests/db_verification_test.php`  
**Date:** 2026-12-26

---

## Test Summary

| Result | Count |
|---|---:|
| Passed | 33 |
| Failed | 0 |

**Overall: ALL TESTS PASSED**

---

## 1. Tables Created (11 total)

| Table | Purpose | Status |
|---|---|---|
| `users` | Accounts (Manager, Worker, Customer) | ✅ Existing |
| `orders` | Custom orders | ✅ Existing |
| `materials` | Raw materials inventory | ✅ Existing |
| `stock_transactions` | Stock in/out | ✅ Existing |
| `production_tasks` | Production task assignment | ✅ Existing |
| `payments` | Customer payments | ✅ Existing |
| `notifications` | In-app notifications | ✅ Existing |
| `audit_logs` | Accountability/audit trail | ✅ Existing (extended) |
| `services` | Available workshop services | ✅ New (Appointment Module) |
| `appointments` | Customer consultation appointments | ✅ New (Appointment Module) |
| `appointment_status_history` | Status/scheduling change history | ✅ New (Appointment Module) |

---

## 2. Primary Keys (PASS)

Auto-increment primary keys work on all tables. Verified sequential inserts for `services`, `appointments`, `appointment_status_history`, and `users`.

---

## 3. Foreign Keys / Referential Integrity (PASS)

Invalid relationships are rejected:

| Test | Result |
|---|---|
| Appointment with nonexistent `customer_id` | Rejected (FK `fk_appointments_customer`) |
| Status history with nonexistent `appointment_id` | Rejected (FK `fk_history_appointment`) |

Referential integrity rules applied to new tables:
- `appointments.customer_id` → `users.user_id` (ON DELETE RESTRICT, ON UPDATE CASCADE)
- `appointments.service_id` → `services.service_id` (ON DELETE RESTRICT, ON UPDATE CASCADE)
- `appointments.assigned_user_id` → `users.user_id` (ON DELETE SET NULL, ON UPDATE CASCADE)
- `appointments.created_by` → `users.user_id` (ON DELETE RESTRICT, ON UPDATE CASCADE)
- `appointment_status_history.appointment_id` → `appointments.id` (ON DELETE CASCADE, ON UPDATE CASCADE)
- `appointment_status_history.changed_by` → `users.user_id` (ON DELETE SET NULL, ON UPDATE CASCADE)

---

## 4. Unique Constraints (PASS)

Duplicate `username` insertion rejected: `Duplicate entry 'mgr_test2' for key 'uk_users_username'`.

Unique constraints: `users.username`, `users.email`.

---

## 5. NOT NULL Constraints (PASS)

NULL `purpose` in appointments rejected: `Column 'purpose' cannot be null`.

---

## 6. CHECK Constraints (PASS)

| Constraint | Table | Invalid value tested | Result |
|---|---|---|---|
| `chk_appointments_end_after_start` | appointments | end_time < start_time | Rejected |
| `chk_appointments_status` | appointments | `INVALID_STATUS` | Rejected |
| `chk_appointments_creation_source` | appointments | `SYSTEM` | Rejected |
| `chk_services_duration_positive` | services | duration_minutes = 0 | Rejected |

Additional existing CHECKs verified: order status, delivery status, agreed_price, material quantities, stock quantity, payment amount, production progress, task status, audit_logs action.

---

## 7. Audit Log Insert — Appointment Actions (PASS)

Audit log records inserted successfully with appointment-specific actions:
- `APPOINTMENT_CREATE` (id = 4)
- `APPOINTMENT_APPROVE`

JSON `old_values`/`new_values`, `ip_address`, `user_agent` all stored correctly. Rows retrievable with correct fields.

The `audit_logs.action` CHECK constraint was extended to accept:
`CREATE`, `UPDATE`, `DELETE`, `LOGIN`, `LOGOUT`, `APPOINTMENT_CREATE`, `APPOINTMENT_APPROVE`, `APPOINTMENT_REJECT`, `APPOINTMENT_RESCHEDULE`, `APPOINTMENT_CANCEL`, `APPOINTMENT_COMPLETE`, `APPOINTMENT_NO_SHOW`.

---

## 8. Audit Record Preservation After User Delete (PASS)

- Created a test user with no dependent appointments
- Inserted an `APPOINTMENT_CREATE` audit record for that user
- Deleted the user from `users`
- After delete: audit record **preserved** with `user_id` set to `NULL` (ON DELETE SET NULL)
- User record confirmed removed from `users`

This satisfies the requirement: audit history is preserved when a user is deleted.

---

## 9. Doctrine DBAL Access (PASS)

Doctrine DBAL successfully queried all tables and traversed FK relationships:
- Appointments joined with customers and services (appointments ↔ users ↔ services)
- Status history query (appointment_status_history ↔ appointments)
- Worker-assigned appointments query (appointments ↔ users)

---

## 10. Indexes (PASS)

Verified indexes on all new tables including `PRIMARY`, `idx_appointments_customer`, `idx_appointments_status`, `idx_appointments_date`, plus indexes on `services` and `appointment_status_history`.

---

## Notes

- Test data was inserted into the local `craftflow` database during verification (benign sample records) and has been cleaned up afterward.
- The database had 8 pre-existing tables; 3 new tables were added (services, appointments, appointment_status_history).
- The `audit_logs.action` CHECK constraint was extended (used `DROP CONSTRAINT` / `ADD CONSTRAINT` per MariaDB 10.11 syntax — migration `006` updated accordingly).
- No destructive SQL (DROP DATABASE/DROP TABLE) was executed.
- No existing working configurations (`.env`, `backend/config/*`) were modified.
- Audit-log write restrictions for ordinary users are enforced at the application/database permission layer (least-privilege: application DB account should have INSERT-only on `audit_logs`; UPDATE/DELETE restricted to administrators). See `docs/Advanced_Database/integrity_and_security/audit_logging.md`.
