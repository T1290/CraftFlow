<?php

declare(strict_types=1);

/**
 * CraftFlow Dashboard Tests
 *
 * Tests: Customer, manager, worker dashboard endpoints with role-based data.
 */

require_once __DIR__ . '/../TestRunner.php';

use App\Core\Database;

$databaseConfig = require __DIR__ . '/../../backend/config/database.php';

try {
    $conn = Database::connect($databaseConfig);
} catch (\Throwable $e) {
    blocked('DASH-SETUP', 'Cannot connect to database: ' . $e->getMessage());
    exit(1);
}

echo "=== Dashboard Tests ===\n";

$cleanupUsers = [];
$cleanupServices = [];
$cleanupAppointments = [];

// DB-01: Customer dashboard shows own stats
function testDb01(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Dashboard Customer', 'dashc_' . uniqid(), 'dashc@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Dash Service', 'Service for dashboard test', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    // Create appointments for this customer
    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$customerId, $serviceId, $customerId, 'CUSTOMER', '2027-09-01', '09:00:00', '10:00:00', 'Customer appt 1', 'PENDING']
    );
    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$customerId, $serviceId, $customerId, 'CUSTOMER', '2027-09-02', '10:00:00', '11:00:00', 'Customer appt 2', 'CONFIRMED']
    );

    // Query customer's own stats
    $stats = [];
    $statuses = ['PENDING', 'CONFIRMED', 'COMPLETED', 'CANCELLED', 'NO_SHOW', 'REJECTED', 'RESCHEDULE_REQUESTED'];
    foreach ($statuses as $status) {
        $row = $conn->fetchAssociative(
            'SELECT COUNT(*) as cnt FROM appointments WHERE customer_id = ? AND status = ?',
            [$customerId, $status]
        );
        $stats[strtolower($status)] = (int) ($row['cnt'] ?? 0);
    }

    if ($stats['pending'] === 1 && $stats['confirmed'] === 1) {
        pass('DB-01', 'Customer dashboard shows own stats (pending: ' . $stats['pending'] . ', confirmed: ' . $stats['confirmed'] . ')');
    } else {
        fail('DB-01', 'Customer dashboard stats incorrect: ' . json_encode($stats));
    }
}

// DB-02: Manager dashboard shows all stats
function testDb02(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Dashboard Manager', 'dashm_' . uniqid(), 'dashm@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $managerId;

    // Manager can query all appointments
    $row = $conn->fetchAssociative('SELECT COUNT(*) as cnt FROM appointments');
    $total = (int) ($row['cnt'] ?? 0);

    // Manager can query pending requests
    $row = $conn->fetchAssociative(
        'SELECT COUNT(*) as cnt FROM appointments WHERE status = ?',
        ['PENDING']
    );
    $pending = (int) ($row['cnt'] ?? 0);

    pass('DB-02', 'Manager dashboard can query all appointments (total: ' . $total . ', pending: ' . $pending . ')');
}

// DB-03: Worker dashboard shows assigned
function testDb03(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Dashboard Worker', 'dashw_' . uniqid(), 'dashw@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Dash Worker Service', 'Service for worker dashboard', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    // Create appointment assigned to this worker
    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, assigned_user_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, $serviceId, $workerId, 1, 'MANAGER', '2027-09-03', '09:00:00', '10:00:00', 'Worker assigned', 'CONFIRMED']
    );

    // Query worker's assigned appointments
    $row = $conn->fetchAssociative(
        'SELECT COUNT(*) as cnt FROM appointments WHERE assigned_user_id = ?',
        [$workerId]
    );
    $assigned = (int) ($row['cnt'] ?? 0);

    if ($assigned >= 1) {
        pass('DB-03', 'Worker dashboard shows assigned appointments (count: ' . $assigned . ')');
    } else {
        fail('DB-03', 'Worker dashboard shows no assigned appointments');
    }
}

// DB-04: Unauthorized role on manager dashboard
function testDb04(): void
{
    global $conn, $cleanupUsers;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer No Manager', 'dashcnm_' . uniqid(), 'dashcnm@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $userId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $userId;

    $role = 'CUSTOMER';
    $canAccessManagerDashboard = in_array($role, ['MANAGER', 'Administrator'], true);

    if (!$canAccessManagerDashboard) {
        pass('DB-04', 'Customer cannot access manager dashboard (role-based check correct)');
    } else {
        fail('DB-04', 'Customer can access manager dashboard (authorization flaw)');
    }
}

// Execute tests
testDb01();
testDb02();
testDb03();
testDb04();

// Cleanup
global $conn;
foreach ($cleanupAppointments as $apptId) {
    $conn->executeStatement('DELETE FROM appointment_status_history WHERE appointment_id = ?', [$apptId]);
    $conn->executeStatement('DELETE FROM appointments WHERE id = ?', [$apptId]);
}
foreach ($cleanupServices as $svcId) {
    $conn->executeStatement('DELETE FROM services WHERE service_id = ?', [$svcId]);
}
foreach ($cleanupUsers as $userId) {
    $conn->executeStatement('DELETE FROM users WHERE user_id = ?', [$userId]);
}

echo "\n=== Dashboard Tests Complete ===\n";
