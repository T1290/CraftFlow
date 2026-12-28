<?php

require 'vendor/autoload.php';

$config = require 'backend/config/database.php';
\App\Core\Database::connect($config);

$repository = new \App\Repositories\OrderRepository();

echo "ALL ORDERS:" . PHP_EOL;
print_r($repository->findAll());

echo PHP_EOL . "ORDER 1:" . PHP_EOL;
print_r($repository->findById(1));
