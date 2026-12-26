<?php

declare(strict_types=1);

namespace App\Core;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use RuntimeException;

class Database
{
    private static ?Connection $connection = null;

    public static function connect(array $config): Connection
    {
        if (self::$connection === null) {
            try {
                self::$connection = DriverManager::getConnection($config);
            } catch (\Throwable $exception) {
                error_log('Database connection failed: ' . $exception->getMessage());

                throw new RuntimeException(
                    'Unable to establish the database connection.',
                    0,
                    $exception
                );
            }
        }

        return self::$connection;
    }

    public static function getConnection(): Connection
    {
        if (self::$connection === null) {
            throw new RuntimeException(
                'Database is not connected. Call Database::connect() first.'
            );
        }

        return self::$connection;
    }
}
