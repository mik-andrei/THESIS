<?php
declare(strict_types=1);

define('APP_INIT', true);
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = getDb();
    $ver = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    echo json_encode([
        'ok'         => true,
        'service'    => 'Attendance Cloud API',
        'mysql'      => 'connected',
        'db_version' => $ver,
        'timestamp'  => date('c'),
    ]);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode([
        'ok'      => false,
        'service' => 'Attendance Cloud API',
        'mysql'   => 'disconnected',
        'error'   => $e->getMessage(),
    ]);
}
