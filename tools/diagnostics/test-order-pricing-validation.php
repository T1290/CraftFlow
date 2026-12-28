<?php
require 'vendor/autoload.php';

$config = require 'backend/config/database.php';
\App\Core\Database::connect($config);

$service = new \App\Services\OrderService();

try {
    $service->updatePricingAndStatus(1, '0.00', 'confirmed');
    echo "ERROR: Invalid price was accepted." . PHP_EOL;
} catch (\InvalidArgumentException $e) {
    echo "PASS: " . $e->getMessage() . PHP_EOL;
}
