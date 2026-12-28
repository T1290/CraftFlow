<?php
require 'vendor/autoload.php';

$config = require 'backend/config/database.php';
\App\Core\Database::connect($config);

$db = \App\Core\Database::getConnection();

echo "Orders: " . $db->fetchOne("SELECT COUNT(*) FROM orders") . PHP_EOL;
echo "Payments: " . $db->fetchOne("SELECT COUNT(*) FROM payments") . PHP_EOL;
echo "Audit logs: " . $db->fetchOne("SELECT COUNT(*) FROM audit_logs") . PHP_EOL;

echo PHP_EOL . "Order statuses:" . PHP_EOL;
foreach ($db->fetchAllAssociative(
    "SELECT order_status, COUNT(*) AS total FROM orders GROUP BY order_status"
) as $row) {
    echo $row['order_status'] . ': ' . $row['total'] . PHP_EOL;
}

echo PHP_EOL . "Existing audit constraint:" . PHP_EOL;
foreach ($db->fetchAllAssociative(
    "SHOW CREATE TABLE audit_logs"
) as $row) {
    echo $row['Create Table'] . PHP_EOL;
}
