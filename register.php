<?php
// register.php
require_once __DIR__ . '/functions.php';
require_guest();

$fullName = '';
$email = '';
$error = get_flash('error');
$success = get_flash('success');

$cssVersion = @filemtime(__DIR__ . '/assets/style.css') ?: time();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim(strtolower($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($fullName === '' || $email === '' || $password === '' || $confirmPassword === '') {
        $error = 'Full name, email, and password are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (mb_strlen($fullName) < 3) {
        $error = 'Full name must be at least 3 characters.';
    } elseif (strlen($password) < PASSWORD_MIN_LENGTH) {
        $error = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        $pdo = db();
        $existing = find_user_by_email($email);

        if ($existing && (int) $existing['is_verified'] === 1) {
            $error = 'This email is already registered. Please log in.';
        } else {
            if ($existing) {
                $stmt = $pdo->prepare('
                    UPDATE users
                    SET full_name = ?, password_hash = ?, role = COALESCE(role, "user")
                    WHERE id = ?
                ');
                $stmt->execute([
                    $fullName,
                    password_hash($password, PASSWORD_DEFAULT),
                    (int) $existing['id']
                ]);
                $userId = (int) $existing['id'];
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO users (full_name, email, password_hash, is_verified, role)
                    VALUES (?, ?, ?, 0, "user")
                ');
                $stmt->execute([
                    $fullName,
                    $email,
                    password_hash($password, PASSWORD_DEFAULT)
                ]);
                $userId = (int) $pdo->lastInsertId();
            }

            $otp = issue_otp($userId, 'register');

            try {
                require_once __DIR__ . '/mailer.php';
                $mailResult = send_otp_email($email, $fullName, $otp, 'registration');
            } catch (Throwable $e) {
                $mailResult = ['ok' => false, 'message' => $e->getMessage()];
            }

            $_SESSION['pending_register_user_id'] = $userId;

            if (!$mailResult['ok']) {
                set_flash('error', 'Account saved, but OTP email failed: ' . $mailResult['message']);
            } else {
                set_flash('success', 'Registration successful. We sent your OTP to Gmail.');
            }

            redirect('verify_register.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | <?= e(APP_NAME) ?></title>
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
                    <h1 style="font-size: 32px; font-weight: 800; color: #ffffff; margin: 0 0 8px 0;">GymFitness</h1>
                    <p style="color: var(--muted); font-size: 15px; margin: 0;">Create your account and start your fitness journey</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?= e($success) ?></div>
                <?php endif; ?>

                <form method="post" class="auth-form" autocomplete="off" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="auth-field">
                        <label for="full_name">Full Name</label>
                        <input type="text" id="full_name" name="full_name" value="<?= e($fullName) ?>"
                            placeholder="Juan Dela Cruz" required autocomplete="name">
                    </div>

                    <div class="auth-field">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" value="<?= e($email) ?>"
                            placeholder="member@gmail.com" required autocomplete="email">
                    </div>

                    <div class="auth-field">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" placeholder="Minimum 8 characters" required
                            autocomplete="new-password">
                    </div>

                    <div class="auth-field">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Repeat password" required
                            autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Start Your Fitness Journey</button>

                    <div style="text-align: center; margin-top: 24px; padding-top: 24px; border-top: 1px solid rgba(148, 163, 184, 0.15);">
                        <span style="color: var(--muted); font-size: 14px;">Already have an account? <a href="login.php" style="color: var(--accent); text-decoration: none; font-weight: 600;">Sign in here</a></span>
                    </div>
                </form>
            </div>
        </section>
    </main>
</body>

</html>