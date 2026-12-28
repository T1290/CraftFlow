<?php
require 'vendor/autoload.php';

$config = require 'backend/config/database.php';
\App\Core\Database::connect($config);

$db = \App\Core\Database::getConnection();

echo "AUDIT TABLE:" . PHP_EOL;
print_r($db->fetchAllAssociative("DESCRIBE audit_logs"));

echo PHP_EOL . "RECENT AUDIT RECORD:" . PHP_EOL;
print_r($db->fetchAssociative(
    "SELECT id, user_id, action, entity_type, entity_id,
            old_values, new_values, created_at
     FROM audit_logs
     ORDER BY id DESC
     LIMIT 1"
));
