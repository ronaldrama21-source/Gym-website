<?php
require_once __DIR__ . '/functions.php';
require_guest();

$userId = (int) ($_SESSION['pending_login_user_id'] ?? 0);

if ($userId <= 0) {
    set_flash('error', 'Please log in first.');
    redirect('login.php');
}

$stmt = db()->prepare('SELECT id, full_name, email FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    unset($_SESSION['pending_login_user_id']);
    set_flash('error', 'User not found.');
    redirect('login.php');
}

$otp = issue_otp((int) $user['id'], 'login', 'email');

try {
    require_once __DIR__ . '/mailer.php';
    $result = send_otp_email($user['email'], $user['full_name'], $otp, 'login');
    
    if ($result['ok']) {
        set_flash('success', 'A new login OTP has been sent to your email.');
    } else {
        set_flash('error', 'Email OTP resend failed: ' . $result['message']);
    }
} catch (Throwable $e) {
    set_flash('error', 'Email service error: ' . $e->getMessage());
}

redirect('verify_login.php');
