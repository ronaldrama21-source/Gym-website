<?php
require_once __DIR__ . '/functions.php';
require_guest();

$token = trim($_GET['token'] ?? '');
$error = get_flash('error');
$success = get_flash('success');

$cssVersion = @filemtime(__DIR__ . '/assets/style.css') ?: time();

if ($token === '') {
    set_flash('error', 'Invalid reset link.');
    redirect('login.php');
}

// Verify token
$pdo = db();
$stmt = $pdo->prepare('
    SELECT id, full_name, email, reset_token_expires 
    FROM users 
    WHERE reset_token = ? AND is_verified = 1
    LIMIT 1
');
$stmt->execute([$token]);
$user = $stmt->fetch();

if (!$user) {
    set_flash('error', 'Invalid or expired reset link.');
    redirect('login.php');
}

// Check if token expired
if (strtotime($user['reset_token_expires']) < time()) {
    set_flash('error', 'Reset link has expired. Please request a new one.');
    redirect('forgot_password.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($password === '' || $confirmPassword === '') {
        $error = 'Both password fields are required.';
    } elseif (strlen($password) < PASSWORD_MIN_LENGTH) {
        $error = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        // Update password and clear reset token
        $stmt = $pdo->prepare('
            UPDATE users 
            SET password_hash = ?, reset_token = NULL, reset_token_expires = NULL 
            WHERE id = ?
        ');
        $stmt->execute([
            password_hash($password, PASSWORD_DEFAULT),
            (int) $user['id']
        ]);

        set_flash('success', 'Password reset successfully. You can now log in.');
        redirect('login.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/style.css?v=<?= e((string) $cssVersion) ?>">
</head>

<body class="auth-page">
    <main class="verify-shell">
        <section class="verify-card">
            <div class="verify-card-inner">
                <div class="verify-head">
                    <h1>Reset Password</h1>
                    <p>Enter your new password for <strong><?= e($user['email']) ?></strong></p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?= e($success) ?></div>
                <?php endif; ?>

                <form method="post" class="verify-form" autocomplete="off" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="verify-field">
                        <label for="password">New Password</label>
                        <input type="password" id="password" name="password" 
                            placeholder="Minimum <?= PASSWORD_MIN_LENGTH ?> characters" required autofocus>
                    </div>

                    <div class="verify-field">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" 
                            placeholder="Repeat password" required>
                    </div>

                    <div class="verify-actions">
                        <button type="submit" class="btn btn-primary">Reset Password</button>
                        <a class="verify-back-link" href="login.php">Back to Login</a>
                    </div>
                </form>

                <div class="verify-note">
                    Choose a strong password with at least <?= PASSWORD_MIN_LENGTH ?> characters.
                </div>
            </div>
        </section>
    </main>
</body>

</html>
