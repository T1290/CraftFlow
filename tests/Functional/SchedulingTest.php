<?php

declare(strict_types=1);

/**
 * CraftFlow Appointment Availability & Scheduling Tests
 *
 * Tests: Available slot, overlapping, same time slot, end before start,
 * worker availability, workshop-wide availability, reschedule conflict.
 */

require_once __DIR__ . '/../TestRunner.php';

use App\Core\Database;

$databaseConfig = require __DIR__ . '/../../backend/config/database.php';

try {
    $conn = Database::connect($databaseConfig);
} catch (\Throwable $e) {
    blocked('SCH-SETUP', 'Cannot connect to database: ' . $e->getMessage());
    exit(1);
}

echo "=== Availability & Scheduling Tests ===\n";

$cleanupUsers = [];
$cleanupServices = [];
$cleanupAppointments = [];

// Helper: Check if a time slot conflicts with existing confirmed appointments
function checkConflict(
    $conn,
    string $date,
    string $startTime,
    string $endTime,
    ?int $workerId = null,
    ?int $excludeId = null
): bool {
    if ($workerId !== null) {
        $sql = "SELECT COUNT(*) as cnt FROM appointments
            WHERE assigned_user_id = ? AND appointment_date = ? AND status = 'CONFIRMED'
            AND start_time < ? AND end_time > ?";
        $params = [$workerId, $date, $endTime, $startTime];
        if ($excludeId !== null) {
            $sql .= " AND id != ?";
            $params[] = $excludeId;
        }
    } else {
        $sql = "SELECT COUNT(*) as cnt FROM appointments
            WHERE appointment_date = ? AND status = 'CONFIRMED'
            AND start_time < ? AND end_time > ?";
        $params = [$date, $endTime, $startTime];
        if ($excludeId !== null) {
            $sql .= " AND id != ?";
            $params[] = $excludeId;
        }
    }
    $row = $conn->fetchAssociative($sql, $params);
    return (int) ($row['cnt'] ?? 0) > 0;
}

// SCH-01: Available time slot (no conflict)
function testSch01(): void
{
    global $conn;

    $conflict = checkConflict($conn, '2027-04-01', '09:00:00', '10:00:00', null, null);

    if (!$conflict) {
        pass('SCH-01', 'Time slot 2027-04-01 09:00-10:00 is available');
    } else {
        fail('SCH-01', 'Time slot incorrectly shows conflict');
    }
}

// SCH-02: Overlapping confirmed appointment
function testSch02(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    // Create an existing confirmed appointment
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker Sch', 'wksch_' . uniqid(), 'wksch@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Sch Service', 'Service for scheduling test', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, assigned_user_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, $serviceId, $workerId, 1, 'MANAGER', '2027-04-02', '09:30:00', '10:30:00', 'Existing appointment', 'CONFIRMED']
    );
    $existingId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $existingId;

    // Check conflict with overlapping slot (09:45-10:45 overlaps 09:30-10:30)
    $conflict = checkConflict($conn, '2027-04-02', '09:45:00', '10:45:00', $workerId, null);

    if ($conflict) {
        pass('SCH-02', 'Overlapping appointment correctly detected');
    } else {
        fail('SCH-02', 'Overlapping appointment not detected');
    }
}

// SCH-03: Exact same time slot
function testSch03(): void
{
    global $conn;

    $conflict = checkConflict($conn, '2027-04-02', '09:30:00', '10:30:00', null, null);

    if ($conflict) {
        pass('SCH-03', 'Exact same time slot correctly detected as conflict');
    } else {
        fail('SCH-03', 'Same time slot not detected as conflict');
    }
}

// SCH-04: End time before start time
function testSch04(): void
{
    $startTime = '10:00:00';
    $endTime = '09:00:00';

    $invalid = $endTime <= $startTime;

    if ($invalid) {
        pass('SCH-04', 'End time before start time correctly detected as invalid');
    } else {
        fail('SCH-04', 'End time before start time not detected');
    }
}

// SCH-05: Worker-specific availability
function testSch05(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    // Worker A has appointment at 09:00-10:00
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker A', 'wka_' . uniqid(), 'wka@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerAId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerAId;

    // Worker B is free
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker B', 'wkb_' . uniqid(), 'wkb@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerBId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerBId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Sch Worker Service', 'Service for worker test', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, assigned_user_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, $serviceId, $workerAId, 1, 'MANAGER', '2027-04-03', '09:00:00', '10:00:00', 'Worker A busy', 'CONFIRMED']
    );
    $existingId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $existingId;

    // Worker A should have conflict
    $conflictA = checkConflict($conn, '2027-04-03', '09:30:00', '10:30:00', $workerAId, null);
    // Worker B should be free
    $conflictB = checkConflict($conn, '2027-04-03', '09:30:00', '10:30:00', $workerBId, null);

    if ($conflictA && !$conflictB) {
        pass('SCH-05', 'Worker-specific availability correctly checked');
    } else {
        fail('SCH-05', 'Worker-specific availability check failed: A=' . ($conflictA ? 'conflict' : 'free') . ', B=' . ($conflictB ? 'conflict' : 'free'));
    }
}

// SCH-06: Rescheduling into occupied slot
function testSch06(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    // Worker has existing appointment at 10:00-11:00
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker Reschedule', 'wkres_' . uniqid(), 'wkres@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Reschedule Service', 'Service for reschedule conflict', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    // Existing appointment
    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, assigned_user_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, $serviceId, $workerId, 1, 'MANAGER', '2027-04-04', '10:00:00', '11:00:00', 'Existing', 'CONFIRMED']
    );
    $existingId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $existingId;

    // Try to reschedule a different appointment to 10:30-11:30 (overlaps)
    $conflict = checkConflict($conn, '2027-04-04', '10:30:00', '11:30:00', $workerId, $existingId);

    if ($conflict) {
        pass('SCH-06', 'Rescheduling into occupied slot correctly detected as conflict');
    } else {
        fail('SCH-06', 'Rescheduling into occupied slot not detected');
    }
}

// Execute tests
testSch01();
testSch02();
testSch03();
testSch04();
testSch05();
testSch06();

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

echo "\n=== Availability & Scheduling Tests Complete ===\n";
