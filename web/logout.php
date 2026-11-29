<?php
declare(strict_types=1);

define('APP_INIT', true);
require_once __DIR__ . '/includes/auth.php';

startSecureSession();
$user = currentUser();
if ($user !== null) {
    logAudit($user['id'], $user['username'], 'Signed out', 'Authentication');
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'] ?? '',
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}
session_destroy();

header('Location: index.php');
exit;
