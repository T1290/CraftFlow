<?php

declare(strict_types=1);

/**
 * CraftFlow PostgreSQL Migration Runner
 *
 * Applies PostgreSQL migrations in numerical order to a target database.
 * Records applied migrations in a tracking table to prevent re-application.
 * Uses transactions for DDL where PostgreSQL supports it.
 * Stops immediately on any migration failure.
 *
 * Usage:
 *   php backend/tools/migrate_postgresql.php [--dry-run] [--migration-dir=path]
 *
 * Environment variables required:
 *   DB_CONNECTION=pdo_pgsql
 *   DATABASE_URL or DATABASE_URL_UNPOOLED (for direct admin connection)
 *
 * Safety:
 *   - Never runs against production unless explicitly targeted
 *   - Never reruns already-applied migrations
 *   - Stops on first failure
 *   - Uses unpooled/direct connection for migrations
 */

require __DIR__ . '/../../vendor/autoload.php';

use Dotenv\Dotenv;
use App\Core\Database;
use DateTimeZone;

$rootPath = dirname(__DIR__, 2);

// Parse command-line arguments
$dryRun = false;
$migrationDir = $rootPath . '/database/migrations/postgresql';

foreach ($argv as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
    } elseif (str_starts_with($arg, '--migration-dir=')) {
        $migrationDir = substr($arg, strlen('--migration-dir='));
    }
}

// Load environment
$dotenv = Dotenv::createImmutable($rootPath);
$dotenv->safeLoad();

// For staging, load .env.staging to override .env values
if ((($_ENV['APP_ENV'] ?? '') === 'staging' || getenv('APP_ENV') === 'staging')) {
    $stagingDotenv = Dotenv::createMutable($rootPath, '.env.staging');
    if (is_file($rootPath . '/.env.staging')) {
        $stagingDotenv->load();
    }
}

$config = require $rootPath . '/backend/config/database.php';

echo "=== CraftFlow PostgreSQL Migration Runner ===\n";
echo "Migration directory: " . $migrationDir . "\n";
echo "Dry run: " . ($dryRun ? 'yes' : 'no') . "\n";
echo "Driver: " . $config['driver'] . "\n";

// Verify we're connecting to PostgreSQL, not MariaDB
if ($config['driver'] !== 'pdo_pgsql') {
    echo "ERROR: DB_CONNECTION is not pdo_pgsql. Current: " . $config['driver'] . "\n";
    echo "Set DB_CONNECTION=pdo_pgsql to run PostgreSQL migrations.\n";
    exit(1);
}

// Use admin URL (unpooled/direct) for migrations if available, otherwise primary
$adminUrl = $config['adminUrl'] ?? null;
$useAdmin = $adminUrl !== null && $adminUrl !== '';
echo "Connection mode: " . ($useAdmin ? 'admin (unpooled/direct)' : 'primary (pooled)') . "\n";

try {
    $conn = $useAdmin ? Database::connectAdmin($config) : Database::connect($config);

    // Verify the target database
    $dbName = $conn->getDatabase();
    $serverVersion = $conn->getServerVersion();
    $platformClass = get_class($conn->getDatabasePlatform());

    echo "Connected to database: " . $dbName . "\n";
    echo "Server version: " . $serverVersion . "\n";
    echo "Platform: " . $platformClass . "\n";

    // Safety check: ensure this is PostgreSQL
    if (!str_contains($platformClass, 'PostgreSQL')) {
        echo "ERROR: Connected database is not PostgreSQL (platform: " . $platformClass . ")\n";
        echo "Aborting to prevent accidental MariaDB modification.\n";
        exit(1);
    }

    // Create migration tracking table if it doesn't exist
    if (!$dryRun) {
        $conn->executeStatement(
            'CREATE TABLE IF NOT EXISTS craftflow_migrations (
                id SERIAL PRIMARY KEY,
                migration_name VARCHAR(255) NOT NULL UNIQUE,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                checksum VARCHAR(64)
            )'
        );
        echo "Migration tracking table ensured.\n";
    }

    // Get list of already-applied migrations
    $appliedMigrations = [];
    if (!$dryRun) {
        $rows = $conn->fetchAllAssociative('SELECT migration_name FROM craftflow_migrations ORDER BY migration_name');
        foreach ($rows as $row) {
            $appliedMigrations[] = $row['migration_name'];
        }
        echo "Already applied migrations: " . (count($appliedMigrations) > 0 ? implode(', ', $appliedMigrations) : 'none') . "\n";
    }

    // Discover migration files
    if (!is_dir($migrationDir)) {
        echo "ERROR: Migration directory not found: " . $migrationDir . "\n";
        exit(1);
    }

    $migrationFiles = [];
    foreach (scandir($migrationDir) as $file) {
        if (str_ends_with($file, '.sql') && preg_match('/^\d+_/', $file)) {
            $migrationFiles[] = $file;
        }
    }
    sort($migrationFiles);

    if (empty($migrationFiles)) {
        echo "No migration files found.\n";
        exit(0);
    }

    echo "Found " . count($migrationFiles) . " migration file(s).\n";

    // Apply migrations in order
    $appliedCount = 0;
    $skippedCount = 0;
    $failedMigration = null;

    foreach ($migrationFiles as $migrationFile) {
        // Skip already-applied migrations
        if (in_array($migrationFile, $appliedMigrations, true)) {
            echo "SKIP: " . $migrationFile . " (already applied)\n";
            $skippedCount++;
            continue;
        }

        $migrationPath = $migrationDir . '/' . $migrationFile;
        $sql = file_get_contents($migrationPath);

        if ($sql === false) {
            echo "ERROR: Could not read migration file: " . $migrationFile . "\n";
            $failedMigration = $migrationFile;
            break;
        }

        // Compute checksum for tracking
        $checksum = hash('sha256', $sql);

        echo "APPLYING: " . $migrationFile . "...\n";

        if ($dryRun) {
            echo "  [DRY RUN] Would execute migration: " . $migrationFile . "\n";
            $appliedCount++;
            continue;
        }

        try {
            // Execute migration within a transaction (PostgreSQL supports transactional DDL)
            $result = $conn->transactional(function () use ($conn, $sql, $migrationFile, $checksum): bool {
                $conn->executeStatement($sql);
                $conn->executeStatement(
                    'INSERT INTO craftflow_migrations (migration_name, applied_at, checksum) VALUES (?, ?, ?)',
                    [$migrationFile, (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s'), $checksum]
                );
                return true;
            });

            if ($result === true) {
                echo "  OK: " . $migrationFile . " applied successfully.\n";
                $appliedCount++;
            } else {
                echo "  ERROR: " . $migrationFile . " transaction returned unexpected result.\n";
                $failedMigration = $migrationFile;
                break;
            }
        } catch (\Throwable $e) {
            echo "  FAILED: " . $migrationFile . "\n";
            echo "  Error: " . $e->getMessage() . "\n";
            $failedMigration = $migrationFile;
            break;
        }
    }

    echo "\n=== Migration Summary ===\n";
    echo "Applied: " . $appliedCount . "\n";
    echo "Skipped: " . $skippedCount . "\n";

    if ($failedMigration !== null) {
        echo "FAILED: " . $failedMigration . "\n";
        echo "Migration stopped at failed migration. Review and fix before continuing.\n";
        exit(1);
    }

    if ($dryRun) {
        echo "Dry run complete. No changes were made.\n";
    } else {
        echo "All migrations applied successfully.\n";
    }

} catch (\Throwable $e) {
    echo "FATAL: " . $e->getMessage() . "\n";
    exit(1);
}
