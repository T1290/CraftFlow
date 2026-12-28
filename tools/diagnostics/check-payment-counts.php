<?php

require 'vendor/autoload.php';

$config = require 'backend/config/database.php';

\App\Core\Database::connect($config);

$db = \App\Core\Database::getConnection();

echo 'Payments: ' .
    $db->fetchOne('SELECT COUNT(*) FROM payments') .
    PHP_EOL;

echo 'Submissions: ' .
    $db->fetchOne('SELECT COUNT(*) FROM payment_submissions') .
    PHP_EOL;
