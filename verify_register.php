<?php
// verify_register.php
require_once __DIR__ . '/functions.php';
require_guest();

$userId = (int) ($_SESSION['pending_register_user_id'] ?? 0);
if ($userId <= 0) {
    set_flash('error', 'Please register first.');
    redirect('register.php');
}

$stmt = db()->prepare('SELECT id, full_name, email, is_verified, role FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    unset($_SESSION['pending_register_user_id']);
    set_flash('error', 'Pending account not found. Please register again.');
    redirect('register.php');
}

if ((int) $user['is_verified'] === 1) {
    unset($_SESSION['pending_register_user_id']);
    set_flash('success', 'Your account is already verified. Please log in.');
    redirect('login.php');
}

$error = get_flash('error');
$success = get_flash('success');
$cssVersion = @filemtime(__DIR__ . '/assets/style.css') ?: time();
$otpInfo = get_latest_active_otp((int) $user['id'], 'register');
$expiresText = $otpInfo ? format_seconds_remaining($otpInfo['expires_at']) : 'No active OTP';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $otp = trim($_POST['otp'] ?? '');

    if (!preg_match('/^[0-9]{6}$/', $otp)) {
        $error = 'Enter a valid 6-digit OTP.';
    } elseif (!verify_otp_code((int) $user['id'], 'register', $otp)) {
        $error = 'Invalid or expired OTP. Please try again or resend a new code.';
    } else {
        $update = db()->prepare('UPDATE users SET is_verified = 1 WHERE id = ?');
        $update->execute([(int) $user['id']]);

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_name'] = $user['full_name'];
        $_SESSION['last_activity'] = time(); // Set initial activity time
        unset($_SESSION['pending_register_user_id']);

        set_flash('success', 'Account verified successfully. Welcome to ' . APP_NAME . '!');
        redirect(dashboard_path_by_role($user));
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Registration | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/style.css?v=<?= e((string) $cssVersion) ?>">
</head>

<body class="auth-page">
    <main class="auth-shell">
        <section class="auth-card">
            <div class="auth-form-side solo-side">
                <h2 style="text-align: center; font-size: 28px; font-weight: 700; color: #ffffff; margin-bottom: 16px;">Verify Registration</h2>
                <p style="text-align: center; color: #ffffff; font-size: 14px; margin-bottom: 32px;">Enter the OTP sent to <strong><?= e($user['email']) ?></strong></p>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?= e($success) ?></div>
                <?php endif; ?>

                <div class="verify-timer" style="margin-bottom: 24px;">
                    Code expires in: <strong><?= e($expiresText) ?></strong>
                </div>

                <form method="post" class="auth-form" autocomplete="off" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="auth-field">
                        <label for="otp">6-Digit OTP</label>
                        <input type="text" id="otp" name="otp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}"
                            placeholder="123456" required autofocus>
                    </div>

                    <button type="submit" class="btn btn-primary">Verify Account</button>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 16px;">
                        <a class="btn btn-secondary" href="resend_register_otp.php">Resend OTP</a>
                        <a class="btn btn-secondary" href="register.php">Back to Register</a>
                    </div>
                </form>
            </div>
        </section>
    </main>
</body>

</html>