<?php
require 'vendor/autoload.php';

$config = require 'backend/config/database.php';
\App\Core\Database::connect($config);

$db = \App\Core\Database::getConnection();

print_r(
    $db->fetchAssociative(
        "SELECT order_id, customer_id, product_name, order_status
         FROM orders"
    )
);
