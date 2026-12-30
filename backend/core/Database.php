<?php

declare(strict_types=1);

namespace App\Core;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use RuntimeException;

class Database
{
    private static ?Connection $connection = null;
    private static ?Connection $adminConnection = null;

    /**
     * Establish the primary application connection.
     *
     * Supports:
     * - Individual DB_* environment variables (default: pdo_mysql / MariaDB)
     * - DATABASE_URL (pooled connection, e.g. Neon, for normal application traffic)
     * - SSL (sslmode=require) for PostgreSQL / Neon
     *
     * PostgreSQL is never the unconditional default: DB_CONNECTION defaults to pdo_mysql.
     */
    public static function connect(array $config): Connection
    {
        if (self::$connection === null) {
            try {
                self::$connection = self::buildConnection($config);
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

    /**
     * Establish an unpooled / administrative connection (e.g., for migrations).
     *
     * Uses DATABASE_URL_UNPOOLED when present; otherwise falls back to the primary
     * connection config.
     */
    public static function connectAdmin(array $config): Connection
    {
        if (self::$adminConnection === null) {
            $adminConfig = self::resolveAdminConfig($config);
            try {
                self::$adminConnection = self::buildConnection($adminConfig);
            } catch (\Throwable $exception) {
                error_log('Admin database connection failed: ' . $exception->getMessage());

                throw new RuntimeException(
                    'Unable to establish the admin database connection.',
                    0,
                    $exception
                );
            }
        }

        return self::$adminConnection;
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

    /**
     * Build a Doctrine DBAL connection from resolved configuration.
     */
    private static function buildConnection(array $config): Connection
    {
        $config = self::resolveConnectionConfig($config);

        return DriverManager::getConnection($config);
    }

    /**
     * Resolve the admin connection config: use adminUrl if present, otherwise fall back.
     */
    private static function resolveAdminConfig(array $config): array
    {
        $adminUrl = $config['adminUrl'] ?? null;
        if ($adminUrl === null || $adminUrl === '') {
            unset($config['adminUrl'], $config['url']);
            return self::resolveConnectionConfig($config);
        }

        $adminConfig = $config;
        unset($adminConfig['adminUrl'], $adminConfig['url']);
        $adminConfig['url'] = $adminUrl;

        return self::resolveConnectionConfig($adminConfig);
    }

    /**
     * Resolve connection config: enforce SSL for PostgreSQL, and drop MySQL-only
     * options for pdo_pgsql.
     *
     * DB_CONNECTION is authoritative for the driver (default: pdo_mysql). DATABASE_URL
     * is only consulted when DB_CONNECTION=pdo_pgsql, in which case it provides the
     * connection parameters (host, port, dbname, user, password) for the pooled
     * Neon/PostgreSQL instance. This keeps local MariaDB development working even
     * when DATABASE_URL points at a remote PostgreSQL/Neon instance.
     */
    private static function resolveConnectionConfig(array $config): array
    {
        $url = $config['url'] ?? null;
        unset($config['url'], $config['adminUrl']);

        $driver = $config['driver'] ?? 'pdo_mysql';

        // Only use DATABASE_URL when the driver is PostgreSQL.
        if ($driver === 'pdo_pgsql') {
            $urlPort = null;
            if ($url !== null && $url !== '') {
                $parsed = self::parseDatabaseUrl($url);
                if ($parsed !== null) {
                    // URL overrides connection params but NOT the driver.
                    unset($parsed['driver']);
                    $urlPort = $parsed['port'] ?? null;
                    $config = array_replace($config, $parsed);
                }
            }

            // For PostgreSQL, use the URL port if provided, otherwise 5432.
            // Do not inherit MariaDB's DB_PORT (3333) from .env.
            $config['port'] = (int) ($urlPort ?? 5432);
        } else {
            // Set MySQL default port if not specified.
            if (!isset($config['port']) || $config['port'] === 0) {
                $config['port'] = 3306;
            }
        }

        // Enforce SSL for PostgreSQL / Neon connections.
        if ($driver === 'pdo_pgsql') {
            $driverOptions = $config['driverOptions'] ?? [];
            if (!isset($driverOptions['sslmode'])) {
                $driverOptions['sslmode'] = 'require';
            }
            $config['driverOptions'] = $driverOptions;

            // PostgreSQL uses server UTF-8 encoding; drop the MySQL-specific charset.
            unset($config['charset']);
        }

        return $config;
    }

    /**
     * Parse a DATABASE_URL into Doctrine DBAL connection parameters.
     *
     * Supports mysql://, pdo_mysql://, postgres://, postgresql://, pdo_pgsql:// schemes.
     * Query parameters (e.g. ?sslmode=require) are merged into driverOptions.
     *
     * @return array<string, mixed>|null
     */
    private static function parseDatabaseUrl(string $url): ?array
    {
        $parsed = parse_url($url);
        if ($parsed === false) {
            return null;
        }

        $driver = self::mapSchemeToDriver($parsed['scheme'] ?? '');
        if ($driver === null) {
            return null;
        }

        $params = ['driver' => $driver];

        if (isset($parsed['user'])) {
            $params['user'] = $parsed['user'];
        }
        if (isset($parsed['pass'])) {
            $params['password'] = $parsed['pass'];
        }
        if (isset($parsed['host'])) {
            $params['host'] = $parsed['host'];
        }
        if (isset($parsed['port'])) {
            $params['port'] = (int) $parsed['port'];
        }
        if (isset($parsed['path']) && $parsed['path'] !== '' && $parsed['path'] !== '/') {
            $params['dbname'] = ltrim($parsed['path'], '/');
        }

        // Parse query string into driver options (e.g. sslmode=require).
        if (isset($parsed['query'])) {
            parse_str($parsed['query'], $queryParams);
            if (is_array($queryParams) && $queryParams !== []) {
                $params['driverOptions'] = array_merge(
                    $params['driverOptions'] ?? [],
                    $queryParams
                );
            }
        }

        return $params;
    }

    private static function mapSchemeToDriver(string $scheme): ?string
    {
        $scheme = strtolower($scheme);

        if (in_array($scheme, ['mysql', 'pdo_mysql', 'mysqli'], true)) {
            return 'pdo_mysql';
        }

     if (in_array($scheme, ['postgres', 'postgresql', 'pdo_pgsql'], true)) {
    return 'pdo_pgsql';
}

        return null;
    }
}
