<?php

declare(strict_types=1);

use App\Core\Database;
use Dotenv\Dotenv;

$projectRoot = dirname(__DIR__);
$testingEnv = $projectRoot . '/.env.testing';

require_once $projectRoot . '/vendor/autoload.php';

if (!is_file($testingEnv)) {
    throw new RuntimeException('Missing .env.testing file.');
}

Dotenv::createImmutable($projectRoot, '.env.testing')->load();

$databaseName = $_ENV['TEST_DB_DATABASE'] ?? '';

if ($databaseName !== 'craftflow_test') {
    throw new RuntimeException(
        'Safety check failed: PHPUnit may connect only to craftflow_test.'
    );
}

$config = [
    'driver' => 'pdo_mysql',
    'host' => $_ENV['TEST_DB_HOST'] ?? '127.0.0.1',
    'port' => (int) ($_ENV['TEST_DB_PORT'] ?? 3333),
    'dbname' => $databaseName,
    'user' => $_ENV['TEST_DB_USERNAME'] ?? '',
    'password' => $_ENV['TEST_DB_PASSWORD'] ?? '',
    'charset' => 'utf8mb4',
];

if ($config['user'] === '' || $config['password'] === '') {
    throw new RuntimeException(
        'Test database credentials are missing from .env.testing.'
    );
}

Database::connect($config);

$connection = Database::getConnection();
$connectedDatabase = $connection->fetchOne('SELECT DATABASE()');

if ($connectedDatabase !== 'craftflow_test') {
    throw new RuntimeException(
        'Database connection safety verification failed.'
    );
}