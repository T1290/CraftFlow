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

// ============================================================================
// Service Routes (Appointment Management)
// ============================================================================
$router->add('GET', '/api/services', 'ServiceController@index');
$router->add('POST', '/api/services', 'ServiceController@store');
$router->add('GET', '/api/services/{id}', 'ServiceController@show');
$router->add('PUT', '/api/services/{id}', 'ServiceController@update');
$router->add('DELETE', '/api/services/{id}', 'ServiceController@destroy');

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
// Dashboard Routes
// ============================================================================
$router->add('GET', '/api/dashboard/customer', 'DashboardController@customer');
$router->add('GET', '/api/dashboard/manager', 'DashboardController@manager');
$router->add('GET', '/api/dashboard/worker', 'DashboardController@worker');

// Run the application
$app->run();
