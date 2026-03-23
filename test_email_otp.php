<?php
// Test Email OTP System
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';

echo "<h2>📧 Email OTP System Test</h2>";

// Test email configuration
echo "<h3>1. Email Configuration Test</h3>";
echo "<p><strong>MAIL_HOST:</strong> " . MAIL_HOST . "</p>";
echo "<p><strong>MAIL_PORT:</strong> " . MAIL_PORT . "</p>";
echo "<p><strong>MAIL_USERNAME:</strong> " . MAIL_USERNAME . "</p>";
echo "<p><strong>MAIL_FROM_EMAIL:</strong> " . MAIL_FROM_EMAIL . "</p>";

// Test database connection
echo "<h3>2. Database Connection Test</h3>";
try {
    $pdo = db();
    echo "<p>✅ Database connection successful</p>";
    
    // Check if otp_codes table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'otp_codes'");
    if ($stmt->fetch()) {
        echo "<p>✅ otp_codes table exists</p>";
        
        // Check table structure
        $stmt = $pdo->query("DESCRIBE otp_codes");
        echo "<h4>OTP Codes Table Structure:</h4>";
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
        while ($row = $stmt->fetch()) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($row['Field']) . "</td>";
            echo "<td>" . htmlspecialchars($row['Type']) . "</td>";
            echo "<td>" . htmlspecialchars($row['Null']) . "</td>";
            echo "<td>" . htmlspecialchars($row['Key']) . "</td>";
            echo "<td>" . htmlspecialchars($row['Default'] ?? 'NULL') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>❌ otp_codes table does not exist</p>";
    }
} catch (Exception $e) {
    echo "<p>❌ Database error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

// Test OTP generation
echo "<h3>3. OTP Generation Test</h3>";
try {
    $testUserId = 1; // Assuming user ID 1 exists
    echo "<p>Testing OTP generation for user ID: $testUserId</p>";
    
    $otp = issue_otp($testUserId, 'login', 'email');
    echo "<p>✅ OTP generated: <strong>$otp</strong></p>";
    
    // Check if OTP was stored in database
    $otpRecord = get_latest_active_otp($testUserId, 'login');
    if ($otpRecord) {
        echo "<p>✅ OTP stored in database</p>";
        echo "<p><strong>Expires at:</strong> " . htmlspecialchars($otpRecord['expires_at']) . "</p>";
    } else {
        echo "<p>❌ OTP not found in database</p>";
    }
    
} catch (Exception $e) {
    echo "<p>❌ OTP generation error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

// Test email sending
echo "<h3>4. Email Sending Test</h3>";
$testEmail = 'ronaldrama689@gmail.com'; // Your email
$testName = 'Test User';
$testOTP = '123456';

echo "<p>Sending test email to: <strong>$testEmail</strong></p>";

try {
    $result = send_otp_email($testEmail, $testName, $testOTP, 'login');
    
    if ($result['ok']) {
        echo "<p>✅ Email sent successfully!</p>";
        echo "<p><strong>Message:</strong> " . htmlspecialchars($result['message']) . "</p>";
    } else {
        echo "<p>❌ Email failed to send</p>";
        echo "<p><strong>Error:</strong> " . htmlspecialchars($result['message']) . "</p>";
    }
} catch (Exception $e) {
    echo "<p>❌ Email sending error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

// Test complete flow
echo "<h3>5. Complete Flow Test</h3>";
try {
    // Find a test user
    $stmt = db()->prepare('SELECT id, full_name, email FROM users WHERE email = ? LIMIT 1');
    $stmt->execute(['ronaldrama689@gmail.com']);
    $testUser = $stmt->fetch();
    
    if ($testUser) {
        echo "<p>✅ Test user found: " . htmlspecialchars($testUser['full_name']) . "</p>";
        
        // Generate OTP
        $otp = issue_otp((int)$testUser['id'], 'login', 'email');
        echo "<p>✅ OTP generated: <strong>$otp</strong></p>";
        
        // Send email
        $result = send_otp_email($testUser['email'], $testUser['full_name'], $otp, 'login');
        
        if ($result['ok']) {
            echo "<p>✅ Complete flow successful!</p>";
            echo "<p>Check your email: <strong>" . htmlspecialchars($testUser['email']) . "</strong></p>";
        } else {
            echo "<p>❌ Email sending failed: " . htmlspecialchars($result['message']) . "</p>";
        }
    } else {
        echo "<p>❌ Test user not found</p>";
    }
} catch (Exception $e) {
    echo "<p>❌ Complete flow error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<div style='text-align: center; margin-top: 30px;'>";
echo "<a href='login.php' style='background: #4285f4; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Back to Login</a>";
echo "</div>";
?>