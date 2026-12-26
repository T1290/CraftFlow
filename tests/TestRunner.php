# CraftFlow Appointment Management Module — Test Runner

**Purpose:** Lightweight test runner for CraftFlow backend tests (no PHPUnit dependency).
**Usage:** `php tests/TestRunner.php [test_class]`
**Environment:** PHP 8.5 CLI, MariaDB 10.11.19

This runner executes test methods and reports PASS/FAIL/BLOCKED/NOT TESTED.
It does NOT modify existing production database records.

All tests that create data must clean up after themselves.
Tests run against a configurable database connection.
*/

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use App\Core\Database;

$rootPath = __DIR__ . '/..';
$dotenv = Dotenv::createImmutable($rootPath);
$dotenv->safeLoad();

$databaseConfig = require __DIR__ . '/../backend/config/database.php';

// Test result tracking
$results = [];
$passCount = 0;
$failCount = 0;
$blockedCount = 0;
$notTestedCount = 0;

function registerResult(string $testId, string $status, string $message = ''): void
{
    global $results, $passCount, $failCount, $blockedCount, $notTestedCount;

    $results[] = [
        'id' => $testId,
        'status' => $status,
        'message' => $message,
    ];

    switch ($status) {
        case 'PASS': $passCount++; break;
        case 'FAIL': $failCount++; break;
        case 'BLOCKED': $blockedCount++; break;
        case 'NOT TESTED': $notTestedCount++; break;
    }
}

function pass(string $testId, string $message = ''): void
{
    registerResult($testId, 'PASS', $message);
    echo "  [PASS] $testId: $message\n";
}

function fail(string $testId, string $message = ''): void
{
    registerResult($testId, 'FAIL', $message);
    echo "  [FAIL] $testId: $message\n";
}

function blocked(string $testId, string $message = ''): void
{
    registerResult($testId, 'BLOCKED', $message);
    echo "  [BLOCKED] $testId: $message\n";
}

function notTested(string $testId, string $message = ''): void
{
    registerResult($testId, 'NOT TESTED', $message);
    echo "  [NOT TESTED] $testId: $message\n";
}

// Connect to database
try {
    $conn = Database::connect($databaseConfig);
    echo "Connected to database: " . $conn->getDatabase() . "\n";
    echo "Server version: " . $conn->getServerVersion() . "\n\n";
} catch (\Throwable $e) {
    echo "[FATAL] Could not connect to database: " . $e->getMessage() . "\n";
    exit(1);
}

// Helper: Execute an HTTP-style request to the application
function request(string $method, string $uri, array $body = [], array $headers = []): array
{
    // This would be implemented to simulate HTTP requests
    // For now, return a placeholder indicating the test needs implementation
    return [
        'status' => 0,
        'body' => [],
        'headers' => [],
    ];
}

// Helper: Create test user (returns user ID)
function createTestUser(array $data): int
{
    global $conn;
    $conn->executeStatement(
        'INSERT INTO users (full_name, username, email, phone_number, password_hash, role, account_status)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        [
            $data['full_name'] ?? 'Test User',
            $data['username'] ?? 'test_user_' . uniqid(),
            $data['email'] ?? null,
            $data['phone_number'] ?? null,
            password_hash($data['password'] ?? 'TestPass123!', PASSWORD_DEFAULT),
            $data['role'] ?? 'CUSTOMER',
            'ACTIVE',
        ]
    );
    return (int) $conn->lastInsertId('users');
}

// Helper: Create test service (returns service ID)
function createTestService(array $data): int
{
    global $conn;
    $conn->executeStatement(
        'INSERT INTO services (service_name, description, duration_minutes, is_active)
         VALUES (?, ?, ?, ?)',
        [
            $data['name'] ?? 'Test Service',
            $data['description'] ?? null,
            $data['duration_minutes'] ?? 60,
            $data['is_active'] ?? true,
        ]
    );
    return (int) $conn->lastInsertId('services');
}

// Helper: Create test appointment (returns appointment ID)
function createTestAppointment(array $data): int
{
    global $conn;
    $conn->executeStatement(
        'INSERT INTO appointments (
            customer_id, service_id, assigned_user_id, created_by, creation_source,
            appointment_date, start_time, end_time, purpose, description, status, manager_notes
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $data['customer_id'],
            $data['service_id'],
            $data['assigned_user_id'] ?? null,
            $data['created_by'],
            $data['creation_source'] ?? 'CUSTOMER',
            $data['appointment_date'],
            $data['start_time'],
            $data['end_time'],
            $data['purpose'] ?? 'Test appointment',
            $data['description'] ?? null,
            $data['status'] ?? 'PENDING',
            $data['manager_notes'] ?? null,
        ]
    );
    return (int) $conn->lastInsertId('appointments');
}

// Helper: Clean up test records
function cleanupTestRecords(array $userIds = [], array $serviceIds = [], array $appointmentIds = []): void
{
    global $conn;

    // Delete appointment status history for test appointments
    foreach ($appointmentIds as $apptId) {
        $conn->executeStatement(
            'DELETE FROM appointment_status_history WHERE appointment_id = ?',
            [$apptId]
        );
    }

    // Delete test appointments
    foreach ($appointmentIds as $apptId) {
        $conn->executeStatement('DELETE FROM appointments WHERE id = ?', [$apptId]);
    }

    // Delete test services
    foreach ($serviceIds as $svcId) {
        $conn->executeStatement('DELETE FROM services WHERE service_id = ?', [$svcId]);
    }

    // Delete test users
    foreach ($userIds as $userId) {
        $conn->executeStatement('DELETE FROM users WHERE user_id = ?', [$userId]);
    }
}

// Load and run test classes
$testClass = $argv[1] ?? null;

if ($testClass) {
    $testPath = __DIR__ . '/' . $testClass . '.php';
    if (!file_exists($testPath)) {
        echo "Test class not found: $testPath\n";
        exit(1);
    }
    require $testPath;
} else {
    // Run all test classes
    $testDirs = [
        __DIR__ . '/Unit',
        __DIR__ . '/Functional',
        __DIR__ . '/Integration',
        __DIR__ . '/Security',
        __DIR__ . '/Concurrency',
    ];

    foreach ($testDirs as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        foreach (scandir($dir) as $file) {
            if (str_ends_with($file, 'Test.php')) {
                require $dir . '/' . $file;
            }
        }
    }
}

// Print summary
echo "\n========================================\n";
echo "TEST SUMMARY\n";
echo "========================================\n";
echo "Total tests: " . count($results) . "\n";
echo "Passed: $passCount\n";
echo "Failed: $failCount\n";
echo "Blocked: $blockedCount\n";
echo "Not Tested: $notTestedCount\n";
echo "========================================\n";

exit($failCount > 0 ? 1 : 0);
