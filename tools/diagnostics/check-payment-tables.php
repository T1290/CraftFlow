<?php
require 'vendor/autoload.php';

$config = require 'backend/config/database.php';

\App\Core\Database::connect($config);

$db = \App\Core\Database::getConnection();

foreach (['orders', 'payments'] as $table) {
    $exists = $db->fetchOne('SHOW TABLES LIKE ?', [$table]);

    echo $table . ': ' . ($exists ? 'EXISTS' : 'MISSING') . PHP_EOL;
}
