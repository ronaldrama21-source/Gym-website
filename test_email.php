<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mailer.php';

// Test email sending
$testEmail = 'ronaldrama689@gmail.com';
$testName = 'Test User';
$testOtp = '123456';

echo "<h2>Testing Email Configuration</h2>";
echo "<p>Attempting to send test OTP email to: " . htmlspecialchars($testEmail) . "</p>";

try {
    $result = send_otp_email($testEmail, $testName, $testOtp, 'login');
    
    if ($result['ok']) {
        echo "<div style='color: green; padding: 10px; border: 1px solid green; margin: 10px 0;'>";
        echo "✅ SUCCESS: Email sent successfully!<br>";
        echo "Message: " . htmlspecialchars($result['message']);
        echo "</div>";
    } else {
        echo "<div style='color: red; padding: 10px; border: 1px solid red; margin: 10px 0;'>";
        echo "❌ FAILED: Email could not be sent<br>";
        echo "Error: " . htmlspecialchars($result['message']);
        echo "</div>";
    }
} catch (Exception $e) {
    echo "<div style='color: red; padding: 10px; border: 1px solid red; margin: 10px 0;'>";
    echo "❌ EXCEPTION: " . htmlspecialchars($e->getMessage());
    echo "</div>";
}

echo "<h3>Email Configuration:</h3>";
echo "<ul>";
echo "<li>SMTP Host: " . MAIL_HOST . "</li>";
echo "<li>SMTP Port: " . MAIL_PORT . "</li>";
echo "<li>Username: " . MAIL_USERNAME . "</li>";
echo "<li>From Email: " . MAIL_FROM_EMAIL . "</li>";
echo "<li>From Name: " . MAIL_FROM_NAME . "</li>";
echo "</ul>";

echo "<p><a href='login.php'>Back to Login</a></p>";
?>