<?php
declare(strict_types=1);
$pdo = new PDO('mysql:host=127.0.0.1;port=3333;dbname=craftflow', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
echo 'DB=' . $pdo->query('SELECT DATABASE()')->fetchColumn() . PHP_EOL;
echo 'VER=' . $pdo->query('SELECT VERSION()')->fetchColumn() . PHP_EOL;
$cols = $pdo->query('SHOW COLUMNS FROM users')->fetchAll();
echo 'USERS COLS: ' . implode(',', array_column($cols, 'Field')) . PHP_EOL;
$mcols = $pdo->query('SHOW COLUMNS FROM materials')->fetchAll();
echo 'MAT COLS: ' . implode(',', array_column($mcols, 'Field')) . PHP_EOL;
echo "--- USERS ---" . PHP_EOL;
foreach ($pdo->query('SELECT user_id, full_name, username, email, role, account_status, CHAR_LENGTH(password_hash) AS hash_len, LEFT(password_hash, 7) AS hash_prefix FROM users ORDER BY user_id') as $r) {
    echo json_encode($r) . PHP_EOL;
}
echo "--- MATERIALS ---" . PHP_EOL;
foreach ($pdo->query('SELECT material_id, material_name, unit, quantity_available, minimum_stock_level, unit_cost FROM materials ORDER BY material_id') as $r) {
    echo json_encode($r) . PHP_EOL;
}
echo "--- COUNTS ---" . PHP_EOL;
foreach (['users','materials','services','orders','appointments','production_tasks','payments','payment_submissions','notifications','audit_logs','stock_transactions'] as $t) {
    try {
        echo $t . '=' . $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn() . PHP_EOL;
    } catch (Throwable $e) {
        echo $t . ' ERR ' . $e->getMessage() . PHP_EOL;
    }
}
echo "--- SERVICES ---" . PHP_EOL;
foreach ($pdo->query('SELECT service_id, service_name, is_active FROM services ORDER BY service_id') as $r) {
    echo json_encode($r) . PHP_EOL;
}
