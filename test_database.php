<?php

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/backend/config/app.php';

$databaseConfig = require __DIR__ . '/backend/config/database.php';

try {
    $connection = App\Core\Database::connect($databaseConfig);

    $connection->executeQuery('SELECT 1');

    echo "CraftFlow database connection successful!" . PHP_EOL;
    echo "Database: " . $connection->getDatabase() . PHP_EOL;
    echo "Server version: " . $connection->getServerVersion() . PHP_EOL;

} catch (Throwable $exception) {
    echo "Database connection failed." . PHP_EOL;
    echo $exception->getMessage() . PHP_EOL;
}