<?php

require 'vendor/autoload.php';

$config = require 'backend/config/database.php';
\App\Core\Database::connect($config);

$service = new \App\Services\OrderService();

echo "ALL ORDERS:" . PHP_EOL;
print_r($service->getAll());

echo PHP_EOL . "ORDER 1:" . PHP_EOL;
print_r($service->getById(1));
