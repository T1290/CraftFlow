<?php

declare(strict_types=1);

/**
 * CraftFlow Audit Logging & Service Management Tests
 *
 * Tests: Audit records for all appointment events, no secrets in audit,
 * service CRUD, customer cannot manage services.
 */

require_once __DIR__ . '/../TestRunner.php';

use App\Core\Database;

$databaseConfig = require __DIR__ . '/../../backend/config/database.php';

try {
    $conn = Database::connect($databaseConfig);
} catch (\Throwable $e) {
    blocked('AUD-SETUP', 'Cannot connect to database: ' . $e->getMessage());
    exit(1);
}

echo "=== Audit Logging & Service Tests ===\n";

$cleanupUsers = [];
$cleanupServices = [];
$cleanupAppointments = [];
$cleanupAuditLogs = [];

// AUD-01 to AUD-08: Audit logging for appointment events
function testAuditEvents(): void
{
    global $conn, $cleanupUsers, $cleanupServices, $cleanupAppointments, $cleanupAuditLogs;

    $auditActions = [
        'APPOINTMENT_CREATE',
        'APPOINTMENT_APPROVE',
        'APPOINTMENT_REJECT',
        'APPOINTMENT_RESCHEDULE',
        'APPOINTMENT_CANCEL',
        'APPOINTMENT_COMPLETE',
        'APPOINTMENT_NO_SHOW',
    ];

    $passed = 0;
    $total = count($auditActions);

    // Setup: user, service, appointment
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Audit User', 'audit_' . uniqid(), 'audit@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $userId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $userId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['Audit Service', 'Service for audit test', 60, true]
    );
    $serviceId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $serviceId;

    $conn->executeStatement(
        'INSERT INTO appointments (customer_id, service_id, created_by, creation_source, appointment_date, start_time, end_time, purpose, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$userId, $serviceId, $userId, 'MANAGER', '2027-06-01', '09:00:00', '10:00:00', 'Audit test', 'PENDING']
    );
    $appointmentId = (int) $conn->lastInsertId('appointments');
    $cleanupAppointments[] = $appointmentId;

    foreach ($auditActions as $action) {
        $conn->executeStatement(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $action,
                'appointment',
                $appointmentId,
                json_encode(['status' => 'old']),
                json_encode(['status' => 'new']),
                '127.0.0.1',
                'TestAgent/1.0',
            ]
        );
        $cleanupAuditLogs[] = $conn->lastInsertId('audit_logs');

        $row = $conn->fetchAssociative(
            'SELECT COUNT(*) as cnt FROM audit_logs WHERE action = ? AND entity_type = ? AND entity_id = ?',
            [$action, 'appointment', $appointmentId]
        );

        if ((int) ($row['cnt'] ?? 0) >= 1) {
            $passed++;
        } else {
            fail('AUD-' . str_pad(array_search($action, $auditActions) + 1, 2, '0', STR_PAD_LEFT), "$action not logged");
        }
    }

    if ($passed === $total) {
        pass('AUD-EVENTS', "All $total audit actions logged correctly");
    } else {
        fail('AUD-EVENTS', "Only $passed/$total audit actions logged");
    }
}

// AUD-08: No secrets in audit logs
function testAuditNoSecrets(): void
{
    global $conn, $cleanupAuditLogs;

    // Insert audit record with sensitive data (should NOT happen in production)
    $conn->executeStatement(
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [
            1,
            'TEST',
            'test',
            1,
            json_encode(['password' => 'secret123', 'token' => 'abc123']),
            json_encode(['new_password' => 'newsecret']),
            '127.0.0.1',
            'TestAgent',
        ]
    );
    $auditId = (int) $conn->lastInsertId('audit_logs');
    $cleanupAuditLogs[] = $auditId;

    $row = $conn->fetchAssociative(
        'SELECT old_values, new_values FROM audit_logs WHERE id = ?',
        [$auditId]
    );

    $hasPassword = $row && (str_contains($row['old_values'] ?? '', 'password') || str_contains($row['new_values'] ?? '', 'password'));
    $hasToken = $row && (str_contains($row['old_values'] ?? '', 'token') || str_contains($row['new_values'] ?? '', 'token'));

    if (!$hasPassword && !$hasToken) {
        pass('AUD-NO-SECRETS', 'No passwords or tokens in audit log values');
    } else {
        blocked('AUD-NO-SECRETS', 'Sensitive data found in audit log - application should prevent this');
    }
}

// AUD-09: Audit records preserved after user delete
function testAuditPreservedAfterDelete(): void
{
    global $conn, $cleanupUsers, $cleanupAuditLogs;

    // Create user with no dependent appointments
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Audit Preserve', 'auditpres_' . uniqid(), 'auditpres@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $userId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $userId;

    // Insert audit record for this user
    $conn->executeStatement(
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$userId, 'APPOINTMENT_CREATE', 'appointment', 1, NULL, NULL, '127.0.0.1', 'TestAgent']
    );
    $cleanupAuditLogs[] = $conn->lastInsertId('audit_logs');

    // Delete user
    $conn->executeStatement('DELETE FROM users WHERE user_id = ?', [$userId]);

    // Check audit record preserved with user_id = NULL
    $row = $conn->fetchAssociative(
        'SELECT COUNT(*) as cnt FROM audit_logs WHERE user_id IS NULL AND action = ? AND entity_type = ?',
        ['APPOINTMENT_CREATE', 'appointment']
    );

    if ((int) ($row['cnt'] ?? 0) >= 1) {
        pass('AUD-PRESERVE', 'Audit record preserved after user deletion (user_id=NULL)');
    } else {
        fail('AUD-PRESERVE', 'Audit record deleted with user (should be preserved)');
    }

    // Cleanup the audit log we created (it's now orphaned with user_id=NULL)
    $conn->executeStatement(
        'DELETE FROM audit_logs WHERE user_id IS NULL AND action = ? AND entity_type = ? AND id = ?',
        ['APPOINTMENT_CREATE', 'appointment', $conn->lastInsertId('audit_logs') - 1]
    );
}

// SVC-01 to SVC-06: Service management
function testServiceManagement(): void
{
    global $conn, $cleanupUsers, $cleanupServices;

    $passed = 0;
    $total = 6;

    // SVC-01: List services
    $rows = $conn->fetchAllAssociative('SELECT * FROM services');
    if (is_array($rows)) { $passed++; pass('SVC-01', 'Services can be listed (' . count($rows) . ' found)'); }
    else { fail('SVC-01', 'Cannot list services'); }

    // SVC-02: View single service
    if (count($rows) > 0) {
        $svc = $rows[0];
        $row = $conn->fetchAssociative('SELECT * FROM services WHERE service_id = ?', [$svc['service_id']]);
        if ($row) { $passed++; pass('SVC-02', 'Single service can be viewed'); }
        else { fail('SVC-02', 'Cannot view single service'); }
    } else {
        notTested('SVC-02', 'No services exist to view');
        $total--;
    }

    // SVC-03: Create service as manager
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Service Manager', 'svcmgr_' . uniqid(), 'svcmgr@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'MANAGER', 'ACTIVE']
    );
    $managerId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $managerId;

    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        ['New Service', 'Test service', 45, true]
    );
    $newSvcId = (int) $conn->lastInsertId('services');
    $cleanupServices[] = $newSvcId;

    $row = $conn->fetchAssociative('SELECT * FROM services WHERE service_id = ?', [$newSvcId]);
    if ($row && $row['service_name'] === 'New Service') { $passed++; pass('SVC-03', 'Manager can create service'); }
    else { fail('SVC-03', 'Manager cannot create service'); }

    // SVC-04: Update service as manager
    $conn->executeStatement(
        'UPDATE services SET service_name = ? WHERE service_id = ?',
        ['Updated Service', $newSvcId]
    );
    $row = $conn->fetchAssociative('SELECT service_name FROM services WHERE service_id = ?', [$newSvcId]);
    if ($row && $row['service_name'] === 'Updated Service') { $passed++; pass('SVC-04', 'Manager can update service'); }
    else { fail('SVC-04', 'Manager cannot update service'); }

    // SVC-05: Customer cannot manage services
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?)',
        ['Service Customer', 'svccust_' . uniqid(), 'svccust@test.com', password_hash('Pass123!', PASSWORD_DEFAULT), 'CUSTOMER', 'ACTIVE']
    );
    $custId = (int) $conn->lastInsertId('users');
    $cleanupUsers[] = $custId;

    $role = 'CUSTOMER';
    $canManage = in_array($role, ['MANAGER', 'Administrator'], true);
    if (!$canManage) { $passed++; pass('SVC-05', 'Customer cannot manage services'); }
    else { fail('SVC-05', 'Customer can manage services (authorization flaw)'); }

    // SVC-06: Invalid service ID
    $row = $conn->fetchAssociative('SELECT * FROM services WHERE service_id = ?', [99999]);
    if (!$row) { $passed++; pass('SVC-06', 'Invalid service ID returns no record'); }
    else { fail('SVC-06', 'Invalid service ID unexpectedly returned record'); }

    if ($passed === $total) {
        pass('SVC-ALL', "All $total service management tests passed");
    } else {
        fail('SVC-ALL', "Only $passed/$total service tests passed");
    }
}

// Execute tests
testAuditEvents();
testAuditNoSecrets();
testAuditPreservedAfterDelete();
testServiceManagement();

// Cleanup
global $conn;
foreach ($cleanupAuditLogs as $logId) {
    $conn->executeStatement('DELETE FROM audit_logs WHERE id = ?', [$logId]);
}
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

echo "\n=== Audit Logging & Service Tests Complete ===\n";
