# Audit Logging — CraftFlow

**Location:** `database/schema.sql` (table `audit_logs`)  
**Migration:** `database/migrations/002_audit_logs.sql`  
**Database:** `craftflow` (MariaDB 10.11.19)

---

## Purpose

The `audit_logs` table maintains an accountability record of important actions performed within CraftFlow. It answers *who did what, to which entity, when, and from where*, supporting data integrity and security requirements (NFR-25, NFR-05 to NFR-12) and business rule BR-17 (notifications/audit stored in-app).

---

## Table Structure

| Column | Type | Null | Description |
|---|---|---|---|
| `id` | INT | NO | Primary key, auto-increment |
| `user_id` | INT | YES | FK → `users.user_id`; NULL for system events |
| `action` | VARCHAR(30) | NO | `CREATE`, `UPDATE`, `DELETE`, `LOGIN`, `LOGOUT` |
| `entity_type` | VARCHAR(50) | NO | Affected entity/resource name (e.g. `order`, `production_task`) |
| `entity_id` | INT | YES | Identifier of the affected record |
| `old_values` | JSON | YES | Previous record values (where applicable) |
| `new_values` | JSON | YES | New record values (where applicable) |
| `ip_address` | VARCHAR(45) | NO | Request IP (IPv4/IPv6) |
| `user_agent` | VARCHAR(255) | YES | Client/browser information |
| `created_at` | TIMESTAMP | NO | Event timestamp (DEFAULT CURRENT_TIMESTAMP) |

---

## Constraints

- **PK:** `id`
- **FK:** `audit_logs.user_id` → `users.user_id` (`ON DELETE SET NULL`, `ON UPDATE CASCADE`)
  - When a user is deleted, their audit records are preserved with `user_id` set to `NULL` — history is never lost.
- **CHK:** `action IN ('CREATE','UPDATE','DELETE','LOGIN','LOGOUT')`
- **Indexes:** `idx_audit_logs_user` (user_id), `idx_audit_logs_action` (action), `idx_audit_logs_entity` (entity_type, entity_id), `idx_audit_logs_created_at` (created_at)

---

## Audit Logging Rules

1. Record important CREATE, UPDATE, and DELETE operations on domain entities.
2. Record authentication events (LOGIN, LOGOUT) where appropriate.
3. Record important status changes (order status, production status, stock level changes).
4. Record the responsible authenticated user (`user_id`).
5. **Never** store passwords, tokens, session identifiers, or other secrets.
6. Ordinary users must **not** edit or delete audit records.
7. Preserve audit history when a user is deleted (`user_id` → `NULL`, not row deletion).
8. Useful indexes for user, action, entity, and timestamp searches.
9. Restrict audit log access to authorized administrators (least-privilege DB account).
10. Do not log unnecessary personal information.

---

## Security / Access Control (Implementation Guidance)

The application connects to MariaDB through a dedicated database account (not `root` in production). Recommended least-privilege grants:

```sql
-- Conceptual (see database/advanced/security/permissions.sql)
GRANT SELECT, INSERT, UPDATE, DELETE ON craftflow.* TO 'craftflow_app'@'localhost';
-- Audit log: app account should INSERT only; UPDATE/DELETE restricted to administrators
GRANT INSERT ON craftflow.audit_logs TO 'craftflow_app'@'localhost';
GRANT SELECT ON craftflow.audit_logs TO 'craftflow_admin'@'localhost';
```

- The connecting application account must **not** have UPDATE/DELETE on `audit_logs` (enforce at the DB grant level or application layer).
- Administrators can SELECT audit logs; ordinary users have no access.

---

## Deviations from Proposed Structure

None. The implemented table matches the proposed structure exactly:
- `id` (PK), `user_id` (nullable FK, SET NULL), `action`, `entity_type`, `entity_id` (nullable), `old_values`/`new_values` (JSON), `ip_address`, `user_agent`, `created_at`.

JSON columns are used for `old_values`/`new_values` to support flexible before/after snapshots without a rigid column per entity.
