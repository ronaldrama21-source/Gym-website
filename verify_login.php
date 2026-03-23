<?php
// verify_login.php
require_once __DIR__ . '/functions.php';
require_guest();

$userId = (int) ($_SESSION['pending_login_user_id'] ?? 0);

if ($userId <= 0) {
    set_flash('error', 'Please log in first.');
    redirect('login.php');
}

$stmt = db()->prepare('SELECT id, full_name, email, is_verified, role FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user || (int) $user['is_verified'] !== 1) {
    unset($_SESSION['pending_login_user_id']);
    set_flash('error', 'User not found or not verified.');
    redirect('login.php');
}

// Check if phone_number column exists and get phone number
$userHasPhone = false;
try {
    $stmt = db()->prepare('SELECT phone_number FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $phoneData = $stmt->fetch();
    $user['phone_number'] = $phoneData['phone_number'] ?? '';
    $userHasPhone = !empty($user['phone_number']);
} catch (Exception $e) {
    // phone_number column doesn't exist yet
    $user['phone_number'] = '';
    $userHasPhone = false;
}

// Check if user has already selected OTP method and sent OTP
$otpMethod = $_SESSION['login_otp_method'] ?? null;
$otpSent = $_SESSION['login_otp_sent'] ?? false;

$error = get_flash('error');
$success = get_flash('success');
$otpInfo = $otpSent ? get_latest_active_otp((int) $user['id'], 'login') : null;
$expiresText = $otpInfo ? format_seconds_remaining($otpInfo['expires_at']) : 'No active OTP';
$cssVersion = @filemtime(__DIR__ . '/assets/style.css') ?: time();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    // Handle OTP method selection
    if (isset($_POST['select_method'])) {
        // Generate and send OTP via email only
        $otp = issue_otp((int) $user['id'], 'login', 'email');
        
        try {
            require_once __DIR__ . '/mailer.php';
            $result = send_otp_email($user['email'], $user['full_name'], $otp, 'login');
            
            if ($result['ok']) {
                $_SESSION['login_otp_method'] = 'email';
                $_SESSION['login_otp_sent'] = true;
                $success = 'OTP sent to your email address.';
            } else {
                $error = 'Failed to send email: ' . $result['message'];
            }
        } catch (Throwable $e) {
            $error = 'Email service error: ' . $e->getMessage();
        }
    }
    
    // Handle OTP verification
    elseif (isset($_POST['verify_otp'])) {
        if (!$otpSent || !$otpMethod) {
            $error = 'Please select OTP delivery method first.';
        } else {
            $otp = trim($_POST['otp'] ?? '');

            if (!preg_match('/^[0-9]{6}$/', $otp)) {
                $error = 'Enter a valid 6-digit OTP.';
            } else {
                $otpRecord = get_latest_active_otp((int) $user['id'], 'login');
                
                if (!$otpRecord) {
                    $error = 'No active OTP found. Please request a new OTP code.';
                } elseif (strtotime($otpRecord['expires_at']) <= time()) {
                    $error = 'OTP has expired. Please request a new code.';
                } elseif (!verify_otp_code((int) $user['id'], 'login', $otp)) {
                    $deliveryType = $otpMethod === 'email' ? 'email' : 'SMS';
                    $error = "Invalid OTP code. Please check your $deliveryType and try again.";
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $user['id'];
                    $_SESSION['user_name'] = $user['full_name'];
                    $_SESSION['last_activity'] = time();
                    unset($_SESSION['pending_login_user_id'], $_SESSION['login_otp_method'], $_SESSION['login_otp_sent']);

                    set_flash('success', 'Login successful. Welcome back, ' . $user['full_name'] . '!');
                    redirect(dashboard_path_by_role($user));
                }
            }
        }
    }
    
    // Handle bypass login (for development)
    elseif (isset($_POST['bypass_login']) && $_POST['bypass_login'] === '1') {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_name'] = $user['full_name'];
        $_SESSION['last_activity'] = time();
        unset($_SESSION['pending_login_user_id'], $_SESSION['login_otp_method'], $_SESSION['login_otp_sent']);
        
        set_flash('success', 'Login successful (bypassed). Welcome back, ' . $user['full_name'] . '!');
        redirect(dashboard_path_by_role($user));
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Login | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/style.css?v=<?= e((string) $cssVersion) ?>">
    <style>
        /* Dark theme input fields */
        .auth-field input {
            background: #1a1d29 !important;
            color: #e5eef7 !important;
            border: 1px solid rgba(148, 163, 184, 0.2) !important;
        }
        .auth-field input::placeholder {
            color: rgba(148, 163, 184, 0.5) !important;
        }
        .auth-field input:focus {
            background: #1f2937 !important;
            border-color: var(--accent) !important;
            color: #ffffff !important;
        }
        .auth-field label {
            color: #e5eef7 !important;
        }
    </style>
</head>

<body class="auth-page" style="background: linear-gradient(rgba(0, 0, 0, 0.65), rgba(0, 0, 0, 0.65)), url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?w=1920&q=80') center/cover no-repeat fixed !important;">
    <main class="auth-shell" style="background: transparent !important;">
        <section class="auth-card">
            <div class="auth-form-side solo-side">
                <div style="text-align: center; margin-bottom: 32px;">
                    <h1 style="font-size: 32px; font-weight: 800; color: #ffffff; margin: 0 0 8px 0;">Verify Login</h1>
                    <p style="color: var(--muted); font-size: 15px; margin: 0;">Enter the verification code to continue</p>
                </div>
                
                <?php if ($otpSent): ?>
                    <div style="background: rgba(34, 197, 94, 0.1); border: 1px solid rgba(34, 197, 94, 0.3); border-radius: 12px; padding: 16px; margin-bottom: 24px; text-align: center;">
                        <p style="color: #d1fae5; font-size: 14px; margin: 0;">
                            📧 OTP code sent to <strong><?= e($user['email']) ?></strong>
                        </p>
                        <p style="color: var(--muted); font-size: 13px; margin: 8px 0 0 0;">
                            Code expires in: <strong style="color: var(--primary);"><?= e($expiresText) ?></strong>
                        </p>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?= e($success) ?></div>
                <?php endif; ?>

                <?php if (!$otpSent): ?>
                    <!-- OTP was not sent automatically, show error and back button -->
                    <div class="alert alert-error">OTP was not sent. Please try logging in again.</div>
                    <div style="text-align: center; margin-top: 20px;">
                        <a class="btn btn-primary btn-block" href="login.php">← Back to Login</a>
                    </div>
                    
                <?php else: ?>
                    <!-- OTP Verification Form -->
                    <form method="post" class="auth-form" autocomplete="off" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                        <div class="auth-field">
                            <label for="otp">6-Digit OTP</label>
                            <input type="text" id="otp" name="otp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}"
                                placeholder="123456" required autofocus style="text-align: center; font-size: 24px; letter-spacing: 8px; font-weight: 700;">
                        </div>

                        <button type="submit" name="verify_otp" class="btn btn-primary btn-block">Complete Login</button>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 16px;">
                            <a class="btn btn-secondary" href="resend_login_otp.php" style="text-align: center;">Resend OTP</a>
                            <a class="btn btn-secondary" href="login.php" style="text-align: center;">Back to Login</a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    </main>
</body>

</html>