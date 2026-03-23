<?php
require_once __DIR__ . '/functions.php';
require_guest();

// Handle CAPTCHA update via AJAX
if (isset($_GET['set_captcha']) && !empty($_GET['set_captcha'])) {
    $_SESSION['login_captcha'] = strtoupper(substr($_GET['set_captcha'], 0, 6));
    exit('OK');
}

$email = '';
$error = get_flash('error');
$success = get_flash('success');
$cssVersion = @filemtime(__DIR__ . '/assets/style.css') ?: time();

// Generate CAPTCHA for session
if (!isset($_SESSION['login_captcha']) || isset($_GET['refresh_captcha'])) {
    $_SESSION['login_captcha'] = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = trim(strtolower($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $captcha = strtoupper(trim($_POST['captcha'] ?? ''));

    if ($email === '' || $password === '') {
        $error = 'Email and password are required.';
        // Regenerate CAPTCHA
        $_SESSION['login_captcha'] = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6);
    } elseif ($captcha === '') {
        $error = 'Please complete the security verification.';
        // Regenerate CAPTCHA
        $_SESSION['login_captcha'] = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6);
    } elseif ($captcha !== $_SESSION['login_captcha']) {
        $error = 'Invalid security verification code. Please try again.';
        // Regenerate CAPTCHA
        $_SESSION['login_captcha'] = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6);
    } else {
        $user = find_user_by_email($email);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid email or password.';
            // Regenerate CAPTCHA
            $_SESSION['login_captcha'] = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6);
        } elseif ((int) $user['is_verified'] !== 1) {
            $_SESSION['pending_register_user_id'] = (int) $user['id'];
            set_flash('error', 'Your gym member account is not ready yet. Please complete your account setup first.');
            redirect('verify_register.php');
        } else {
            // Store user info for OTP verification step
            $_SESSION['pending_login_user_id'] = (int) $user['id'];
            
            // Automatically generate and send OTP via email
            $otp = issue_otp((int) $user['id'], 'login', 'email');
            
            try {
                require_once __DIR__ . '/mailer.php';
                $result = send_otp_email($user['email'], $user['full_name'], $otp, 'login');
                
                if ($result['ok']) {
                    $_SESSION['login_otp_method'] = 'email';
                    $_SESSION['login_otp_sent'] = true;
                    unset($_SESSION['login_captcha']); // Clear CAPTCHA after success
                    set_flash('success', 'OTP code sent to your email. Please check your inbox.');
                    redirect('verify_login.php');
                } else {
                    $error = 'Failed to send OTP email: ' . $result['message'];
                    // Regenerate CAPTCHA
                    $_SESSION['login_captcha'] = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6);
                }
            } catch (Throwable $e) {
                $error = 'Email service error: ' . $e->getMessage();
                // Regenerate CAPTCHA
                $_SESSION['login_captcha'] = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6);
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
    <title>Gym Management Login | <?= e(APP_NAME) ?></title>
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

        /* CAPTCHA Modal Styles */
        .captcha-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.75);
            z-index: 9999;
            animation: fadeIn 0.3s ease;
        }

        .captcha-modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .captcha-content {
            background: #ffffff;
            border-radius: 12px;
            padding: 32px;
            max-width: 500px;
            width: 90%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.3s ease;
        }

        .captcha-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .captcha-header h3 {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            color: #1a1d29;
        }

        .captcha-close {
            background: none;
            border: none;
            font-size: 28px;
            color: #64748b;
            cursor: pointer;
            padding: 0;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px;
            transition: all 0.2s;
        }

        .captcha-close:hover {
            background: #f1f5f9;
            color: #1a1d29;
        }

        .captcha-image-box {
            background: 
                repeating-linear-gradient(0deg, rgba(0,0,0,0.02) 0px, rgba(0,0,0,0.02) 1px, transparent 1px, transparent 2px),
                repeating-linear-gradient(90deg, rgba(0,0,0,0.02) 0px, rgba(0,0,0,0.02) 1px, transparent 1px, transparent 2px),
                #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            margin-bottom: 20px;
            position: relative;
            overflow: hidden;
            min-height: 120px;
        }

        /* TV Static / Grain Effect */
        .captcha-image-box::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image: 
                repeating-linear-gradient(0deg, transparent, transparent 1px, rgba(0,0,0,0.10) 1px, rgba(0,0,0,0.10) 2px),
                repeating-linear-gradient(90deg, transparent, transparent 1px, rgba(0,0,0,0.10) 1px, rgba(0,0,0,0.10) 2px),
                repeating-linear-gradient(45deg, transparent, transparent 1px, rgba(0,0,0,0.06) 1px, rgba(0,0,0,0.06) 2px),
                repeating-linear-gradient(-45deg, transparent, transparent 1px, rgba(0,0,0,0.06) 1px, rgba(0,0,0,0.06) 2px);
            background-size: 2px 2px, 2px 2px, 3px 3px, 3px 3px;
            pointer-events: none;
            z-index: 10;
            opacity: 0.9;
            animation: grain 0.5s steps(10) infinite;
        }

        @keyframes grain {
            0%, 100% { transform: translate(0, 0); }
            10% { transform: translate(-1%, -1%); }
            20% { transform: translate(1%, 1%); }
            30% { transform: translate(-1%, 1%); }
            40% { transform: translate(1%, -1%); }
            50% { transform: translate(-1%, 0); }
            60% { transform: translate(1%, 0); }
            70% { transform: translate(0, -1%); }
            80% { transform: translate(0, 1%); }
            90% { transform: translate(-1%, -1%); }
        }

        .captcha-image-box::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: 
                repeating-linear-gradient(
                    0deg,
                    rgba(0, 0, 0, 0.20) 0px,
                    transparent 1px,
                    transparent 2px,
                    rgba(0, 0, 0, 0.20) 3px
                ),
                repeating-linear-gradient(
                    90deg,
                    rgba(0, 0, 0, 0.20) 0px,
                    transparent 1px,
                    transparent 2px,
                    rgba(0, 0, 0, 0.20) 3px
                ),
                repeating-linear-gradient(
                    45deg,
                    rgba(0, 0, 0, 0.16) 0px,
                    rgba(0, 0, 0, 0.16) 1px,
                    transparent 1px,
                    transparent 2px
                ),
                repeating-linear-gradient(
                    -45deg,
                    rgba(0, 0, 0, 0.16) 0px,
                    rgba(0, 0, 0, 0.16) 1px,
                    transparent 1px,
                    transparent 2px
                ),
                repeating-linear-gradient(
                    30deg,
                    rgba(0, 0, 0, 0.14) 0px,
                    rgba(0, 0, 0, 0.14) 2px,
                    transparent 2px,
                    transparent 4px
                ),
                repeating-linear-gradient(
                    -60deg,
                    rgba(0, 0, 0, 0.14) 0px,
                    rgba(0, 0, 0, 0.14) 2px,
                    transparent 2px,
                    transparent 4px
                ),
                repeating-linear-gradient(
                    15deg,
                    rgba(0, 0, 0, 0.12) 0px,
                    rgba(0, 0, 0, 0.12) 1px,
                    transparent 1px,
                    transparent 3px
                ),
                repeating-linear-gradient(
                    -75deg,
                    rgba(0, 0, 0, 0.12) 0px,
                    rgba(0, 0, 0, 0.12) 1px,
                    transparent 1px,
                    transparent 3px
                );
            pointer-events: none;
            z-index: 3;
        }

        .captcha-code {
            font-size: 52px;
            font-weight: 900;
            letter-spacing: -8px;
            color: #000000;
            font-family: 'Courier New', monospace;
            user-select: none;
            position: relative;
            display: inline-block;
            padding: 15px 30px;
            background: 
                repeating-linear-gradient(
                    75deg,
                    rgba(0, 0, 0, 0.22),
                    rgba(0, 0, 0, 0.22) 1px,
                    transparent 1px,
                    transparent 2px
                ),
                repeating-linear-gradient(
                    -15deg,
                    rgba(0, 0, 0, 0.20),
                    rgba(0, 0, 0, 0.20) 1px,
                    transparent 1px,
                    transparent 2px
                ),
                repeating-linear-gradient(
                    105deg,
                    rgba(0, 0, 0, 0.18),
                    rgba(0, 0, 0, 0.18) 2px,
                    transparent 2px,
                    transparent 3px
                ),
                repeating-linear-gradient(
                    0deg,
                    rgba(0, 0, 0, 0.15),
                    rgba(0, 0, 0, 0.15) 1px,
                    transparent 1px,
                    transparent 2px
                ),
                repeating-linear-gradient(
                    90deg,
                    rgba(0, 0, 0, 0.15),
                    rgba(0, 0, 0, 0.15) 1px,
                    transparent 1px,
                    transparent 2px
                );
            filter: contrast(1.6) brightness(0.8);
            z-index: 2;
        }

        .captcha-code span {
            display: inline-block;
            position: relative;
            animation: chaosWave 2.5s ease-in-out infinite;
            text-shadow: 
                2px 2px 0px rgba(0, 0, 0, 0.5),
                -2px -2px 0px rgba(0, 0, 0, 0.3),
                3px 3px 6px rgba(0, 0, 0, 0.4),
                -2px 2px 4px rgba(0, 0, 0, 0.3),
                2px -2px 3px rgba(0, 0, 0, 0.2);
            filter: blur(0.4px) contrast(1.1);
        }

        .captcha-code span:nth-child(1) { 
            animation-delay: 0s; 
            transform: rotate(-12deg) skew(5deg) scale(1.15);
        }
        .captcha-code span:nth-child(2) { 
            animation-delay: 0.2s; 
            transform: rotate(10deg) skew(-4deg) scale(0.88);
        }
        .captcha-code span:nth-child(3) { 
            animation-delay: 0.4s; 
            transform: rotate(-8deg) skew(6deg) scale(1.12);
        }
        .captcha-code span:nth-child(4) { 
            animation-delay: 0.6s; 
            transform: rotate(14deg) skew(-5deg) scale(0.85);
        }
        .captcha-code span:nth-child(5) { 
            animation-delay: 0.8s; 
            transform: rotate(-11deg) skew(4deg) scale(1.08);
        }
        .captcha-code span:nth-child(6) { 
            animation-delay: 1s; 
            transform: rotate(9deg) skew(-7deg) scale(0.92);
        }

        .captcha-noise {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            pointer-events: none;
            z-index: 4;
            opacity: 0.85;
        }

        .captcha-noise::before,
        .captcha-noise::after {
            content: '';
            position: absolute;
            width: 100%;
            height: 4px;
            background: repeating-linear-gradient(
                90deg,
                rgba(0, 0, 0, 0.60) 0px,
                rgba(0, 0, 0, 0.45) 2px,
                transparent 4px,
                transparent 5px,
                rgba(0, 0, 0, 0.60) 7px
            );
        }

        .captcha-noise::before {
            top: 28%;
            transform: rotate(-5deg);
            opacity: 0.9;
        }

        .captcha-noise::after {
            bottom: 28%;
            transform: rotate(4deg);
            opacity: 0.9;
        }

        /* Additional random noise dots */
        .captcha-dots {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            pointer-events: none;
            z-index: 5;
            background-image: 
                radial-gradient(circle at 12% 18%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 88% 25%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 42% 82%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 75% 12%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 22% 75%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 92% 88%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 8% 55%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 58% 65%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 35% 35%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 65% 45%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 48% 15%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 18% 92%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 78% 58%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 28% 42%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 95% 52%, rgba(0, 0, 0, 0.50) 3px, transparent 3px),
                radial-gradient(circle at 5% 8%, rgba(0, 0, 0, 0.40) 2px, transparent 2px),
                radial-gradient(circle at 50% 50%, rgba(0, 0, 0, 0.40) 2px, transparent 2px),
                radial-gradient(circle at 82% 72%, rgba(0, 0, 0, 0.40) 2px, transparent 2px),
                radial-gradient(circle at 38% 28%, rgba(0, 0, 0, 0.40) 2px, transparent 2px),
                radial-gradient(circle at 68% 88%, rgba(0, 0, 0, 0.40) 2px, transparent 2px),
                radial-gradient(circle at 14% 38%, rgba(0, 0, 0, 0.30) 1px, transparent 1px),
                radial-gradient(circle at 86% 62%, rgba(0, 0, 0, 0.30) 1px, transparent 1px),
                radial-gradient(circle at 44% 14%, rgba(0, 0, 0, 0.30) 1px, transparent 1px),
                radial-gradient(circle at 72% 86%, rgba(0, 0, 0, 0.30) 1px, transparent 1px),
                radial-gradient(circle at 26% 56%, rgba(0, 0, 0, 0.30) 1px, transparent 1px),
                radial-gradient(circle at 94% 24%, rgba(0, 0, 0, 0.30) 1px, transparent 1px),
                radial-gradient(circle at 16% 74%, rgba(0, 0, 0, 0.30) 1px, transparent 1px),
                radial-gradient(circle at 54% 44%, rgba(0, 0, 0, 0.30) 1px, transparent 1px),
                radial-gradient(circle at 32% 92%, rgba(0, 0, 0, 0.30) 1px, transparent 1px),
                radial-gradient(circle at 76% 32%, rgba(0, 0, 0, 0.30) 1px, transparent 1px);
            background-size: 100% 100%;
            background-repeat: no-repeat;
            animation: dotsShift 1s infinite;
        }

        @keyframes dotsShift {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.8; }
        }

        /* Pixelated grain overlay */
        .captcha-grain {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            pointer-events: none;
            z-index: 8;
            background: 
                repeating-conic-gradient(from 0deg at 1px 1px, rgba(0,0,0,0.14) 0deg 90deg, transparent 90deg 180deg, rgba(0,0,0,0.10) 180deg 270deg, transparent 270deg 360deg);
            background-size: 4px 4px;
            opacity: 0.75;
            mix-blend-mode: multiply;
        }

        /* Extra chaos lines */
        .captcha-chaos {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            pointer-events: none;
            z-index: 6;
            background: 
                linear-gradient(95deg, transparent 47%, rgba(0,0,0,0.55) 48%, rgba(0,0,0,0.55) 52%, transparent 53%),
                linear-gradient(-85deg, transparent 47%, rgba(0,0,0,0.55) 48%, rgba(0,0,0,0.55) 52%, transparent 53%),
                linear-gradient(175deg, transparent 47%, rgba(0,0,0,0.45) 48%, rgba(0,0,0,0.45) 52%, transparent 53%),
                linear-gradient(5deg, transparent 48%, rgba(0,0,0,0.40) 49%, rgba(0,0,0,0.40) 51%, transparent 52%),
                linear-gradient(135deg, transparent 48%, rgba(0,0,0,0.40) 49%, rgba(0,0,0,0.40) 51%, transparent 52%);
        }

        @keyframes chaosWave {
            0%, 100% { 
                transform: translateY(0px) translateX(0px) rotate(var(--rotate, 0deg)); 
            }
            20% { 
                transform: translateY(-6px) translateX(3px) rotate(var(--rotate, 0deg)); 
            }
            40% { 
                transform: translateY(2px) translateX(-4px) rotate(var(--rotate, 0deg)); 
            }
            60% { 
                transform: translateY(5px) translateX(2px) rotate(var(--rotate, 0deg)); 
            }
            80% { 
                transform: translateY(-3px) translateX(-2px) rotate(var(--rotate, 0deg)); 
            }
        }

        .captcha-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-bottom: 20px;
        }

        .captcha-btn {
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            color: #475569;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .captcha-btn:hover {
            background: #e2e8f0;
            color: #1a1d29;
        }

        .captcha-input-group {
            margin-bottom: 20px;
        }

        .captcha-input-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            font-weight: 600;
            color: #1a1d29;
        }

        .captcha-input-group input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 18px;
            font-weight: 700;
            letter-spacing: 4px;
            text-transform: uppercase;
            text-align: center;
            transition: all 0.2s;
            color: #1a1d29;
            background: #ffffff;
        }

        .captcha-input-group input:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
            color: #000000;
        }

        .captcha-input-group input::placeholder {
            color: #94a3b8;
            font-weight: 500;
        }

        .captcha-buttons {
            display: flex;
            gap: 12px;
        }

        .captcha-buttons button {
            flex: 1;
            padding: 12px 24px;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            border: none;
        }

        .captcha-reset {
            background: #f1f5f9;
            color: #475569;
        }

        .captcha-reset:hover {
            background: #e2e8f0;
        }

        .captcha-submit {
            background: #f59e0b;
            color: #ffffff;
        }

        .captcha-submit:hover {
            background: #d97706;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>

<body class="auth-page" style="background: linear-gradient(rgba(0, 0, 0, 0.65), rgba(0, 0, 0, 0.65)), url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?w=1920&q=80') center/cover no-repeat fixed !important;">
    <main class="auth-shell" style="background: transparent !important;">
        <section class="auth-card">
            <div class="auth-form-side solo-side">
                <div style="text-align: center; margin-bottom: 32px;">
                    <h1 style="font-size: 32px; font-weight: 800; color: #ffffff; margin: 0 0 8px 0;">GymFitness</h1>
                    <p style="color: var(--muted); font-size: 15px; margin: 0;">Welcome back! Please login to your account</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?= e($success) ?></div>
                <?php endif; ?>

                <form method="post" id="loginForm" class="auth-form" autocomplete="off" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="captcha" id="captchaInput" value="">

                    <div class="auth-field">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" value="<?= e($email) ?>"
                            placeholder="member@gmail.com" required autocomplete="email">
                    </div>

                    <div class="auth-field">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" placeholder="Enter your password" required
                            autocomplete="current-password">
                    </div>

                    <div style="text-align: right; margin-bottom: 20px;">
                        <a href="forgot_password.php" style="color: var(--accent); text-decoration: none; font-weight: 500; font-size: 14px;">Forgot Password?</a>
                    </div>

                    <button type="button" id="loginBtn" class="btn btn-primary btn-block">Log in</button>

                    <div style="text-align: center; margin-top: 24px; padding-top: 24px; border-top: 1px solid rgba(148, 163, 184, 0.15);">
                        <span style="color: var(--muted); font-size: 14px;">Don't have an account? <a href="register.php" style="color: var(--accent); text-decoration: none; font-weight: 600;">Register here</a></span>
                    </div>
                </form>
            </div>
        </section>
    </main>

    <!-- CAPTCHA Modal -->
    <div class="captcha-modal" id="captchaModal">
        <div class="captcha-content">
            <div class="captcha-header">
                <h3>Security Verification</h3>
                <button type="button" class="captcha-close" id="closeCaptcha">&times;</button>
            </div>

            <div class="captcha-image-box">
                <div class="captcha-noise"></div>
                <div class="captcha-dots"></div>
                <div class="captcha-grain"></div>
                <div class="captcha-chaos"></div>
                <div class="captcha-code" id="captchaCode"></div>
            </div>

            <div class="captcha-actions">
                <button type="button" class="captcha-btn" id="refreshCaptcha">
                    <span>🔄</span> Refresh
                </button>
            </div>

            <div class="captcha-input-group">
                <label for="captchaAnswer">Type the characters as shown above</label>
                <input type="text" id="captchaAnswer" placeholder="Verification answer" maxlength="6" autocomplete="off">
            </div>

            <div class="captcha-buttons">
                <button type="button" class="captcha-reset" id="resetCaptcha">Reset</button>
                <button type="button" class="captcha-submit" id="submitCaptcha">Submit</button>
            </div>
        </div>
    </div>

    <script>
        const loginBtn = document.getElementById('loginBtn');
        const loginForm = document.getElementById('loginForm');
        const captchaModal = document.getElementById('captchaModal');
        const closeCaptcha = document.getElementById('closeCaptcha');
        const captchaAnswer = document.getElementById('captchaAnswer');
        const submitCaptcha = document.getElementById('submitCaptcha');
        const resetCaptcha = document.getElementById('resetCaptcha');
        const refreshCaptcha = document.getElementById('refreshCaptcha');
        const captchaInput = document.getElementById('captchaInput');
        const emailInput = document.getElementById('email');
        const passwordInput = document.getElementById('password');
        const captchaCodeElement = document.getElementById('captchaCode');

        // Current CAPTCHA from server
        let currentCaptcha = '<?= e($_SESSION['login_captcha']) ?>';

        // Function to generate random CAPTCHA code
        function generateRandomCaptcha() {
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            let code = '';
            for (let i = 0; i < 6; i++) {
                code += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            return code;
        }

        // Function to render CAPTCHA with distortion
        function renderCaptcha(code) {
            captchaCodeElement.innerHTML = '';
            for (let i = 0; i < code.length; i++) {
                const span = document.createElement('span');
                span.textContent = code[i];
                // Extreme random rotation between -20 and 20 degrees
                const rotation = (Math.random() - 0.5) * 40;
                span.style.setProperty('--rotate', `${rotation}deg`);
                // Extreme vertical offset
                const offsetY = (Math.random() - 0.5) * 20;
                // Extreme horizontal offset for overlapping
                const offsetX = (Math.random() - 0.5) * 15;
                // Extreme random scale
                const scale = 0.75 + Math.random() * 0.5;
                // Extreme random skew
                const skew = (Math.random() - 0.5) * 18;
                span.style.transform = `translateY(${offsetY}px) translateX(${offsetX}px) rotate(${rotation}deg) skew(${skew}deg) scale(${scale})`;
                captchaCodeElement.appendChild(span);
            }
        }

        // Initialize CAPTCHA display
        renderCaptcha(currentCaptcha);

        // Show CAPTCHA modal when login button is clicked
        loginBtn.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Basic validation
            if (!emailInput.value || !passwordInput.value) {
                alert('Please enter your email and password.');
                return;
            }

            // Generate new CAPTCHA code each time modal opens
            currentCaptcha = generateRandomCaptcha();
            renderCaptcha(currentCaptcha);

            // Show CAPTCHA modal
            captchaModal.classList.add('active');
            captchaAnswer.value = '';
            captchaAnswer.focus();
        });

        // Close modal
        closeCaptcha.addEventListener('click', function() {
            captchaModal.classList.remove('active');
            captchaAnswer.value = '';
        });

        // Close modal when clicking outside
        captchaModal.addEventListener('click', function(e) {
            if (e.target === captchaModal) {
                captchaModal.classList.remove('active');
                captchaAnswer.value = '';
            }
        });

        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && captchaModal.classList.contains('active')) {
                captchaModal.classList.remove('active');
                captchaAnswer.value = '';
            }
        });

        // Reset CAPTCHA answer
        resetCaptcha.addEventListener('click', function() {
            captchaAnswer.value = '';
            captchaAnswer.focus();
        });

        // Refresh CAPTCHA with new random code
        refreshCaptcha.addEventListener('click', function() {
            currentCaptcha = generateRandomCaptcha();
            renderCaptcha(currentCaptcha);
            captchaAnswer.value = '';
            captchaAnswer.focus();
        });

        // Submit CAPTCHA and login form
        submitCaptcha.addEventListener('click', function() {
            const answer = captchaAnswer.value.trim().toUpperCase();
            
            if (!answer) {
                alert('Please enter the verification code.');
                captchaAnswer.focus();
                return;
            }

            // Verify CAPTCHA on client side first
            if (answer !== currentCaptcha) {
                alert('Invalid verification code. Please try again.');
                currentCaptcha = generateRandomCaptcha();
                renderCaptcha(currentCaptcha);
                captchaAnswer.value = '';
                captchaAnswer.focus();
                return;
            }

            // Set CAPTCHA value in hidden input
            captchaInput.value = answer;
            
            // Update session CAPTCHA via AJAX before submitting
            fetch('login.php?refresh_captcha=1&set_captcha=' + encodeURIComponent(currentCaptcha))
                .then(() => {
                    // Close modal and submit form
                    captchaModal.classList.remove('active');
                    loginForm.submit();
                })
                .catch(() => {
                    // If AJAX fails, still submit
                    captchaModal.classList.remove('active');
                    loginForm.submit();
                });
        });

        // Allow Enter key to submit CAPTCHA
        captchaAnswer.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                submitCaptcha.click();
            }
        });

        // Auto-uppercase input
        captchaAnswer.addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });
    </script>
</body>

</html>