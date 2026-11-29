<?php
/**
 * CLI Helper: Imports database/schema.sql and database/seed.sql into Azure MySQL 8.0
 * Works natively with MySQL 8.0 `caching_sha2_password` + TLS (unlike older XAMPP MariaDB mysql.exe).
 *
 * Usage:
 *   C:\xampp\php\php.exe database\import_azure.php <host> <user>
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$host = $argv[1] ?? 'thesis-attendance-db.mysql.database.azure.com';
$user = $argv[2] ?? 'thesismikhail';

echo "Connecting to {$host} as {$user}...\n";
echo "Enter Azure MySQL password (then press Enter): ";
$pass = trim((string) fgets(STDIN));

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::MYSQL_ATTR_SSL_CA => '',
];
if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
}

try {
    $pdo = new PDO("mysql:host={$host};port=3306;charset=utf8mb4", $user, $pass, $options);
    echo "Connected successfully over TLS!\n";

    foreach (['schema.sql', 'seed.sql'] as $file) {
        $path = __DIR__ . DIRECTORY_SEPARATOR . $file;
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new RuntimeException("Could not read {$path}");
        }
        // Strip line comments and split statements cleanly
        $lines = preg_split('/\R/', $sql) ?: [];
        $clean = [];
        foreach ($lines as $line) {
            $t = trim($line);
            if ($t === '' || str_starts_with($t, '--')) {
                continue;
            }
            $clean[] = $line;
        }
        $statements = array_filter(array_map('trim', explode(';', implode("\n", $clean))));
        foreach ($statements as $stmt) {
            if ($stmt !== '') {
                $pdo->exec($stmt);
            }
        }
        echo "Imported {$file} (" . count($statements) . " statements).\n";
    }

    $pdo->exec('USE `thesis_attendance`');
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    echo "\nSuccess! Found " . count($tables) . " tables in `thesis_attendance`:\n";
    foreach ($tables as $t) {
        echo "  - {$t}\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
