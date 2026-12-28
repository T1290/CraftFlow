<?php
require 'vendor/autoload.php';

$config = require 'backend/config/database.php';
\App\Core\Database::connect($config);

$db = \App\Core\Database::getConnection();

$orders = $db->fetchAllAssociative(
    "SELECT * FROM orders ORDER BY order_id DESC LIMIT 5"
);

echo "EXISTING ORDERS:" . PHP_EOL;
print_r($orders);
