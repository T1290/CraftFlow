<?php

use Dotenv\Dotenv;

$rootPath = dirname(__DIR__, 2);

// Load environment variables from the project root (.env is gitignored, may not exist)
$dotenv = Dotenv::createImmutable($rootPath);
$dotenv->safeLoad();

// When APP_ENV=staging, also load .env.staging (gitignored, contains Neon credentials).
// Use createMutable() + load() so staging values override any local .env values.
// This is NOT loaded during ordinary local development (APP_ENV=local).
if (($_ENV['APP_ENV'] ?? '') === 'staging' || getenv('APP_ENV') === 'staging') {
    $stagingDotenv = Dotenv::createMutable($rootPath, '.env.staging');
    if (is_file($rootPath . '/.env.staging')) {
        $stagingDotenv->load();
    }
}

return [
    'app_name' => $_ENV['APP_NAME'] ?? 'CraftFlow',

    'app_env' => $_ENV['APP_ENV'] ?? 'local',

    'app_debug' => filter_var(
        $_ENV['APP_DEBUG'] ?? 'false',
        FILTER_VALIDATE_BOOLEAN
    ),

    'app_url' => $_ENV['APP_URL'] ?? 'http://localhost/craftflow',

    'roles' => [
        'Administrator',
        'Production Worker',
        'Customer',
    ],

    'root_path' => $rootPath,
];
