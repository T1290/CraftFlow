<?php
require 'vendor/autoload.php';

$config = require 'backend/config/database.php';
\App\Core\Database::connect($config);

$service = new \App\Services\OrderService();

try {
    $service->updatePricingAndStatus(1, '1000.00', 'invalid_status');
    echo "ERROR: Invalid status was accepted." . PHP_EOL;
} catch (\InvalidArgumentException $e) {
    echo "PASS: " . $e->getMessage() . PHP_EOL;
}
