<?php
declare(strict_types=1);

define('APP_INIT', true);
require_once __DIR__ . '/includes/auth.php';

startSecureSession();

if (currentUser() !== null) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$dbReady = true;
$dbNotice = '';

try {
    getDb();
} catch (Throwable $e) {
    $dbReady = false;
    $dbNotice = $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $dbReady) {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid session token. Please refresh and try again.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Please enter both username and password.';
        } else {
            try {
                $pdo = getDb();
                $stmt = $pdo->prepare(
                    'SELECT id, username, password_hash, full_name, role, is_active
                     FROM users
                     WHERE username = ? OR email = ?
                     LIMIT 1'
                );
                $stmt->execute([$username, $username]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($password, (string) $user['password_hash'])) {
                    $error = 'Invalid username or password.';
                    logAudit(null, $username, 'Failed login attempt', 'Authentication');
                } elseif ((int) $user['is_active'] !== 1) {
                    $error = 'This account has been deactivated by an administrator.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id']   = (int) $user['id'];
                    $_SESSION['username']  = (string) $user['username'];
                    $_SESSION['full_name'] = (string) $user['full_name'];
                    $_SESSION['role']      = (string) $user['role'];

                    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')
                        ->execute([(int) $user['id']]);
                    logAudit((int) $user['id'], (string) $user['username'], 'Signed in (' . $user['role'] . ')', 'Authentication');

                    header('Location: dashboard.php');
                    exit;
                }
            } catch (Throwable $e) {
                $error = 'Database connection error: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — Attendance Monitoring System</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
    <main class="auth-container">
        <section class="auth-card">
            <div class="auth-brand">
                <div class="brand-badge">DLSU-D</div>
                <div>
                    <h1>Attendance Monitoring</h1>
                    <p>RFID &amp; SMS Pattern Analysis Portal</p>
                </div>
            </div>

            <div class="divider"></div>

            <div class="auth-heading">
                <h2>Staff Sign In</h2>
                <p>Role-based portal for Administrators, Class Advisers, and Gate Operators.</p>
            </div>

            <?php if (!$dbReady): ?>
                <div class="alert alert-warning">
                    <strong>Cloud Database Not Configured:</strong>
                    <?= htmlspecialchars($dbNotice, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="index.php" class="stack-form" autocomplete="on">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

                <div class="field">
                    <label for="username">Username or Email</label>
                    <input type="text" id="username" name="username" placeholder="e.g. admin, teacher, or gate" required autofocus>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Enter password" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block" <?= !$dbReady ? 'disabled' : '' ?>>
                    Sign In
                </button>
            </form>

            <div class="auth-footer-links">
                <span>Need an authorized staff account?</span>
                <a href="register.php">Register Account</a>
            </div>

            <footer class="auth-meta">
                <span>Standalone &amp; Cloud Attendance System</span>
                <span>RBAC Secured</span>
            </footer>
        </section>
    </main>
</body>
</html>
