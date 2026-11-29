<?php
declare(strict_types=1);

define('APP_INIT', true);
require_once __DIR__ . '/includes/auth.php';

startSecureSession();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid session token. Please reload the page.';
    } else {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));
        $role     = trim((string) ($_POST['role'] ?? 'teacher'));
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['confirm_password'] ?? '');
        $regCode  = trim((string) ($_POST['reg_code'] ?? ''));

        $expectedCode = match ($role) {
            'admin'   => ADMIN_REG_CODE,
            'teacher' => TEACHER_REG_CODE,
            'gate'    => GATE_REG_CODE,
            default   => '',
        };

        if ($fullName === '' || $username === '' || $email === '' || $password === '' || $regCode === '') {
            $error = 'Please complete all required fields.';
        } elseif (!in_array($role, ['admin', 'teacher', 'gate'], true)) {
            $error = 'Invalid role selected.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } elseif ($expectedCode === '' || !hash_equals($expectedCode, $regCode)) {
            $error = 'Invalid role authorization code.';
        } else {
            try {
                $pdo = getDb();
                $chk = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
                $chk->execute([$username, $email]);
                if ($chk->fetch()) {
                    $error = 'Username or email is already registered.';
                } else {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $ins = $pdo->prepare(
                        'INSERT INTO users (username, email, password_hash, full_name, role, is_active)
                         VALUES (?, ?, ?, ?, ?, 1)'
                    );
                    $ins->execute([$username, $email, $hash, $fullName, $role]);
                    $newId = (int) $pdo->lastInsertId();
                    logAudit($newId, $username, "Registered new {$role} account", 'Users');
                    $success = 'Staff account created cleanly. You can now sign in.';
                }
            } catch (Throwable $e) {
                $error = 'Database error: ' . $e->getMessage();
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
    <title>Staff Registration — Attendance Monitoring System</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
    <main class="auth-container">
        <section class="auth-card">
            <div class="auth-brand">
                <div class="brand-badge">DLSU-D</div>
                <div>
                    <h1>Staff Registration</h1>
                    <p>Create a Role-Based Staff Account</p>
                </div>
            </div>

            <div class="divider"></div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($success !== ''): ?>
                <div class="alert alert-success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form method="POST" action="register.php" class="stack-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

                <div class="field">
                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name" placeholder="Juan Dela Cruz" required>
                </div>

                <div class="grid-2">
                    <div class="field">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" placeholder="jdelacruz" required>
                    </div>
                    <div class="field">
                        <label for="role">Assigned Role (RBAC)</label>
                        <select id="role" name="role" required>
                            <option value="teacher">Teacher / Class Adviser</option>
                            <option value="gate">Gate Scanner Operator</option>
                            <option value="admin">System Administrator</option>
                        </select>
                    </div>
                </div>

                <div class="field">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" placeholder="staff@school.edu.ph" required>
                </div>

                <div class="grid-2">
                    <div class="field">
                        <label for="password">Password (min 8 chars)</label>
                        <input type="password" id="password" name="password" required>
                    </div>
                    <div class="field">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required>
                    </div>
                </div>

                <div class="field">
                    <label for="reg_code">Role Authorization Code</label>
                    <input type="password" id="reg_code" name="reg_code" placeholder="Provided by school administrator" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Create Staff Account</button>
            </form>

            <div class="auth-footer-links">
                <span>Already registered?</span>
                <a href="index.php">Back to Sign In</a>
            </div>
        </section>
    </main>
</body>
</html>
