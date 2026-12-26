<?php

declare(strict_types=1);

/**
 * CraftFlow Test Runner — Simple Version
 *
 * Runs all test classes directly without complex path resolution.
 * Usage: php tests/run_tests.php
 */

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
        case 'PASS':   $passCount++;   break;
        case 'FAIL':   $failCount++;   break;
        case 'BLOCKED':$blockedCount++;break;
        case 'NOT TESTED': $notTestedCount++; break;
    }
}

function pass(string $testId, string $message = ''): void
{
    registerResult($testId, 'PASS', $message);
    echo "  [PASS]   $testId: $message\n";
}

function fail(string $testId, string $message = ''): void
{
    registerResult($testId, 'FAIL', $message);
    echo "  [FAIL]   $testId: $message\n";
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
            echo "\n=== " . str_replace('_', ' ', ucfirst(strtolower(basename($file, '.php')))) . " ===\n";
            require $dir . '/' . $file;
        }
    }
}

// Print summary
echo "\n========================================\n";
echo "TEST SUMMARY\n";
echo "========================================\n";
echo "Total tests: " . count($results) . "\n";
echo "Passed:   $passCount\n";
echo "Failed:   $failCount\n";
echo "Blocked:  $blockedCount\n";
echo "Not Tested: $notTestedCount\n";
echo "========================================\n";

exit($failCount > 0 ? 1 : 0);
