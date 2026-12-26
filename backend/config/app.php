
<?php

use Dotenv\Dotenv;

$rootPath = dirname(__DIR__, 2);

// Load environment variables from the project root
$dotenv = Dotenv::createImmutable($rootPath);
$dotenv->safeLoad();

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
