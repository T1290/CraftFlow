<?php

declare(strict_types=1);

/**
 * Concurrency worker: attempts ONE appointment booking via the real
 * AppointmentService, then prints a JSON result line to stdout.
 *
 * Usage: php booking_attempt.php <customerId> <serviceId> <workerId|0> <date> <start> <end> [unassigned]
 * Exit code is always 0; the JSON payload carries success/failure.
 */

require __DIR__ . '/../bootstrap.php';

use App\Services\AppointmentService;

$customerId = (int) ($argv[1] ?? 0);
$serviceId = (int) ($argv[2] ?? 0);
$workerId = (int) ($argv[3] ?? 0);
$date = (string) ($argv[4] ?? '');
$start = (string) ($argv[5] ?? '');
$end = (string) ($argv[6] ?? '');
$unassigned = ($argv[7] ?? '') === 'unassigned';

$data = [
    'customer_id' => $customerId,
    'service_id' => $serviceId,
    'created_by' => $customerId,
    'creation_source' => 'CUSTOMER',
    'appointment_date' => $date,
    'start_time' => $start,
    'end_time' => $end,
    'purpose' => 'Concurrency test booking',
];
if (!$unassigned && $workerId > 0) {
    $data['assigned_user_id'] = $workerId;
}

try {
    $appt = (new AppointmentService())->create($data);
    echo json_encode(['ok' => true, 'id' => $appt->id]) . PHP_EOL;
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage()]) . PHP_EOL;
}
