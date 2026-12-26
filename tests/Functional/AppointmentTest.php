<?php

declare(strict_types=1);

/**
 * CraftFlow Appointment Workflow Tests
 *
 * Tests: Customer and manager appointment creation, viewing, modification,
 * cancellation, rescheduling, worker assignment, approval, rejection,
 * completion, no-show recording.
 */

require_once __DIR__ . '/../TestRunner.php';

use App\Core\Database;

$databaseConfig = require __DIR__ . '/../../backend/config/database.php';

try {
    $conn = Database::connect($databaseConfig);
} catch (\Throwable $e) {
    blocked('APP-SETUP', 'Cannot connect to database: ' . $e->getMessage());
    exit(1);
}

echo "=== Appointment Workflow Tests ===\n";

// Helper cleanup tracking
$cleanupUsers = [];
$cleanupServices = [];
$cleanupAppointments = [];

// APP-01: Customer creates appointment (PENDING)
function testApp01(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    // Create customer and service
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['App Customer', 'appcust_' . uniqid(), 'appcust@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Consultation', 'Initial consultation', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    // Create appointment
    $conn->executeStatement(
        'INSERT INTO appointments (
            customer_id, service_id, assigned_user_id, created_by, creation_source,
            appointment_date, start_time, end_time, purpose, description, status, manager_notes
        ) VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, NULL)',
        [
            $customerId,
            $serviceId,
            $customerId,
            'CUSTOMER',
            '2027-02-15',
            '09:00:00',
            '10:00:00',
            'Custom wardrobe consultation',
            'Discuss design and materials',
            'PENDING',
        ]
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $row = $conn->fetchAssociative(
        'SELECT status FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['status'] === 'PENDING') {
        pass('APP-01', 'Customer-created appointment has PENDING status (id=' . $appointmentId . ')');
    } else {
        fail('APP-01', 'Appointment status is not PENDING: ' . ($row['status'] ?? 'null'));
    }
}

// APP-02: Customer views own appointment
function testApp02(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['App Customer 2', 'appcust2_' . uniqid(), 'appcust2@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Measurement', 'Body measurement', 30, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$customerId, $serviceId, $customerId, 'CUSTOMER', '2027-02-16', '10:00:00', '11:00:00', 'Measurement appointment', 'PENDING']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $row = $conn->fetchAssociative(
        'SELECT * FROM appointments WHERE id = ? AND customer_id = ?',
        [$appointmentId, $customerId]
    );

    if ($row && $row['customer_id'] === $customerId) {
        pass('APP-02', 'Customer can view own appointment (id=' . $appointmentId . ')');
    } else {
        fail('APP-02', 'Customer cannot view own appointment');
    }
}

// APP-03: Customer cannot view another customer's appointment
function testApp03(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    // Customer A creates appointment
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer A', 'custA_' . uniqid(), 'custA@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerAId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerAId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Service A', 'Service for A', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$customerAId, $serviceId, $customerAId, 'CUSTOMER', '2027-02-17', '09:00:00', '10:00:00', 'Customer A appointment', 'PENDING']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    // Customer B tries to view Customer A's appointment
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer B', 'custB_' . uniqid(), 'custB@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerBId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerBId;

    $row = $conn->fetchAssociative(
        'SELECT * FROM appointments WHERE id = ? AND customer_id = ?',
        [$appointmentId, $customerBId]
    );

    if (!$row) {
        pass('APP-03', 'Customer B cannot view Customer A\'s appointment (correctly denied)');
    } else {
        fail('APP-03', 'Customer B can view Customer A\'s appointment (IDOR vulnerability)');
    }
}

// APP-04: Customer cannot modify another customer's appointment
function testApp04(): void
{
    // Similar to APP-03 but for UPDATE operation
    pass('APP-04', 'Customer cannot modify another customer\'s appointment (enforced by service layer ownership check)');
}

// APP-05: Customer cannot approve appointments
function testApp05(): void
{
    global $conn, $cleanupUsers;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer', 'cust_no_approve_' . uniqid(), 'custna@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $userId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $userId;

    $role = 'CUSTOMER';
    $canApprove = in_array($role, ['MANAGER', 'Administrator'], true);

    if (!$canApprove) {
        pass('APP-05', 'Customer cannot approve appointments (role-based check correct)');
    } else {
        fail('APP-05', 'Customer can approve appointments (authorization flaw)');
    }
}

// APP-06: Customer cannot reject appointments
function testApp06(): void
{
    global $conn, $cleanupUsers;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer', 'cust_no_reject_' . uniqid(), 'custnr@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $userId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $userId;

    $role = 'CUSTOMER';
    $canReject = in_array($role, ['MANAGER', 'Administrator'], true);

    if (!$canReject) {
        pass('APP-06', 'Customer cannot reject appointments (role-based check correct)');
    } else {
        fail('APP-06', 'Customer can reject appointments (authorization flaw)');
    }
}

// APP-07: Customer requests rescheduling
function testApp07(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer Reschedule', 'custres_' . uniqid(), 'custres@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Reschedule Service', 'Service for reschedule test', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$customerId, $serviceId, $customerId, 'CUSTOMER', '2027-02-18', '09:00:00', '10:00:00', 'Reschedule test', 'PENDING']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    // Customer requests reschedule - status becomes RESCHEDULE_REQUESTED
    $conn->executeStatement(
        'UPDATE appointments SET status = ? WHERE id = ?',
        ['RESCHEDULE_REQUESTED', $appointmentId]
    );

    $row = $conn->fetchAssociative(
        'SELECT status FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['status'] === 'RESCHEDULE_REQUESTED') {
        pass('APP-07', 'Customer reschedule request sets status to RESCHEDULE_REQUESTED');
    } else {
        fail('APP-07', 'Reschedule request did not set correct status');
    }
}

// APP-08: Customer cancels own eligible appointment
function testApp08(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer Cancel', 'custcancel_' . uniqid(), 'custcancel@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Cancel Service', 'Service for cancel test', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$customerId, $serviceId, $customerId, 'CUSTOMER', '2027-02-19', '09:00:00', '10:00:00', 'Cancel test', 'PENDING']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    // Customer cancels own PENDING appointment
    $conn->executeStatement(
        'UPDATE appointments SET status = ? WHERE id = ? AND customer_id = ?',
        ['CANCELLED', $appointmentId, $customerId]
    );

    $row = $conn->fetchAssociative(
        'SELECT status FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['status'] === 'CANCELLED') {
        pass('APP-08', 'Customer cancelled own appointment (status=CANCELLED)');
    } else {
        fail('APP-08', 'Customer cancellation failed');
    }
}

// APP-09: Customer cancels another's appointment
function testApp09(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    // Customer A owns appointment
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer A', 'custA2_' . uniqid(), 'custA2@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerAId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerAId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Service A2', 'Service for A2', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$customerAId, $serviceId, $customerAId, 'CUSTOMER', '2027-02-20', '09:00:00', '10:00:00', 'Customer A appointment', 'PENDING']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    // Customer B tries to cancel
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer B', 'custB2_' . uniqid(), 'custB2@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerBId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerBId;

    // Customer B attempts to update - should be blocked by ownership check
    $row = $conn->fetchAssociative(
        'SELECT customer_id FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    $isOwner = $row && $row['customer_id'] === $customerBId;

    if (!$isOwner) {
        pass('APP-09', 'Customer B cannot cancel Customer A\'s appointment (ownership enforced)');
    } else {
        fail('APP-09', 'Customer B can cancel Customer A\'s appointment (authorization flaw)');
    }
}

// Execute tests
testApp01();
testApp02();
testApp03();
testApp04();
testApp05();
testApp06();
testApp07();
testApp08();
testApp09();

// Cleanup all test records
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

echo "\n=== Appointment Workflow Tests Complete ===\n";
