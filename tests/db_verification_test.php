<?php

declare(strict_types=1);

/**
 * CraftFlow Database Verification Test
 *
 * Verifies:
 * 1. All 11 approved tables exist (8 core + 3 appointment)
 * 2. Primary keys work
 * 3. Foreign keys work
 * 4. Unique constraints reject duplicates
 * 5. Required (NOT NULL) fields reject NULL
 * 6. Invalid relationships rejected by FK
 * 7. CHECK constraints reject invalid data
 * 8. Audit log records can be inserted (including appointment actions)
 * 9. Audit records remain (user_id -> NULL) after user deletion
 * 10. Doctrine DBAL can query the created tables
 * 11. Indexes exist
 *
 * Run: php tests/db_verification_test.php
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../backend/config/app.php';

use App\Core\Database;

$databaseConfig = require __DIR__ . '/../backend/config/database.php';

$pass = 0;
$fail = 0;

function note(string $msg): void {
    echo "  [INFO] $msg\n";
}
function pass(string $msg): void {
    global $pass;
    $pass++;
    echo "  [PASS] $msg\n";
}
function fail(string $msg): void {
    global $fail;
    $fail++;
    echo "  [FAIL] $msg\n";
}

try {
    $conn = Database::connect($databaseConfig);
    echo "Connected to database: " . $conn->getDatabase() . "\n";
    echo "Server version: " . $conn->getServerVersion() . "\n\n";
} catch (\Throwable $e) {
    echo "[FATAL] Could not connect: " . $e->getMessage() . "\n";
    exit(1);
}

// ---------------------------------------------------------------------------
// 1. All tables exist
// ---------------------------------------------------------------------------
echo "=== Test 1: All approved tables exist ===\n";
$expectedTables = [
    'users', 'orders', 'materials', 'stock_transactions',
    'production_tasks', 'payments', 'notifications', 'audit_logs',
    'services', 'appointments', 'appointment_status_history',
];
$actualTables = $conn->fetchAllAssociative("SHOW TABLES");
$actualTableNames = [];
foreach ($actualTables as $row) {
    $actualTableNames[] = reset($row);
}
foreach ($expectedTables as $table) {
    if (in_array($table, $actualTableNames, true)) {
        pass("Table '$table' exists");
    } else {
        fail("Table '$table' MISSING");
    }
}
echo "\n";

// ---------------------------------------------------------------------------
// 2. Primary keys work
// ---------------------------------------------------------------------------
echo "=== Test 2: Primary keys work ===\n";
try {
    $conn->executeStatement(
        "INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)",
        ['Consultation', 'Initial project consultation', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    pass("Inserted service with auto-increment PK service_id = $serviceId");

    $conn->executeStatement(
        "INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)",
        ['Manager Test', 'mgr_test2', 'mgr2@example.com', 'hash', 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');

    $conn->executeStatement(
        "INSERT INTO users (full_name, username, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?)",
        ['Worker Test 2', 'wrk_test2', 'hash', 'WORKER', 'ACTIVE']
    );
    $workerId = (int) $conn->lastInsertId('users');

    $conn->executeStatement(
        "INSERT INTO users (full_name, username, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?)",
        ['Customer Test 2', 'cust_test2', 'hash', 'CUSTOMER', 'ACTIVE']
    );
    $customerId = (int) $conn->lastInsertId('users');

    $conn->executeStatement(
        "INSERT INTO appointments (customer_id, service_id, assigned_user_id, created_by,
             creation_source, appointment_date, start_time, end_time, purpose, description, status)
         VALUES (?, ?, NULL, ?, 'CUSTOMER', ?, '09:00:00', '10:00:00', 'Test consultation', 'Test desc', 'PENDING')",
        [$customerId, $serviceId, $managerId, '2027-01-15']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    pass("Inserted appointment with auto-increment PK id = $appointmentId");

    $conn->executeStatement(
        "INSERT INTO appointment_status_history (appointment_id, changed_by, old_status, new_status, change_reason)
         VALUES (?, ?, 'PENDING', 'CONFIRMED', 'Approved by manager')",
        [$appointmentId, $managerId]
    );
    $historyId = (int) $conn->lastInsertId('appointment_status_history');
    pass("Inserted status history with auto-increment PK id = $historyId");
} catch (\Throwable $e) {
    fail("PK insert failed: " . $e->getMessage());
}
echo "\n";

// ---------------------------------------------------------------------------
// 3. Unique constraint rejects duplicate service_name
// ---------------------------------------------------------------------------
echo "=== Test 3: Unique constraint / service_name ===\n";
// Note: service_name is not UNIQUE in schema; username is. Test username uniqueness instead.
try {
    $conn->executeStatement(
        "INSERT INTO users (full_name, username, password_hash, role, account_status)
         VALUES (?, 'mgr_test2', 'hash', 'CUSTOMER', 'ACTIVE')",
        ['Dup User']
    );
    fail("Duplicate username was accepted (should have been rejected)");
} catch (\Throwable $e) {
    pass("Duplicate username rejected: " . $e->getMessage());
}
echo "\n";

// ---------------------------------------------------------------------------
// 4. NOT NULL rejects missing required field
// ---------------------------------------------------------------------------
echo "=== Test 4: NOT NULL rejects missing required field ===\n";
try {
    $conn->executeStatement(
        "INSERT INTO appointments (customer_id, service_id, created_by, creation_source,
             appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, 'CUSTOMER', '2027-01-15', '09:00:00', '10:00:00', NULL, 'PENDING')",
        [$customerId, $serviceId, $managerId]
    );
    fail("NULL purpose was accepted (should have been rejected)");
} catch (\Throwable $e) {
    pass("NULL purpose rejected: " . $e->getMessage());
}
echo "\n";

// ---------------------------------------------------------------------------
// 5. CHECK constraints reject invalid data
// ---------------------------------------------------------------------------
echo "=== Test 5: CHECK constraints reject invalid data ===\n";

// 5a. end_time must be after start_time
try {
    $conn->executeStatement(
        "INSERT INTO appointments (customer_id, service_id, created_by, creation_source,
             appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, 'CUSTOMER', '2027-01-15', '10:00:00', '09:00:00', 'Bad time', 'PENDING')",
        [$customerId, $serviceId, $managerId]
    );
    fail("end_time before start_time accepted (CHECK should reject)");
} catch (\Throwable $e) {
    pass("appointments end_time < start_time rejected: " . $e->getMessage());
}

// 5b. Invalid status value
try {
    $conn->executeStatement(
        "INSERT INTO appointments (customer_id, service_id, created_by, creation_source,
             appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, 'CUSTOMER', '2027-01-15', '09:00:00', '10:00:00', 'Bad status', 'INVALID_STATUS')",
        [$customerId, $serviceId, $managerId]
    );
    fail("Invalid status accepted (CHECK should reject)");
} catch (\Throwable $e) {
    pass("appointments invalid status rejected: " . $e->getMessage());
}

// 5c. Invalid creation_source
try {
    $conn->executeStatement(
        "INSERT INTO appointments (customer_id, service_id, created_by, creation_source,
             appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, 'SYSTEM', '2027-01-15', '09:00:00', '10:00:00', 'Bad source', 'PENDING')",
        [$customerId, $serviceId, $managerId]
    );
    fail("Invalid creation_source accepted (CHECK should reject)");
} catch (\Throwable $e) {
    pass("appointments invalid creation_source rejected: " . $e->getMessage());
}

// 5d. Service duration must be positive
try {
    $conn->executeStatement(
        "INSERT INTO services (service_name, duration_minutes, is_active)
         VALUES ('Bad Service', 0, true)",
    );
    fail("duration_minutes = 0 accepted (CHECK should reject)");
} catch (\Throwable $e) {
    pass("services duration_minutes = 0 rejected: " . $e->getMessage());
}
echo "\n";

// ---------------------------------------------------------------------------
// 6. Invalid relationships rejected by FK
// ---------------------------------------------------------------------------
echo "=== Test 6: Invalid relationships rejected by FK ===\n";
try {
    $conn->executeStatement(
        "INSERT INTO appointments (customer_id, service_id, created_by, creation_source,
             appointment_date, start_time, end_time, purpose, status)
         VALUES (99999, ?, ?, 'CUSTOMER', '2027-01-15', '09:00:00', '10:00:00', 'Orphan', 'PENDING')",
        [$serviceId, $managerId]
    );
    fail("appointment with nonexistent customer accepted (FK should reject)");
} catch (\Throwable $e) {
    pass("appointment with nonexistent customer rejected: " . $e->getMessage());
}

try {
    $conn->executeStatement(
        "INSERT INTO appointment_status_history (appointment_id, old_status, new_status)
         VALUES (99999, 'PENDING', 'CONFIRMED')",
    );
    fail("status history with nonexistent appointment accepted (FK should reject)");
} catch (\Throwable $e) {
    pass("appointment_status_history with nonexistent appointment rejected: " . $e->getMessage());
}
echo "\n";

// ---------------------------------------------------------------------------
// 7. Audit log records can be inserted (including appointment actions)
// ---------------------------------------------------------------------------
echo "=== Test 7: Audit log records can be inserted ===\n";
try {
    $conn->executeStatement(
        "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
         VALUES (?, 'APPOINTMENT_CREATE', 'appointment', ?, NULL, ?, ?, ?)",
        [$managerId, $appointmentId, json_encode(['status' => 'PENDING']), '127.0.0.1', 'TestAgent/1.0']
    );
    $auditId = (int) $conn->lastInsertId('audit_logs');
    pass("Audit log inserted with id = $auditId and action = APPOINTMENT_CREATE");

    // Test another appointment action
    $conn->executeStatement(
        "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
         VALUES (?, 'APPOINTMENT_APPROVE', 'appointment', ?, ?, ?, ?, ?)",
        [$managerId, $appointmentId, json_encode(['status' => 'PENDING']), json_encode(['status' => 'CONFIRMED']), '127.0.0.1', 'TestAgent/1.0']
    );
    pass("Audit log inserted with action = APPOINTMENT_APPROVE");
} catch (\Throwable $e) {
    fail("Audit log insert failed: " . $e->getMessage());
}
echo "\n";

// ---------------------------------------------------------------------------
// 8. Audit records remain (user_id -> NULL) after user deletion
// ---------------------------------------------------------------------------
echo "=== Test 8: Audit records preserved after user deletion ===\n";
try {
    // Create a separate test user with no dependent appointments, add audit records, then delete.
    $conn->executeStatement(
        "INSERT INTO users (full_name, username, password_hash, role, account_status)
         VALUES (?, 'audit_test_user', 'hash', 'CUSTOMER', 'ACTIVE')",
        ['Audit Test User']
    );
    $auditUserId = (int) $conn->lastInsertId('users');

    $conn->executeStatement(
        "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
         VALUES (?, 'APPOINTMENT_CREATE', 'appointment', ?, NULL, ?, ?, ?)",
        [$auditUserId, $appointmentId, json_encode(['status' => 'PENDING']), '127.0.0.1', 'TestAgent/1.0']
    );

    $conn->executeStatement("DELETE FROM users WHERE user_id = ?", [$auditUserId]);
    $preserved = (int) $conn->fetchOne(
        "SELECT COUNT(*) FROM audit_logs WHERE user_id IS NULL AND action = 'APPOINTMENT_CREATE' AND entity_type = 'appointment'"
    );
    if ($preserved >= 1) {
        pass("Audit records preserved after user deletion (user_id set to NULL), preserved count = $preserved");
    } else {
        fail("Audit record was deleted or not preserved after user deletion");
    }
    $userGone = (int) $conn->fetchOne("SELECT COUNT(*) FROM users WHERE user_id = ?", [$auditUserId]);
    if ($userGone === 0) {
        pass("User record deleted from users table");
    } else {
        fail("User record still exists after delete");
    }
} catch (\Throwable $e) {
    fail("User delete / audit preserve test error: " . $e->getMessage());
}
echo "\n";

// ---------------------------------------------------------------------------
// 9. Doctrine DBAL queries relationships (appointment tables)
// ---------------------------------------------------------------------------
echo "=== Test 9: Doctrine DBAL queries appointment relationships ===\n";
$joined = $conn->fetchAllAssociative(
    "SELECT a.id, u.full_name AS customer, s.service_name, a.status, a.appointment_date, a.start_time
     FROM appointments a
     JOIN users u ON a.customer_id = u.user_id
     JOIN services s ON a.service_id = s.service_id
     WHERE a.status = 'PENDING'"
);
note("Pending appointments joined with customers/services: " . count($joined));

$history = $conn->fetchAllAssociative(
    "SELECT h.old_status, h.new_status, h.change_reason, h.created_at
     FROM appointment_status_history h
     WHERE h.appointment_id = ?",
    [$appointmentId]
);
note("Status history records for appointment_id=$appointmentId: " . count($history));

$workerAppts = $conn->fetchAllAssociative(
    "SELECT a.id, a.purpose, a.status
     FROM appointments a
     WHERE a.assigned_user_id = ?",
    [$workerId]
);
note("Appointments assigned to worker_id=$workerId: " . count($workerAppts));

pass("Doctrine DBAL can query appointment tables and traverse FK relationships");
echo "\n";

// ---------------------------------------------------------------------------
// 10. Indexes exist on new tables
// ---------------------------------------------------------------------------
echo "=== Test 10: Indexes exist on new tables ===\n";
foreach (['appointments', 'services', 'appointment_status_history'] as $table) {
    $indexes = $conn->fetchAllAssociative("SHOW INDEX FROM $table");
    $indexNames = array_unique(array_map(fn($r) => $r['Key_name'], $indexes));
    if (in_array('PRIMARY', $indexNames, true)) {
        pass("Index 'PRIMARY' exists on $table");
    } else {
        fail("Index 'PRIMARY' MISSING on $table");
    }
}

$apptIndexes = ['idx_appointments_customer', 'idx_appointments_status', 'idx_appointments_date'];
foreach ($apptIndexes as $idx) {
    $indexes = $conn->fetchAllAssociative("SHOW INDEX FROM appointments");
    $indexNames = array_unique(array_map(fn($r) => $r['Key_name'], $indexes));
    if (in_array($idx, $indexNames, true)) {
        pass("Index '$idx' exists on appointments");
    } else {
        fail("Index '$idx' MISSING on appointments");
    }
}
echo "\n";

// ---------------------------------------------------------------------------
// Summary
// ---------------------------------------------------------------------------
echo "========================================\n";
echo "RESULTS: $pass passed, $fail failed\n";
echo "========================================\n";

exit($fail > 0 ? 1 : 0);
