<?php
declare(strict_types=1);

if (!defined('APP_INIT')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/config.php';

/**
 * Singleton PDO connection to Public / Azure Database for MySQL (Flexible Server).
 * Never hardcodes localhost; enforces TLS when DB_SSL_MODE=REQUIRED.
 */
function getDb(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (DB_HOST === '' || DB_USER === '') {
        throw new RuntimeException(
            'Cloud MySQL is not configured yet. Set DB_HOST, DB_PORT, DB_NAME, DB_USER, and DB_PASS in Azure App Service Environment Variables (or .env).'
        );
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 8,
    ];

    if (DB_SSL_MODE !== 'DISABLED') {
        if (DB_SSL_CA !== '' && is_readable(DB_SSL_CA)) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        } else {
            // Encrypted TLS transport for Azure Database for MySQL Flexible Server without requiring bundled CA file path
            if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            }
            $options[PDO::MYSQL_ATTR_SSL_CA] = '';
        }
    }

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    $pdo->exec("SET time_zone = '+08:00'");

    return $pdo;
}
