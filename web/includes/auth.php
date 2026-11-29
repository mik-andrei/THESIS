<?php
declare(strict_types=1);

if (!defined('APP_INIT')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/db.php';

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function verifyCsrf(?string $token): bool
{
    startSecureSession();
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals((string) $_SESSION['csrf_token'], $token);
}

function currentUser(): ?array
{
    startSecureSession();
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    return [
        'id'        => (int) $_SESSION['user_id'],
        'username'  => (string) ($_SESSION['username'] ?? ''),
        'full_name' => (string) ($_SESSION['full_name'] ?? ''),
        'role'      => (string) ($_SESSION['role'] ?? 'gate'),
    ];
}

function requireLogin(): array
{
    $user = currentUser();
    if ($user === null) {
        header('Location: index.php');
        exit;
    }
    return $user;
}

/**
 * RBAC enforcement helper.
 * @param string[] $allowedRoles e.g. ['admin', 'teacher']
 */
function hasRole(array $allowedRoles): bool
{
    $user = currentUser();
    if ($user === null) {
        return false;
    }
    return in_array($user['role'], $allowedRoles, true);
}

function requireRole(array $allowedRoles): array
{
    $user = requireLogin();
    if (!in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        exit('403 Forbidden: Insufficient role permissions.');
    }
    return $user;
}

/**
 * Authenticates Hardware / API calls via X-API-Key header OR logged-in staff session.
 */
function requireHardwareOrStaffAuth(array $staffRoles = ['admin', 'teacher', 'gate']): ?array
{
    $providedKey = $_SERVER['HTTP_X_API_KEY'] ?? ($_POST['api_key'] ?? ($_GET['api_key'] ?? ''));
    if ($providedKey !== '' && hash_equals(HARDWARE_API_KEY, (string) $providedKey)) {
        return ['id' => null, 'username' => 'hardware-bridge', 'full_name' => 'Hardware Bridge', 'role' => 'hardware'];
    }

    $user = currentUser();
    if ($user !== null && in_array($user['role'], $staffRoles, true)) {
        return $user;
    }

    header('Content-Type: application/json; charset=utf-8');
    http_response_code(401);
    echo json_encode([
        'ok'    => false,
        'error' => 'Unauthorized. Provide valid X-API-Key header or sign in with an authorized role.',
    ]);
    exit;
}

function logAudit(?int $userId, string $actorLabel, string $action, string $module): void
{
    try {
        $pdo = getDb();
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        if (str_contains($ip, ',')) {
            $ip = trim(explode(',', $ip)[0]);
        }
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, actor_label, action, module, ip_address) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $actorLabel, $action, $module, substr($ip, 0, 64)]);
    } catch (Throwable $e) {
        // Non-blocking audit logging
    }
}

function roleLabel(string $role): string
{
    return match ($role) {
        'admin'   => 'Administrator',
        'teacher' => 'Class Adviser / Teacher',
        'gate'    => 'Gate Scanner Operator',
        default   => ucfirst($role),
    };
}
