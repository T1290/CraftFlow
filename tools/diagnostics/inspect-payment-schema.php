<?php
require 'vendor/autoload.php';

$config = require 'backend/config/database.php';
\App\Core\Database::connect($config);

$db = \App\Core\Database::getConnection();

foreach (['orders', 'payments'] as $table) {
    echo PHP_EOL . "=== {$table} ===" . PHP_EOL;

    $columns = $db->fetchAllAssociative("DESCRIBE `{$table}`");

    foreach ($columns as $column) {
        echo $column['Field'] . ' | '
            . $column['Type'] . ' | '
            . $column['Null'] . ' | '
            . ($column['Key'] ?: '-') . PHP_EOL;
    }
}
