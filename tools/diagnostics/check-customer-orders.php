<?php
require 'vendor/autoload.php';

$config = require 'backend/config/database.php';
\App\Core\Database::connect($config);

$db = \App\Core\Database::getConnection();

echo "Total orders: " .
    $db->fetchOne("SELECT COUNT(*) FROM orders") . PHP_EOL;

echo "Orders for customer 42: " .
    $db->fetchOne(
        "SELECT COUNT(*) FROM orders WHERE customer_id = ?",
        [42]
    ) . PHP_EOL;
