<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/PHPMailer-master/src/Exception.php';
require_once __DIR__ . '/PHPMailer-master/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer-master/src/SMTP.php';

function send_mail_message(
    string $toEmail,
    string $toName,
    string $subject,
    string $htmlBody,
    string $plainBody = ''
): array {
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = MAIL_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = MAIL_USERNAME;
        $mail->Password = MAIL_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = MAIL_PORT;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $plainBody !== '' ? $plainBody : strip_tags($htmlBody);

        $mail->send();

        return [
            'ok' => true,
            'message' => 'Email sent successfully.'
        ];
    } catch (Exception $e) {
        return [
            'ok' => false,
            'message' => $mail->ErrorInfo ?: $e->getMessage()
        ];
    }
}

function send_payment_confirmation_email(
    string $toEmail,
    string $toName,
    array $bookingDetails,
    string $confirmationToken
): array {
    $safeName = htmlspecialchars($toName, ENT_QUOTES, 'UTF-8');
    $className = htmlspecialchars($bookingDetails['class_name'] ?? 'Class', ENT_QUOTES, 'UTF-8');
    $trainerName = htmlspecialchars($bookingDetails['trainer_name'] ?? 'TBA', ENT_QUOTES, 'UTF-8');
    $classDate = htmlspecialchars($bookingDetails['class_date'] ?? '', ENT_QUOTES, 'UTF-8');
    $startTime = htmlspecialchars($bookingDetails['start_time'] ?? '', ENT_QUOTES, 'UTF-8');
    $endTime = htmlspecialchars($bookingDetails['end_time'] ?? '', ENT_QUOTES, 'UTF-8');
    $amount = (float)($bookingDetails['amount'] ?? 0);
    $roomName = htmlspecialchars($bookingDetails['room_name'] ?? 'TBA', ENT_QUOTES, 'UTF-8');
    
    $subject = APP_NAME . ' - Confirm Your Payment Transaction';
    
    $confirmUrl = APP_URL . '/user/confirm_payment.php?token=' . $confirmationToken;
    
    $html = '
    <div style="font-family:Arial,sans-serif;background:#0f172a;padding:24px;color:#e5e7eb;">
        <div style="max-width:600px;margin:auto;background:#111827;border-radius:18px;overflow:hidden;border:1px solid #334155;">
            <div style="padding:28px;background:linear-gradient(135deg,#22c55e,#0f766e);color:white;">
                <h1 style="margin:0;font-size:26px;">' . APP_NAME . '</h1>
                <p style="margin:10px 0 0;">Payment Confirmation Required</p>
            </div>
            <div style="padding:28px;">
                <p>Hello ' . $safeName . ',</p>
                <p>Please confirm your payment transaction for the following class booking:</p>
                
                <div style="background:#0b1220;border:1px solid #334155;border-radius:12px;padding:20px;margin:20px 0;">
                    <h3 style="color:#22c55e;margin:0 0 15px;">Class Details</h3>
                    <table style="width:100%;color:#e5e7eb;">
                        <tr><td style="padding:5px 0;"><strong>Class:</strong></td><td style="padding:5px 0;">' . $className . '</td></tr>
                        <tr><td style="padding:5px 0;"><strong>Trainer:</strong></td><td style="padding:5px 0;">' . $trainerName . '</td></tr>
                        <tr><td style="padding:5px 0;"><strong>Date:</strong></td><td style="padding:5px 0;">' . date('M d, Y', strtotime($classDate)) . '</td></tr>
                        <tr><td style="padding:5px 0;"><strong>Time:</strong></td><td style="padding:5px 0;">' . substr($startTime, 0, 5) . ' - ' . substr($endTime, 0, 5) . '</td></tr>
                        <tr><td style="padding:5px 0;"><strong>Room:</strong></td><td style="padding:5px 0;">' . $roomName . '</td></tr>
                        <tr><td style="padding:5px 0;border-top:1px solid #334155;padding-top:15px;"><strong>Amount:</strong></td><td style="padding:5px 0;border-top:1px solid #334155;padding-top:15px;color:#22c55e;font-size:18px;font-weight:bold;">₱' . number_format($amount, 2) . '</td></tr>
                    </table>
                </div>
                
                <div style="text-align:center;margin:30px 0;">
                    <a href="' . $confirmUrl . '" style="display:inline-block;background:linear-gradient(135deg,#22c55e,#16a34a);color:white;padding:15px 30px;text-decoration:none;border-radius:12px;font-weight:bold;font-size:16px;">
                        ✓ CONFIRM PAYMENT
                    </a>
                </div>
                
                <p style="font-size:14px;color:#9ca3af;">
                    <strong>Important:</strong> You must confirm this transaction via email before proceeding with payment. 
                    This confirmation link will expire in 15 minutes for security purposes.
                </p>
                
                <p style="font-size:14px;color:#9ca3af;">
                    If you did not initiate this payment, please ignore this email or contact our support team.
                </p>
            </div>
        </div>
    </div>';

    $plain = APP_NAME . ' Payment Confirmation Required
    
Class: ' . $className . '
Trainer: ' . $trainerName . '
Date: ' . date('M d, Y', strtotime($classDate)) . '
Time: ' . substr($startTime, 0, 5) . ' - ' . substr($endTime, 0, 5) . '
Amount: ₱' . number_format($amount, 2) . '

Please confirm your payment by clicking this link: ' . $confirmUrl . '

This confirmation link expires in 15 minutes.';

    return send_mail_message($toEmail, $toName, $subject, $html, $plain);
}

function send_otp_email(
    string $toEmail,
    string $toName,
    string $otp,
    string $purpose = 'verification'
): array {
    $safeName = htmlspecialchars($toName, ENT_QUOTES, 'UTF-8');
    $safePurpose = htmlspecialchars($purpose, ENT_QUOTES, 'UTF-8');
    $safeOtp = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');

    $subject = APP_NAME . ' - Your ' . ucfirst($purpose) . ' OTP Code';

    $html = '
    <div style="font-family:Arial,sans-serif;background:#0f172a;padding:24px;color:#e5e7eb;">
        <div style="max-width:600px;margin:auto;background:#111827;border-radius:18px;overflow:hidden;border:1px solid #334155;">
            <div style="padding:28px;background:linear-gradient(135deg,#22c55e,#0f766e);color:white;">
                <h1 style="margin:0;font-size:26px;">' . APP_NAME . '</h1>
                <p style="margin:10px 0 0;">Your gym account security code</p>
            </div>
            <div style="padding:28px;">
                <p>Hello ' . $safeName . ',</p>
                <p>Use this OTP to complete your ' . $safePurpose . ':</p>
                <div style="font-size:34px;font-weight:bold;letter-spacing:8px;padding:18px 20px;background:#0b1220;border:1px dashed #22c55e;border-radius:14px;text-align:center;margin:20px 0;color:#22c55e;">' . $safeOtp . '</div>
                <p>This code expires in <strong>' . OTP_EXPIRES_MINUTES . ' minutes</strong>.</p>
                <p>If you did not request this, you can ignore this email.</p>
            </div>
        </div>
    </div>';

    $plain = APP_NAME . ' OTP: ' . $otp . '. This code expires in ' . OTP_EXPIRES_MINUTES . ' minutes.';

    return send_mail_message($toEmail, $toName, $subject, $html, $plain);
}
