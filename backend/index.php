<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Core\Application;
use App\Core\Database;

$appConfig = require __DIR__ . '/config/app.php';
$config = require __DIR__ . '/config/database.php';

// CORS support for decoupled Render Static Site frontend
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedRaw = (string) ($_ENV['CORS_ALLOWED_ORIGINS'] ?? $_ENV['FRONTEND_URL'] ?? '');
$allowedOrigins = array_filter(array_map('trim', explode(',', $allowedRaw)));
$isCrossOrigin = $origin !== '' && in_array($origin, $allowedOrigins, true);

if ($isCrossOrigin) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept');
    header('Vary: Origin');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Start session (must be before any output)
if (session_status() === PHP_SESSION_NONE) {
    // Detect HTTPS directly or behind a TLS-terminating proxy.
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    // Reject uninitialized session IDs instead of accepting attacker-supplied ones.
    ini_set('session.use_strict_mode', '1');

    // session.use_only_cookies defaults to 1 and is PHP_INI_PERDIR,
    // so it cannot be changed here; it is enforced via php.ini/.user.ini.

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => ($isHttps && $isCrossOrigin) ? 'None' : 'Lax',
    ]);

    session_start();
}

// Establish database connection
Database::connect($config);

// Initialize application
$app = new Application($config);

// Define routes
$router = $app->getRouter();

// Health check
$router->add('GET', '/api/health', 'HealthController@check');
$router->add('GET', '/health', 'HealthController@check');

// ============================================================================
// Authentication Routes
// ============================================================================
$router->add('POST', '/api/auth/login', 'AuthController@login');
$router->add('POST', '/api/auth/register', 'AuthController@register');
$router->add('POST', '/api/auth/logout', 'AuthController@logout');
$router->add('GET', '/api/auth/me', 'AuthController@me');
$router->add('POST', '/api/auth/change-password', 'AuthController@changePassword');
$router->add('POST', '/api/auth/forgot-password', 'AuthController@forgotPassword');
$router->add('POST', '/api/auth/reset-password/validate', 'AuthController@validateResetToken');
$router->add('POST', '/api/auth/reset-password', 'AuthController@resetPassword');
$router->add('POST', '/api/auth/verify-email', 'EmailVerificationController@verify');
$router->add('POST', '/api/auth/resend-verification', 'EmailVerificationController@resend');

// ============================================================================
// Service Routes (Appointment Management)
// ============================================================================
$router->add('GET', '/api/services', 'ServiceController@index');
$router->add('POST', '/api/services', 'ServiceController@store');
$router->add('GET', '/api/services/{id}', 'ServiceController@show');
$router->add('PUT', '/api/services/{id}', 'ServiceController@update');
$router->add('DELETE', '/api/services/{id}', 'ServiceController@destroy');

// ============================================================================
// Worker Management Routes
// ============================================================================
$router->add('GET', '/api/workers', 'WorkerController@index');
$router->add('POST', '/api/workers', 'WorkerController@store');
$router->add('GET', '/api/workers/{id}', 'WorkerController@show');
$router->add('PUT', '/api/workers/{id}', 'WorkerController@update');
$router->add('PUT', '/api/workers/{id}/status', 'WorkerController@updateStatus');
$router->add('DELETE', '/api/workers/{id}', 'WorkerController@destroy');

// ============================================================================
// Appointment Routes (Appointment Management)
// ============================================================================
$router->add('GET', '/api/appointments', 'AppointmentController@index');
$router->add('POST', '/api/appointments', 'AppointmentController@store');
$router->add('GET', '/api/appointments/{id}', 'AppointmentController@show');
$router->add('PUT', '/api/appointments/{id}', 'AppointmentController@update');
$router->add('DELETE', '/api/appointments/{id}', 'AppointmentController@destroy');
$router->add('PUT', '/api/appointments/{id}/approve', 'AppointmentController@approve');
$router->add('PUT', '/api/appointments/{id}/reject', 'AppointmentController@reject');
$router->add('PUT', '/api/appointments/{id}/reschedule', 'AppointmentController@reschedule');
$router->add('PUT', '/api/appointments/{id}/cancel', 'AppointmentController@cancel');
$router->add('PUT', '/api/appointments/{id}/complete', 'AppointmentController@complete');
$router->add('PUT', '/api/appointments/{id}/no-show', 'AppointmentController@noShow');
$router->add('PUT', '/api/appointments/{id}/assign-worker', 'AppointmentController@assignWorker');
$router->add('GET', '/api/appointments/availability', 'AppointmentController@checkAvailability');
$router->add('GET', '/api/appointments/history/{id}', 'AppointmentController@history');

// ============================================================================
// Order Management Routes
// ============================================================================
$router->add('GET', '/api/orders', 'OrderController@index');
$router->add('POST', '/api/orders', 'OrderController@store');
$router->add('GET', '/api/orders/{id}', 'OrderController@show');
$router->add('PUT', '/api/orders/{id}/pricing', 'OrderController@updatePricing');
// ============================================================================
// Payment Management Routes
// ============================================================================
$router->add('GET', '/api/payments', 'PaymentController@index');
$router->add('POST', '/api/payments', 'PaymentController@store');
$router->add('POST', '/api/payments/{id}/approve', 'PaymentController@approve');
$router->add('POST', '/api/payments/{id}/reject', 'PaymentController@reject');
$router->add('POST', '/api/payments/record', 'PaymentController@record');

// ============================================================================
// Dashboard Routes
// ============================================================================
$router->add('GET', '/api/dashboard/customer', 'DashboardController@customer');
$router->add('GET', '/api/dashboard/manager', 'DashboardController@manager');
$router->add('GET', '/api/dashboard/worker', 'DashboardController@worker');

// ============================================================================
// Production Task Routes
// ============================================================================
$router->add('GET', '/api/tasks', 'TaskController@index');
$router->add('POST', '/api/tasks', 'TaskController@store');
$router->add('GET', '/api/tasks/{id}', 'TaskController@show');
$router->add('PUT', '/api/tasks/{id}', 'TaskController@update');

// ============================================================================
// Inventory Routes (manager only)
// ============================================================================
$router->add('GET', '/api/inventory/materials', 'InventoryController@materials');
$router->add('POST', '/api/inventory/materials', 'InventoryController@storeMaterial');
$router->add('GET', '/api/inventory/materials/{id}', 'InventoryController@showMaterial');
$router->add('PUT', '/api/inventory/materials/{id}', 'InventoryController@updateMaterial');
$router->add('DELETE', '/api/inventory/materials/{id}', 'InventoryController@destroyMaterial');
$router->add('GET', '/api/inventory/transactions', 'InventoryController@transactions');
$router->add('POST', '/api/inventory/transactions', 'InventoryController@storeTransaction');

// ============================================================================
// Delivery Routes (manager only)
// ============================================================================
$router->add('GET', '/api/deliveries', 'OrderController@deliveries');
$router->add('PUT', '/api/orders/{id}/delivery', 'OrderController@updateDelivery');

// ============================================================================
// Report, Audit Log, Customer Directory & Profile Routes
// ============================================================================
$router->add('GET', '/api/reports/summary', 'ReportController@summary');
$router->add('GET', '/api/audit-logs', 'AuditLogController@index');
$router->add('GET', '/api/customers', 'CustomerController@index');
$router->add('PUT', '/api/profile', 'ProfileController@update');

// ============================================================================
// Notification Routes (all authenticated roles, own notifications only)
// ============================================================================
$router->add('GET', '/api/notifications', 'NotificationController@index');
$router->add('POST', '/api/notifications/{id}/read', 'NotificationController@markRead');
$router->add('POST', '/api/notifications/read-all', 'NotificationController@markAllRead');

// Run the application
$app->run();
