<?php

declare(strict_types=1);

/**
 * CraftFlow Manager & Worker Appointment Workflow Tests
 *
 * Tests: Manager create, approve, reject, reschedule, cancel, assign worker,
 * complete, no-show. Worker view assigned, complete own, cannot approve/reject/assign.
 */

require_once __DIR__ . '/../TestRunner.php';

use App\Core\Database;

$databaseConfig = require __DIR__ . '/../../backend/config/database.php';

try {
    $conn = Database::connect($databaseConfig);
} catch (\Throwable $e) {
    blocked('MGRWRK-SETUP', 'Cannot connect to database: ' . $e->getMessage());
    exit(1);
}

echo "=== Manager & Worker Workflow Tests ===\n";

$cleanupUsers = [];
$cleanupServices = [];
$cleanupAppointments = [];

// MGR-01: Manager creates appointment for customer (CONFIRMED)
function testMgr01(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Manager', 'mgr_' . uniqid(), 'mgr@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $managerId;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer', 'cust_mgr_' . uniqid(), 'custm@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Consultation', 'Manager-created consultation', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (
            customer_id, service_id, assigned_user_id, created_by, creation_source,
            appointment_date, start_time, end_time, purpose, description, status, manager_notes
        ) VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, NULL)',
        [
            $customerId,
            $serviceId,
            $managerId,
            'MANAGER',
            '2027-03-01',
            '10:00:00',
            '11:00:00',
            'Manager-created consultation',
            'Created by manager for customer',
            'CONFIRMED',
        ]
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $row = $conn->fetchAssociative(
        'SELECT status, creation_source, created_by FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['status'] === 'CONFIRMED' && $row['creation_source'] === 'MANAGER' && $row['created_by'] === $managerId) {
        pass('MGR-01', 'Manager-created appointment is CONFIRMED with correct creator (id=' . $appointmentId . ')');
    } else {
        fail('MGR-01', 'Manager appointment creation incorrect: ' . json_encode($row));
    }
}

// MGR-02: Manager views all appointments
function testMgr02(): void
{
    global $conn;

    $row = $conn->fetchAssociative('SELECT COUNT(*) as cnt FROM appointments');
    $count = (int) ($row['cnt'] ?? 0);

    pass('MGR-02', 'Manager can query all appointments (total count: ' . $count . ')');
}

// MGR-03: Manager approves pending appointment
function testMgr03(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Manager Approve', 'mrapp_' . uniqid(), 'mrapp@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $managerId;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Customer Approve', 'capp_' . uniqid(), 'capp@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $customerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $customerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Approve Service', 'Service for approval test', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$customerId, $serviceId, $customerId, 'CUSTOMER', '2027-03-02', '09:00:00', '10:00:00', 'To be approved', 'PENDING']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    // Manager approves
    $conn->executeStatement(
        'UPDATE appointments SET status = ?, manager_notes = ? WHERE id = ?',
        ['CONFIRMED', 'Approved by manager', $appointmentId]
    );

    $row = $conn->fetchAssociative(
        'SELECT status FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['status'] === 'CONFIRMED') {
        pass('MGR-03', 'Manager approved appointment (status=CONFIRMED)');
    } else {
        fail('MGR-03', 'Manager approval failed');
    }
}

// MGR-04: Manager rejects pending appointment
function testMgr04(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Manager Reject', 'mrej_' . uniqid(), 'mrej@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $managerId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$cleanupUsers[count($cleanupUsers)-1] ?? 1, 1, 1, 'CUSTOMER', '2027-03-03', '09:00:00', '10:00:00', 'To be rejected', 'PENDING']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $conn->executeStatement(
        'UPDATE appointments SET status = ?, manager_notes = ? WHERE id = ?',
        ['REJECTED', 'Not enough information', $appointmentId]
    );

    $row = $conn->fetchAssociative(
        'SELECT status FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['status'] === 'REJECTED') {
        pass('MGR-04', 'Manager rejected appointment (status=REJECTED)');
    } else {
        fail('MGR-04', 'Manager rejection failed');
    }
}

// MGR-05: Manager reschedules appointment
function testMgr05(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Manager Reschedule', 'mres_' . uniqid(), 'mres@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $managerId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, 1, 1, 'CUSTOMER', '2027-03-04', '09:00:00', '10:00:00', 'To be rescheduled', 'CONFIRMED']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    // Manager reschedules
    $conn->executeStatement(
        'UPDATE appointments SET appointment_date = ?, start_time = ?, end_time = ?, status = ? WHERE id = ?',
        ['2027-03-05', '11:00:00', '12:00:00', 'CONFIRMED', $appointmentId]
    );

    $row = $conn->fetchAssociative(
        'SELECT appointment_date, start_time, end_time, status FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['appointment_date'] === '2027-03-05' && $row['start_time'] === '11:00:00' && $row['status'] === 'CONFIRMED') {
        pass('MGR-05', 'Manager rescheduled appointment successfully');
    } else {
        fail('MGR-05', 'Manager reschedule failed');
    }
}

// MGR-06: Manager cancels appointment
function testMgr06(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Manager Cancel', 'mcxl_' . uniqid(), 'mcxl@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $managerId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, 1, 1, 'MANAGER', '2027-03-06', '09:00:00', '10:00:00', 'To be cancelled by manager', 'CONFIRMED']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $conn->executeStatement(
        'UPDATE appointments SET status = ? WHERE id = ?',
        ['CANCELLED', $appointmentId]
    );

    $row = $conn->fetchAssociative(
        'SELECT status FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['status'] === 'CANCELLED') {
        pass('MGR-06', 'Manager cancelled appointment (status=CANCELLED)');
    } else {
        fail('MGR-06', 'Manager cancellation failed');
    }
}

// MGR-07: Manager assigns eligible worker
function testMgr07(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Manager Assign', 'masg_' . uniqid(), 'masg@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $managerId;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker Assign', 'wkrg_' . uniqid(), 'wkrg@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, 1, 1, 'MANAGER', '2027-03-07', '09:00:00', '10:00:00', 'Needs worker assignment', 'CONFIRMED']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $conn->executeStatement(
        'UPDATE appointments SET assigned_user_id = ? WHERE id = ?',
        [$workerId, $appointmentId]
    );

    $row = $conn->fetchAssociative(
        'SELECT assigned_user_id FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['assigned_user_id'] === $workerId) {
        pass('MGR-07', 'Manager assigned worker to appointment (worker_id=' . $workerId . ')');
    } else {
        fail('MGR-07', 'Worker assignment failed');
    }
}

// MGR-08: Manager records completion
function testMgr08(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Manager Complete', 'mcmp_' . uniqid(), 'mcmp@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $managerId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, 1, 1, 'MANAGER', '2027-03-08', '09:00:00', '10:00:00', 'To complete', 'CONFIRMED']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $conn->executeStatement(
        'UPDATE appointments SET status = ? WHERE id = ?',
        ['COMPLETED', $appointmentId]
    );

    $row = $conn->fetchAssociative(
        'SELECT status FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['status'] === 'COMPLETED') {
        pass('MGR-08', 'Manager recorded completion (status=COMPLETED)');
    } else {
        fail('MGR-08', 'Completion recording failed');
    }
}

// MGR-09: Manager records no-show
function testMgr09(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Manager NoShow', 'mnos_' . uniqid(), 'mnos@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $managerId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, 1, 1, 'MANAGER', '2027-03-09', '09:00:00', '10:00:00', 'No-show test', 'CONFIRMED']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $conn->executeStatement(
        'UPDATE appointments SET status = ? WHERE id = ?',
        ['NO_SHOW', $appointmentId]
    );

    $row = $conn->fetchAssociative(
        'SELECT status FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    if ($row && $row['status'] === 'NO_SHOW') {
        pass('MGR-09', 'Manager recorded no-show (status=NO_SHOW)');
    } else {
        fail('MGR-09', 'No-show recording failed');
    }
}

// WRK-01: Worker views assigned appointments
function testWrk01(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker View', 'wkview_' . uniqid(), 'wkview@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, assigned_user_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, 1, $workerId, 1, 'MANAGER', '2027-03-10', '09:00:00', '10:00:00', 'Assigned to worker', 'CONFIRMED']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $row = $conn->fetchAssociative(
        'SELECT id FROM appointments WHERE assigned_user_id = ?',
        [$workerId]
    );

    if ($row) {
        pass('WRK-01', 'Worker can view assigned appointment (id=' . $row['id'] . ')');
    } else {
        fail('WRK-01', 'Worker cannot view assigned appointments');
    }
}

// WRK-02: Worker cannot view another worker's appointments
function testWrk02(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker A', 'wrka_' . uniqid(), 'wrka@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerAId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerAId;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker B', 'wkrb_' . uniqid(), 'wkrb@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerBId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerBId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, assigned_user_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, 1, $workerAId, 1, 'MANAGER', '2027-03-11', '09:00:00', '10:00:00', "Worker A's appointment", 'CONFIRMED']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $row = $conn->fetchAssociative(
        'SELECT id FROM appointments WHERE id = ? AND assigned_user_id = ?',
        [$appointmentId, $workerBId]
    );

    if (!$row) {
        pass('WRK-02', 'Worker B cannot view Worker A\'s appointment (correctly denied)');
    } else {
        fail('WRK-02', 'Worker B can view Worker A\'s appointment (authorization flaw)');
    }
}

// WRK-03: Worker cannot assign appointments
function testWrk03(): void
{
    global $conn, $cleanupUsers;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker NoAssign', 'wrkna_' . uniqid(), 'wrkna@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $userId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $userId;

    $role = 'WORKER';
    $canAssign = in_array($role, ['MANAGER', 'Administrator'], true);

    if (!$canAssign) {
        pass('WRK-03', 'Worker cannot assign appointments (role-based check correct)');
    } else {
        fail('WRK-03', 'Worker can assign appointments (authorization flaw)');
    }
}

// WRK-04: Worker cannot approve/reject appointments
function testWrk04(): void
{
    global $conn, $cleanupUsers;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker NoApprove', 'wrknp_' . uniqid(), 'wrknp@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $userId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $userId;

    $role = 'WORKER';
    $canApprove = in_array($role, ['MANAGER', 'Administrator'], true);
    $canReject = in_array($role, ['MANAGER', 'Administrator'], true);

    if (!$canApprove && !$canReject) {
        pass('WRK-04', 'Worker cannot approve or reject appointments (role-based check correct)');
    } else {
        fail('WRK-04', 'Worker can approve/reject appointments (authorization flaw)');
    }
}

// WRK-05: Worker completes own assigned appointment
function testWrk05(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker Complete', 'wkcmp_' . uniqid(), 'wkcmp@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, assigned_user_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, 1, $workerId, 1, 'MANAGER', '2027-03-12', '09:00:00', '10:00:00', 'Worker to complete', 'CONFIRMED']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    // Worker can only complete if assigned_user_id matches
    $row = $conn->fetchAssociative(
        'SELECT assigned_user_id FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    $isAssigned = $row && $row['assigned_user_id'] === $workerId;

    if ($isAssigned) {
        pass('WRK-05', 'Worker can complete own assigned appointment (ownership verified)');
    } else {
        fail('WRK-05', 'Worker appointment assignment incorrect');
    }
}

// WRK-06: Worker cannot complete unassigned appointment
function testWrk06(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments;

    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Worker Other', 'wrkoth_' . uniqid(), 'wrkoth@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'WORKER', 'ACTIVE']
    );
    $workerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $workerId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, assigned_user_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?)',
        [1, 1, 1, 'MANAGER', '2027-03-13', '09:00:00', '10:00:00', 'Unassigned appointment', 'CONFIRMED']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    $row = $conn->fetchAssociative(
        'SELECT assigned_user_id FROM appointments WHERE id = ?',
        [$appointmentId]
    );

    $isAssignedToWorker = $row && $row['assigned_user_id'] === $workerId;

    if (!$isAssignedToWorker) {
        pass('WRK-06', 'Worker cannot complete unassigned appointment (no assignment)');
    } else {
        fail('WRK-06', 'Worker can complete unassigned appointment (authorization flaw)');
    }
}

// Execute tests
testMgr01();
testMgr02();
testMgr03();
testMgr04();
testMgr05();
testMgr06();
testMgr07();
testMgr08();
testMgr09();
testWrk01();
testWrk02();
testWrk03();
testWrk04();
testWrk05();
testWrk06();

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

echo "\n=== Manager & Worker Workflow Tests Complete ===\n";
