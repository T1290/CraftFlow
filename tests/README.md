# CraftFlow Appointment Management Module — Test Plan

**Project:** CraftFlow — Local Workshop Management System  
**Module:** Appointment Management  
**Test Level:** Functional, Integration, Security  
**Environment:** PHP 8.5 CLI, MariaDB 10.11.19, Doctrine DBAL  
**Test Database:** `craftflow` (development) — tests use isolated test users/records with cleanup  
**Test Runner:** `tests/TestRunner.php` (lightweight, no PHPUnit dependency)

---

## 1. Test Structure

```
tests/
├── TestRunner.php              # Lightweight test runner
├── Unit/
│   └── ValidatorTest.php       # Validator unit tests
├── Functional/
│   ├── AuthTest.php            # Authentication tests
│   ├── AppointmentTest.php     # Appointment CRUD workflow tests
│   ├── ServiceTest.php         # Service management tests
│   └── DashboardTest.php       # Dashboard endpoint tests
├── Integration/
│   └── AppointmentLifecycleTest.php  # Status lifecycle + history tests
├── Security/
│   └── SecurityTest.php        # Security vulnerability tests
├── Concurrency/
│   └── ConcurrencyTest.php     # Concurrent booking tests
└── README.md                   # This file
```

---

## 2. Test Environment Requirements

| Requirement | Status | Notes |
|-------------|--------|-------|
| PHP 8.5 CLI | ✅ Available | `php -m` confirms pdo_mysql, session, json |
| MariaDB 10.11.19 | ✅ Available | `craftflow` database on port 3333 |
| Doctrine DBAL | ✅ Installed | Via Composer autoload |
| Dotenv | ✅ Installed | Environment variables loaded |
| PHPUnit | ❌ Not installed | Not required; using TestRunner.php |
| Test database | ⚠️ Development only | Using `craftflow` dev database with cleanup |

**Warning:** Tests run against the `craftflow` development database. All test-created records (users, services, appointments, audit logs) are cleaned up after each test. **No existing production data is deleted or modified.**

---

## 3. Test Categories

### 3.1 Authentication Tests (`tests/Functional/AuthTest.php`)

| Test ID | Description | Expected Result |
|---------|-------------|-----------------|
| AUTH-01 | Valid login with correct credentials | 200, user data returned, session set |
| AUTH-02 | Invalid password | 401, error message |
| AUTH-03 | Unknown username | 401, error message |
| AUTH-04 | Missing credentials | 422, validation errors |
| AUTH-05 | Logout after login | 200, session cleared |
| AUTH-06 | Access protected endpoint without auth | 401 |
| AUTH-07 | Registration with valid info | 201, user created |
| AUTH-08 | Duplicate registration | 422, duplicate error |
| AUTH-09 | Registration with invalid data | 422, validation errors |
| AUTH-10 | Register with MANAGER role (privilege escalation) | Role should be rejected or restricted |

### 3.2 Customer Appointment Workflow Tests (`tests/Functional/AppointmentTest.php`)

| Test ID | Description | Expected Result |
|---------|-------------|-----------------|
| APP-01 | Customer creates appointment | 201, PENDING status |
| APP-02 | Customer views own appointment | 200, appointment data |
| APP-03 | Customer cannot view another customer's appointment | 404 or 403 |
| APP-04 | Customer cannot modify another customer's appointment | 403 |
| APP-05 | Customer cannot approve appointments | 403 |
| APP-06 | Customer cannot reject appointments | 403 |
| APP-07 | Customer requests rescheduling | 200, RESCHEDULE_REQUESTED |
| APP-08 | Customer cancels own eligible appointment | 200, CANCELLED |
| APP-09 | Customer cancels another's appointment | 403 |

### 3.3 Manager Appointment Workflow Tests

| Test ID | Description | Expected Result |
|---------|-------------|-----------------|
| MGR-01 | Manager creates appointment for customer | 201, CONFIRMED |
| MGR-02 | Manager views all appointments | 200, list |
| MGR-03 | Manager approves pending appointment | 200, CONFIRMED |
| MGR-04 | Manager rejects pending appointment | 200, REJECTED |
| MGR-05 | Manager reschedules appointment | 200, CONFIRMED |
| MGR-06 | Manager cancels appointment | 200, CANCELLED |
| MGR-07 | Manager assigns eligible worker | 200, assigned_user_id set |
| MGR-08 | Manager records completion | 200, COMPLETED |
| MGR-09 | Manager records no-show | 200, NO_SHOW |

### 3.4 Worker Appointment Workflow Tests

| Test ID | Description | Expected Result |
|---------|-------------|-----------------|
| WRK-01 | Worker views assigned appointments | 200, list |
| WRK-02 | Worker cannot view another worker's appointments | 200, empty or filtered |
| WRK-03 | Worker cannot assign appointments | 403 |
| WRK-04 | Worker cannot approve/reject | 403 |
| WRK-05 | Worker completes own assigned appointment | 200, COMPLETED |
| WRK-06 | Worker completes unassigned appointment | 403 |

### 3.5 Availability & Scheduling Tests

| Test ID | Description | Expected Result |
|---------|-------------|-----------------|
| SCH-01 | Available time slot | available: true |
| SCH-02 | Overlapping confirmed appointment | available: false |
| SCH-03 | Exact same time slot | available: false |
| SCH-04 | End time before start time | 422, validation error |
| SCH-05 | Worker-specific availability conflict | available: false |
| SCH-06 | Rescheduling into occupied slot | 422, conflict error |

### 3.6 Status Lifecycle Tests (`tests/Integration/AppointmentLifecycleTest.php`)

| Test ID | Transition | Expected |
|---------|-----------|----------|
| LFC-01 | PENDING → CONFIRMED | Allowed |
| LFC-02 | PENDING → REJECTED | Allowed |
| LFC-03 | PENDING → CANCELLED | Allowed |
| LFC-04 | CONFIRMED → RESCHEDULE_REQUESTED | Allowed |
| LFC-05 | CONFIRMED → CANCELLED | Allowed |
| LFC-06 | CONFIRMED → COMPLETED | Allowed |
| LFC-07 | CONFIRMED → NO_SHOW | Allowed |
| LFC-08 | RESCHEDULE_REQUESTED → CONFIRMED | Allowed |
| LFC-09 | RESCHEDULE_REQUESTED → REJECTED | Allowed |
| LFC-10 | RESCHEDULE_REQUESTED → CANCELLED | Allowed |
| LFC-11 | INVALID transition (e.g., CANCELLED → CONFIRMED) | Rejected |

### 3.7 Appointment History Tests

| Test ID | Description | Expected |
|---------|-------------|----------|
| HST-01 | Creation recorded in history | History row exists |
| HST-02 | Approval recorded | old=PENDING, new=CONFIRMED |
| HST-03 | Rejection recorded | old=PENDING, new=REJECTED |
| HST-04 | Reschedule recorded | old/new dates preserved |
| HST-05 | Cancellation recorded | old=new status= CANCELLED |
| HST-06 | Worker assignment recorded | Reason includes worker change |
| HST-07 | Completion recorded | new=COMPLETED |
| HST-08 | No-show recorded | new=NO_SHOW |

### 3.8 Audit Logging Tests

| Test ID | Description | Expected |
|---------|-------------|----------|
| AUD-01 | Appointment creation audited | audit_logs row with APPOINTMENT_CREATE |
| AUD-02 | Approval audited | audit_logs row with APPOINTMENT_APPROVE |
| AUD-03 | Rejection audited | audit_logs row with APPOINTMENT_REJECT |
| AUD-04 | Reschedule audited | audit_logs row with APPOINTMENT_RESCHEDULE |
| AUD-05 | Cancellation audited | audit_logs row with APPOINTMENT_CANCEL |
| AUD-06 | Completion audited | audit_logs row with APPOINTMENT_COMPLETE |
| AUD-07 | No-show audited | audit_logs row with APPOINTMENT_NO_SHOW |
| AUD-08 | No secrets in audit logs | No passwords/tokens in old/new_values |
| AUD-09 | Audit records preserved after user delete | user_id set to NULL, row remains |

### 3.9 Service Management Tests

| Test ID | Description | Expected |
|---------|-------------|----------|
| SVC-01 | List services | 200, service list |
| SVC-02 | View single service | 200, service data |
| SVC-03 | Create service as manager | 201 |
| SVC-04 | Update service as manager | 200 |
| SVC-05 | Customer cannot create service | 403 |
| SVC-06 | Invalid service ID | 404 |

### 3.10 Dashboard Tests

| Test ID | Description | Expected |
|---------|-------------|----------|
| DB-01 | Customer dashboard shows own stats | appointment_stats key present |
| DB-02 | Manager dashboard shows all stats | appointment_stats + today_appointments + pending |
| DB-03 | Worker dashboard shows assigned | today_appointments + upcoming |
| DB-04 | Unauthorized role on manager dashboard | 403 |

### 3.11 Security Tests (`tests/Security/SecurityTest.php`)

| Test ID | Description | Expected |
|---------|-------------|----------|
| SEC-01 | IDOR: Access another customer's appointment | 403/404 |
| SEC-02 | SQL injection in appointment ID | 400/404 (not 500 error leak) |
| SEC-03 | XSS in appointment purpose | Stored safely, not executed |
| SEC-04 | No CSRF token on state-changing requests | Documented as risk |
| SEC-05 | Session invalidation after logout | Session cleared |
| SEC-06 | Privilege escalation via role parameter | Role restricted |
| SEC-07 | Unauthorized worker assignment | 403 |
| SEC-08 | Unauthorized status modification | 403 |
| SEC-09 | No sensitive data in error responses | No stack traces in production |
| SEC-10 | Input validation bypass | 422 for invalid data |

### 3.12 Concurrency Tests (`tests/Concurrency/ConcurrencyTest.php`)

| Test ID | Description | Expected |
|---------|-------------|----------|
| CONC-01 | Simultaneous booking same slot | Only one succeeds |
| CONC-02 | Race condition on status change | Consistent state |

---

## 4. Test Data Management

### Test User Creation
Each test creates its own test users via `createTestUser()` helper:
- Unique username (with `uniqid()`)
- Role-specific (CUSTOMER, MANAGER, WORKER)
- Active status

### Test Cleanup
All tests must clean up:
- Delete appointment_status_history for test appointments
- Delete test appointments
- Delete test services
- Delete test users

**No existing user data is deleted or modified.**

### Transaction Safety
All mutating operations use `beginTransaction()`/`commit()`/`rollBack()` to ensure consistency.

---

## 5. Classification Definitions

| Status | Meaning |
|--------|---------|
| PASS | Test executed successfully, expected behavior observed |
| FAIL | Test executed, actual behavior differs from expected |
| BLOCKED | Test cannot be executed (missing dependency, defect) |
| NOT TESTED | Test case identified but not yet executed |

---

## 6. Execution Instructions

```bash
# Run all tests
php tests/TestRunner.php

# Run specific test class
php tests/TestRunner.php Functional/AuthTest.php
```

---

## 7. Known Limitations

- No PHPUnit installed; using lightweight TestRunner
- Tests run against development database (with cleanup)
- Concurrency tests are simulated (not true parallel execution)
- No CSRF protection exists (documented as security risk)
- No rate limiting on authentication endpoints
