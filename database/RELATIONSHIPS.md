# CraftFlow Database Relationships

**Schema:** `database/schema.sql`  
**Database:** `craftflow` (MariaDB 10.11.19, InnoDB)

---

## Entity Overview (7 core + 1 supporting)

| Table | Description |
|---|---|
| `users` | Accounts for Manager, Worker, Customer |
| `orders` | Customer order requests & confirmed orders |
| `materials` | Raw materials for production |
| `stock_transactions` | Materials received / used |
| `production_tasks` | Tasks assigned to workers |
| `payments` | Deposits & additional payments |
| `notifications` | In-app notifications |
| `audit_logs` | Accountability / audit trail (supporting) |

---

## Relationships (all one-to-many)

| # | Parent | Child | FK Column | Rule | Why necessary |
|---|---|---|---|---|---|
| 1 | `users` (customer) | `orders` | `orders.customer_id` | ON DELETE RESTRICT / ON UPDATE CASCADE | Each order belongs to one customer; a customer can have many orders (FR-08 to FR-19, BR-04) |
| 2 | `users` (creator) | `orders` | `orders.created_by` | ON DELETE SET NULL / ON UPDATE CASCADE | Tracks which manager created an order on behalf of a customer (FR-13); nullable so deleting a creator doesn't erase the order |
| 3 | `users` (worker) | `production_tasks` | `production_tasks.worker_id` | ON DELETE RESTRICT / ON UPDATE CASCADE | Each task assigned to one worker; a worker receives many tasks (FR-28 to FR-35, BR-05, BR-10) |
| 4 | `orders` | `production_tasks` | `production_tasks.order_id` | ON DELETE RESTRICT / ON UPDATE CASCADE | Each task belongs to one order; an order can have many production tasks (FR-35, BR-07) |
| 5 | `materials` | `stock_transactions` | `stock_transactions.material_id` | ON DELETE RESTRICT / ON UPDATE CASCADE | Each transaction refers to one material; a material has many stock movements (FR-23 to FR-27, BR-12) |
| 6 | `users` (manager) | `stock_transactions` | `stock_transactions.manager_id` | ON DELETE RESTRICT / ON UPDATE CASCADE | Each stock transaction recorded by one manager (FR-20 to FR-27) |
| 7 | `orders` | `payments` | `payments.order_id` | ON DELETE RESTRICT / ON UPDATE CASCADE | Each payment belongs to one order; an order has many payments (FR-36 to FR-41, BR-14, BR-15) |
| 8 | `users` (recorder) | `payments` | `payments.recorded_by` | ON DELETE RESTRICT / ON UPDATE CASCADE | Each payment recorded by one manager (FR-36, FR-37) |
| 9 | `users` | `notifications` | `notifications.user_id` | ON DELETE CASCADE / ON UPDATE CASCADE | Each notification belongs to one user; deleting a user removes their notifications (FR-53 to FR-59, BR-04) |
| 10 | `users` | `audit_logs` | `audit_logs.user_id` | ON DELETE SET NULL / ON UPDATE CASCADE | Each audit record references the responsible user; history preserved when a user is deleted |

---

## Relationship Cardinality Summary

All relationships are **one-to-many (1:N)**. There are no many-to-many relationships in the current scope, so no associative/junction tables are required.

| Side | Cardinality |
|---|---|
| One customer | → many orders |
| One order | → many production tasks |
| One order | → many payments |
| One material | → many stock transactions |
| One worker | → many production tasks |
| One user | → many notifications |
| One user | → many audit records |

---

## Referential Integrity Notes

- `RESTRICT` on parent deletion prevents orphaned child records (e.g., you cannot delete a material that has stock transactions).
- `SET NULL` on `orders.created_by` and `audit_logs.user_id` preserves child history when a user account is removed.
- `CASCADE` on `notifications.user_id` removes a user's notifications when the user is deleted (notifications are user-specific and have no meaning without the user).
- `CASCADE` on `ON UPDATE` keeps FK references consistent if a primary key value changes (primary keys are stable in practice).
