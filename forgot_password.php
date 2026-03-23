<?php
require_once __DIR__ . '/functions.php';
require_guest();

$email = '';
$error = get_flash('error');
$success = get_flash('success');

$cssVersion = @filemtime(__DIR__ . '/assets/style.css') ?: time();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = trim(strtolower($_POST['email'] ?? ''));

    if ($email === '') {
        $error = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $user = find_user_by_email($email);

        if ($user && (int) $user['is_verified'] === 1) {
            // Generate reset token
            $token = bin2hex(random_bytes(32));
            $expiresAt = date('Y-m-d H:i:s', time() + 3600); // 1 hour

            // Store token in database
            $pdo = db();
            $stmt = $pdo->prepare('
                UPDATE users 
                SET reset_token = ?, reset_token_expires = ? 
                WHERE id = ?
            ');
            $stmt->execute([$token, $expiresAt, (int) $user['id']]);

            // Send reset email
            $resetLink = APP_URL . '/reset_password.php?token=' . $token;
            
            try {
                require_once __DIR__ . '/mailer.php';
                
                $subject = APP_NAME . ' - Password Reset Request';
                $html = '
                <div style="font-family:Arial,sans-serif;background:#0f172a;padding:24px;color:#e5e7eb;">
                    <div style="max-width:600px;margin:auto;background:#111827;border-radius:18px;overflow:hidden;border:1px solid #334155;">
                        <div style="padding:28px;background:linear-gradient(135deg,#22c55e,#0f766e);color:white;">
                            <h1 style="margin:0;font-size:26px;">' . APP_NAME . '</h1>
                            <p style="margin:10px 0 0;">Password Reset Request</p>
                        </div>
                        <div style="padding:28px;">
                            <p>Hello ' . htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8') . ',</p>
                            <p>We received a request to reset your password. Click the button below to reset it:</p>
                            <div style="text-align:center;margin:24px 0;">
                                <a href="' . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . '" 
                                   style="display:inline-block;padding:14px 28px;background:#22c55e;color:white;text-decoration:none;border-radius:8px;font-weight:bold;">
                                    Reset Password
                                </a>
                            </div>
                            <p>Or copy and paste this link into your browser:</p>
                            <p style="word-break:break-all;color:#22c55e;">' . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . '</p>
                            <p>This link expires in <strong>1 hour</strong>.</p>
                            <p>If you did not request this, you can safely ignore this email.</p>
                        </div>
                    </div>
                </div>';

                $plain = APP_NAME . ' Password Reset. Click this link: ' . $resetLink . ' (expires in 1 hour)';
                
                $mailResult = send_mail_message($user['email'], $user['full_name'], $subject, $html, $plain);
            } catch (Throwable $e) {
                $mailResult = ['ok' => false, 'message' => $e->getMessage()];
            }

            if ($mailResult['ok']) {
                set_flash('success', 'Password reset link has been sent to your email.');
            } else {
                set_flash('error', 'Failed to send reset email: ' . $mailResult['message']);
            }
        } else {
            // Don't reveal if email exists or not (security best practice)
            set_flash('success', 'If that email exists, a password reset link has been sent.');
        }

        redirect('forgot_password.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/style.css?v=<?= e((string) $cssVersion) ?>">
</head>

<body class="auth-page">
    <main class="auth-shell">
        <section class="auth-card">
            <div class="auth-form-side solo-side">
                <h2 style="text-align: center; font-size: 28px; font-weight: 700; color: #ffffff; margin-bottom: 40px;">Forgot Password</h2>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?= e($success) ?></div>
                <?php endif; ?>

                <form method="post" class="auth-form" autocomplete="off" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="auth-field">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" value="<?= e($email) ?>"
                            placeholder="member@gmail.com" required autofocus>
                    </div>

                    <div style="text-align: center; margin-bottom: 24px;">
                        <span style="color: #ffffff; font-size: 14px;">Remember your password? <a href="login.php" style="color: var(--accent); text-decoration: none; font-weight: 500;">Back to Login</a></span>
                    </div>

                    <button type="submit" class="btn btn-primary">Send Reset Link</button>
                </form>

                <div style="text-align: center; margin-top: 24px; padding: 16px; background: rgba(255, 255, 255, 0.03); border-radius: 12px; border: 1px solid rgba(255, 255, 255, 0.08);">
                    <span style="color: #ffffff; font-size: 14px; line-height: 1.5;">You will receive an email with instructions to reset your password.</span>
                </div>
            </div>
        </section>
    </main>
</body>

</html>
