<?php
declare(strict_types=1);

if (!defined('APP_INIT')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Loads .env key=value pairs if present (for non-Azure or staging environments)
 * without overriding real Azure App Service Environment Variables.
 */
function loadEnvFile(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }
        [$key, $val] = explode('=', $trimmed, 2);
        $key = trim($key);
        $val = trim($val);
        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }
        if ($key !== '' && getenv($key) === false && !isset($_ENV[$key])) {
            putenv("{$key}={$val}");
            $_ENV[$key] = $val;
        }
    }
}

loadEnvFile(dirname(__DIR__, 2) . '/.env');
loadEnvFile(dirname(__DIR__) . '/.env');

function env(string $key, string $default = ''): string
{
    // Azure App Service sometimes prefixes custom settings with APPSETTING_
    $val = getenv($key);
    if ($val === false || $val === '') {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv('APPSETTING_' . $key);
    }
    return ($val === false || $val === null || $val === '') ? $default : (string) $val;
}

date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Manila'));

define('DB_HOST', env('DB_HOST', ''));
define('DB_PORT', env('DB_PORT', '3306'));
define('DB_NAME', env('DB_NAME', 'thesis_attendance'));
define('DB_USER', env('DB_USER', ''));
define('DB_PASS', env('DB_PASS', ''));
define('DB_SSL_MODE', strtoupper(env('DB_SSL_MODE', 'REQUIRED')));
define('DB_SSL_CA', env('DB_SSL_CA', ''));

define('HARDWARE_API_KEY', env('HARDWARE_API_KEY', 'thesis-dev-hardware-key-2026'));
define('ADMIN_REG_CODE', env('ADMIN_REG_CODE', 'THESIS-ADMIN-2026'));
define('TEACHER_REG_CODE', env('TEACHER_REG_CODE', 'THESIS-TEACHER-2026'));
define('GATE_REG_CODE', env('GATE_REG_CODE', 'THESIS-GATE-2026'));
