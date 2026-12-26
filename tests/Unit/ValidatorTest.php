<?php

declare(strict_types=1);

/**
 * CraftFlow Validator Unit Tests
 *
 * Tests: AppointmentValidator validation logic for create, reschedule, service data.
 */

require_once __DIR__ . '/../TestRunner.php';

use App\Core\Request;
use App\Validators\AppointmentValidator;

echo "=== Validator Unit Tests ===\n";

$validator = new AppointmentValidator();

// Helper: Create a mock request
function makeRequest(array $data): Request
{
    $request = new Request(
        'POST',
        '/api/appointments',
        $data, // query
        $data, // body
        [],    // headers
        [],    // files
        [],    // cookies
        [],    // session
    );
    return $request;
}

// VAL-01: Valid appointment creation data
function testVal01(): void
{
    global $validator;

    $request = makeRequest([
        'customer_id' => '1',
        'service_id' => '1',
        'appointment_date' => '2027-10-01',
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
        'purpose' => 'Test consultation',
    ]);

    $errors = $validator->validateCreate($request);

    if (!$validator->hasErrors()) {
        pass('VAL-01', 'Valid appointment data passes validation');
    } else {
        fail('VAL-01', 'Valid data rejected: ' . json_encode($errors));
    }
}

// VAL-02: Missing required fields
function testVal02(): void
{
    global $validator;

    $request = makeRequest([
        'customer_id' => '',
        'service_id' => '',
        'appointment_date' => '',
        'start_time' => '',
        'end_time' => '',
        'purpose' => '',
    ]);

    $errors = $validator->validateCreate($request);

    if ($validator->hasErrors() && isset($errors['customer_id']) && isset($errors['service_id']) && isset($errors['purpose'])) {
        pass('VAL-02', 'Missing required fields correctly detected');
    } else {
        fail('VAL-02', 'Missing required fields not detected: ' . json_encode($errors));
    }
}

// VAL-03: End time before start time
function testVal03(): void
{
    global $validator;

    $request = makeRequest([
        'customer_id' => '1',
        'service_id' => '1',
        'appointment_date' => '2027-10-01',
        'start_time' => '10:00:00',
        'end_time' => '09:00:00',
        'purpose' => 'Invalid time test',
    ]);

    $errors = $validator->validateCreate($request);

    if ($validator->hasErrors() && isset($errors['end_time'])) {
        pass('VAL-03', 'End time before start time correctly rejected');
    } else {
        fail('VAL-03', 'End time before start time not rejected');
    }
}

// VAL-04: Past date rejected
function testVal04(): void
{
    global $validator;

    $request = makeRequest([
        'customer_id' => '1',
        'service_id' => '1',
        'appointment_date' => '2020-01-01',
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
        'purpose' => 'Past date test',
    ]);

    $errors = $validator->validateCreate($request);

    if ($validator->hasErrors() && isset($errors['appointment_date'])) {
        pass('VAL-04', 'Past date correctly rejected');
    } else {
        fail('VAL-04', 'Past date not rejected');
    }
}

// VAL-05: Invalid date format
function testVal05(): void
{
    global $validator;

    $request = makeRequest([
        'customer_id' => '1',
        'service_id' => '1',
        'appointment_date' => '01-10-2027', // Wrong format
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
        'purpose' => 'Invalid format test',
    ]);

    $errors = $validator->validateCreate($request);

    if ($validator->hasErrors() && isset($errors['appointment_date'])) {
        pass('VAL-05', 'Invalid date format correctly rejected');
    } else {
        fail('VAL-05', 'Invalid date format not rejected');
    }
}

// VAL-06: Invalid time format
function testVal06(): void
{
    global $validator;

    $request = makeRequest([
        'customer_id' => '1',
        'service_id' => '1',
        'appointment_date' => '2027-10-01',
        'start_time' => '9:00', // Wrong format
        'end_time' => '10:00:00',
        'purpose' => 'Invalid time format test',
    ]);

    $errors = $validator->validateCreate($request);

    if ($validator->hasErrors() && isset($errors['start_time'])) {
        pass('VAL-06', 'Invalid time format correctly rejected');
    } else {
        fail('VAL-06', 'Invalid time format not rejected');
    }
}

// VAL-07: Valid reschedule data
function testVal07(): void
{
    global $validator;

    $request = makeRequest([
        'appointment_date' => '2027-10-05',
        'start_time' => '11:00:00',
        'end_time' => '12:00:00',
    ]);

    $errors = $validator->validateReschedule($request);

    if (!$validator->hasErrors()) {
        pass('VAL-07', 'Valid reschedule data passes validation');
    } else {
        fail('VAL-07', 'Valid reschedule data rejected: ' . json_encode($errors));
    }
}

// VAL-08: Valid service data
function testVal08(): void
{
    global $validator;

    $request = makeRequest([
        'service_name' => 'Consultation',
        'duration_minutes' => '60',
        'description' => 'Initial consultation',
    ]);

    $errors = $validator->validateService($request);

    if (!$validator->hasErrors()) {
        pass('VAL-08', 'Valid service data passes validation');
    } else {
        fail('VAL-08', 'Valid service data rejected: ' . json_encode($errors));
    }
}

// VAL-09: Invalid service duration
function testVal09(): void
{
    global $validator;

    $request = makeRequest([
        'service_name' => 'Test',
        'duration_minutes' => '0',
    ]);

    $errors = $validator->validateService($request);

    if ($validator->hasErrors() && isset($errors['duration_minutes'])) {
        pass('VAL-09', 'Invalid service duration correctly rejected');
    } else {
        fail('VAL-09', 'Invalid service duration not rejected');
    }
}

// VAL-10: Purpose too long
function testVal10(): void
{
    global $validator;

    $request = makeRequest([
        'customer_id' => '1',
        'service_id' => '1',
        'appointment_date' => '2027-10-01',
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
        'purpose' => str_repeat('A', 201), // Over 200 chars
    ]);

    $errors = $validator->validateCreate($request);

    if ($validator->hasErrors() && isset($errors['purpose'])) {
        pass('VAL-10', 'Purpose too long correctly rejected');
    } else {
        fail('VAL-10', 'Purpose too long not rejected');
    }
}

// Execute tests
testVal01();
testVal02();
testVal03();
testVal04();
testVal05();
testVal06();
testVal07();
testVal08();
testVal09();
testVal10();

echo "\n=== Validator Unit Tests Complete ===\n";
