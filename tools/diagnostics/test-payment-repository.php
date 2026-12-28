
<?php

require 'vendor/autoload.php';

$config = require 'backend/config/database.php';

\App\Core\Database::connect($config);

$repository = new \App\Repositories\PaymentRepository();

echo "PAYMENT SUBMISSIONS:" . PHP_EOL;
print_r($repository->findSubmissions());

echo PHP_EOL . "ORDER 1 PAYMENT SUMMARY:" . PHP_EOL;
print_r($repository->getOrderPaymentSummary(1));

echo PHP_EOL . "ORDER 1 PAYMENT LOCK LOOKUP:" . PHP_EOL;

\App\Core\Database::getConnection()->beginTransaction();

try {
    print_r($repository->findOrderForPaymentUpdate(1));
    \App\Core\Database::getConnection()->rollBack();
} catch (\Throwable $e) {
    \App\Core\Database::getConnection()->rollBack();
    throw $e;
}
