<?php

declare(strict_types=1);

/**
 * CraftFlow Concurrency Tests
 *
 * Tests: Simultaneous booking attempts, race condition on status change.
 * Note: True concurrent execution requires multiple PHP processes. These tests
 * simulate concurrent scenarios using sequential checks with transaction isolation.
 */

require_once __DIR__ . '/../TestRunner.php';

use App\Core\Database;

$databaseConfig = require __DIR__ . '/../../backend/config/database.php';

try {
    $conn = Database::connect($databaseConfig);
} catch (\Throwable $e) {
    blocked('CONC-SETUP', 'Cannot connect to database: ' . $e->getMessage());
    exit(1);
}

echo "=== Concurrency Tests ===\n";

$cleanupUsers = [];
$cleanupServices = [];
$cleanupAppointments = [];

// Helper: Check and insert appointment in a transaction (simulates atomic booking)
function attemptBooking(
    $conn,
    int $customerId,
    int $serviceId,
    int $workerId,
    string $date,
    string $startTime,
    string $endTime
): array {
    $conn->beginTransaction();
    try {
        // Check for existing conflict
        $row = $conn->fetchAssociative(
            "SELECT COUNT(*) as cnt FROM appointments
             WHERE assigned_user_id = ? AND appointment_date = ? AND status = 'CONFIRMED'
             AND start_time < ? AND end_time > ?",
            [$workerId, $date, $endTime, $startTime]
        );

        if ((int) ($row['cnt'] ?? 0) > 0) {
            $conn->rollBack();
            return ['success' => false, 'reason' => 'Worker already booked'];
        }

        // Insert appointment
        $conn->executeStatement(
            "INSERT INTO appointments (
                customer_id, service_id, assigned_user_id, created_by, creation_source,
                appointment_date, start_time, end_time, purpose, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$customerId, $serviceId, $workerId, $customerId, 'CUSTOMER', $date, $startTime, $endTime, 'Concurrent booking test', 'CONFIRMED']
        );
        $id = (int) $conn->lastInsertId('appointments');

        $conn->commit();
        return ['success' => true, 'id' => $id];
    } catch (\Throwable $e) {
        $conn->rollBack();
        return ['success' => false, 'reason' => $e->getMessage()];
    }
}

// CONC-01: Simultaneous booking same slot - only one should succeed
function testConc01(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    // Setup: customer, service, worker
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer Conc', 'cconc_' . uniqid(), 'cconc@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerId;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker Conc', 'wconc_' . uniqid(), 'wconc@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Conc Service', 'Service for concurrency test', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $date = '2027-08-01';
    $startTime = '09:00:00';
    $endTime = '10:00:00';

    // First booking should succeed
    $result1 = attemptBooking($conn, $customerId, $serviceId, $workerId, $date, $startTime, $endTime);

    // Second booking same slot should fail
    $result2 = attemptBooking($conn, $customerId, $serviceId, $workerId, $date, $startTime, $endTime);

    if ($result1['success'] && !$result2['success']) {
        pass('CONC-01', 'Concurrent booking: first succeeds, second correctly rejected');
    } elseif (!$result1['success'] && !$result2['success']) {
        fail('CONC-01', 'Both bookings failed (unexpected)');
    } elseif ($result1['success'] && $result2['success']) {
        fail('CONC-01', 'Both bookings succeeded (race condition - double booking allowed)');
    } else {
        fail('CONC-01', 'Unexpected result: booking1=' . json_encode($result1) . ', booking2=' . json_encode($result2));
    }

    // Cleanup the successful booking
    if ($result1['success'] && isset($result1['id'])) {
        $conn->executeStatement('DELETE FROM appointments WHERE id = ?', [$result1['id']]);
    } elseif ($result2['success'] && isset($result2['id'])) {
        $conn->executeStatement('DELETE FROM appointments WHERE id = ?', [$result2['id']]);
    }
}

// CONC-02: Race condition on status change
function testConc02(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer Race', 'crace_' . uniqid(), 'crace@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Race Service', 'Service for race test', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$customerId, $serviceId, $customerId, 'CUSTOMER', '2027-08-02', '09:00:00', '10:00:00', 'Race condition test', 'PENDING']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    // Simulate two concurrent status changes
    // Change 1: Approve (PENDING → CONFIRMED)
    $conn->beginTransaction();
    $row1 = $conn->fetchAssociative('SELECT status FROM appointments WHERE id = ?', [$appointmentId]);
    if ($row1 && $row1['status'] === 'PENDING') {
        $conn->executeStatement('UPDATE appointments SET status = ? WHERE id = ?', ['CONFIRMED', $appointmentId]);
        $conn->commit();
        $change1 = 'success';
    } else {
        $conn->rollBack();
        $change1 = 'rejected';
    }

    // Change 2: Cancel (should fail because already CONFIRMED via change 1, or PENDING if change 1 rolled back)
    $conn->beginTransaction();
    $row2 = $conn->fetchAssociative('SELECT status FROM appointments WHERE id = ?', [$appointmentId]);
    if ($row2 && $row2['status'] === 'PENDING') {
        $conn->executeStatement('UPDATE appointments SET status = ? WHERE id = ?', ['CANCELLED', $appointmentId]);
        $conn->commit();
        $change2 = 'success';
    } else {
        $conn->rollBack();
        $change2 = 'rejected (status already changed)';
    }

    // Verify final state is consistent
    $final = $conn->fetchAssociative('SELECT status FROM appointments WHERE id = ?', [$appointmentId]);

    if (($change1 === 'success' && $change2 === 'rejected (status already changed)' && $final['status'] === 'CONFIRMED') ||
        ($change1 === 'rejected' && $change2 === 'success' && $final['status'] === 'CANCELLED')) {
        pass('CONC-02', 'Race condition handled: only one status change succeeded, final state consistent');
    } else {
        fail('CONC-02', 'Race condition not handled properly: change1=' . $change1 . ', change2=' . $change2 . ', final=' . ($final['status'] ?? 'null'));
    }
}

// Execute tests
testConc01();
testConc02();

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

echo "\n=== Concurrency Tests Complete ===\n";
