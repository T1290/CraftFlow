<?php

declare(strict_types=1);

return [
    // Connection driver: pdo_mysql (MariaDB, local dev default) or pdo_pgsql (PostgreSQL/Neon, staging/production).
    // PostgreSQL is NOT the unconditional default — set DB_CONNECTION=pdo_pgsql in staging/production env.
    'driver'   => $_ENV['DB_CONNECTION'] ?? 'pdo_mysql',

    'host'     => $_ENV['DB_HOST'] ?? '127.0.0.1',
    'port'     => (int) ($_ENV['DB_PORT'] ?? ($_ENV['DB_CONNECTION'] === 'pdo_pgsql' ? 5432 : 3333)),
    'dbname'   => $_ENV['DB_DATABASE'] ?? 'craftflow',
    'user'     => $_ENV['DB_USERNAME'] ?? 'root',
    'password' => $_ENV['DB_PASSWORD'] ?? '',
    'charset'  => 'utf8mb4',

    // Full connection URL for pooled traffic (Neon DATABASE_URL). When set, individual
    // host/port/dbname/user/password above are overridden by the parsed URL values.
    'url'      => $_ENV['DATABASE_URL'] ?? null,

    // Full connection URL for unpooled / direct access (Neon DATABASE_URL_UNPOOLED),
    // used for migrations and administrative operations.
    'adminUrl' => $_ENV['DATABASE_URL_UNPOOLED'] ?? null,

    // PDO driver options. sslmode=require is added automatically for pdo_pgsql connections.
    'driverOptions' => [],
];