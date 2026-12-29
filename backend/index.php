<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Core\Application;
use App\Core\Database;

$appConfig = require __DIR__ . '/config/app.php';
$config = require __DIR__ . '/config/database.php';

// Start session (must be before any output)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Establish database connection
Database::connect($config);

// Initialize application
$app = new Application($config);

// Define routes
$router = $app->getRouter();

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

// Run the application
$app->run();
