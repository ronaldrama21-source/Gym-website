<?php
require_once __DIR__ . '/functions.php';
require_guest();

$userId = (int) ($_SESSION['pending_register_user_id'] ?? 0);
if ($userId <= 0) {
    set_flash('error', 'Please register first.');
    redirect('register.php');
}

$stmt = db()->prepare('SELECT id, full_name, email FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    unset($_SESSION['pending_register_user_id']);
    set_flash('error', 'User not found.');
    redirect('register.php');
}

$otp = issue_otp((int) $user['id'], 'register');

try {
    require_once __DIR__ . '/mailer.php';
    $mailResult = send_otp_email($user['email'], $user['full_name'], $otp, 'registration');
} catch (Throwable $e) {
    $mailResult = ['ok' => false, 'message' => $e->getMessage()];
}

if ($mailResult['ok']) {
    set_flash('success', 'A new registration OTP has been sent.');
} else {
    set_flash('error', 'OTP resend failed: ' . $mailResult['message']);
}

redirect('verify_register.php');
