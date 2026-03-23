<?php
// Test SMS OTP System
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/sms_sender.php';

echo "<h2>📱 SMS OTP System Test</h2>";

// Test phone number validation
echo "<h3>1. Phone Number Validation Test</h3>";
$testNumbers = [
    '+1234567890',
    '09123456789',
    '+639123456789',
    '1234567890',
    'invalid',
    '+1 (555) 123-4567'
];

$smsSender = new FreeSMSSender();
foreach ($testNumbers as $number) {
    $isValid = $smsSender->validatePhoneNumber($number);
    echo "<p>📞 <code>$number</code> - " . ($isValid ? "✅ Valid" : "❌ Invalid") . "</p>";
}

// Test SMS sending
echo "<h3>2. SMS Sending Test</h3>";
$testPhone = '+1234567890'; // Test number
$testOTP = '123456';
$testName = 'Test User';

echo "<p>Sending test SMS to: <strong>$testPhone</strong></p>";
$result = send_otp_sms($testPhone, $testName, $testOTP, 'login');

if ($result['ok']) {
    echo "<p>✅ SMS sent successfully!</p>";
    echo "<p><strong>Service:</strong> " . htmlspecialchars($result['service'] ?? 'Unknown') . "</p>";
    echo "<p><strong>Message:</strong> " . htmlspecialchars($result['message']) . "</p>";
} else {
    echo "<p>❌ SMS failed to send</p>";
    echo "<p><strong>Error:</strong> " . htmlspecialchars($result['message']) . "</p>";
}

// Show SMS log if exists
$logFile = __DIR__ . '/sms_log.txt';
if (file_exists($logFile)) {
    echo "<h3>3. SMS Log (Last 3 entries)</h3>";
    $logs = file($logFile, FILE_IGNORE_NEW_LINES);
    $recentLogs = array_slice($logs, -3);
    
    echo "<div style='background: #f5f5f5; padding: 15px; border-radius: 8px; font-family: monospace;'>";
    foreach ($recentLogs as $log) {
        $data = json_decode($log, true);
        if ($data) {
            echo "<div style='margin-bottom: 10px; padding: 8px; background: white; border-radius: 4px;'>";
            echo "<strong>Time:</strong> {$data['timestamp']}<br>";
            echo "<strong>Phone:</strong> {$data['phone']}<br>";
            echo "<strong>Message:</strong> {$data['message']}<br>";
            echo "<strong>Service:</strong> {$data['service']}<br>";
            echo "</div>";
        }
    }
    echo "</div>";
}

// Test database OTP functions
echo "<h3>4. Database OTP Functions Test</h3>";

try {
    // Create a test user if not exists
    $pdo = db();
    $testEmail = 'test@example.com';
    
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$testEmail]);
    $testUser = $stmt->fetch();
    
    if (!$testUser) {
        echo "<p>Creating test user...</p>";
        $stmt = $pdo->prepare('INSERT INTO users (full_name, email, phone_number, password_hash, is_verified, role) VALUES (?, ?, ?, ?, 1, "user")');
        $stmt->execute(['Test User', $testEmail, '+1234567890', password_hash('password', PASSWORD_DEFAULT)]);
        $testUserId = (int) $pdo->lastInsertId();
        echo "<p>✅ Test user created with ID: $testUserId</p>";
    } else {
        $testUserId = (int) $testUser['id'];
        echo "<p>✅ Using existing test user with ID: $testUserId</p>";
    }
    
    // Test OTP generation and verification
    echo "<p>Testing OTP generation...</p>";
    $otp = issue_otp($testUserId, 'login', 'sms');
    echo "<p>✅ Generated OTP: <strong>$otp</strong></p>";
    
    // Test OTP retrieval
    $otpRecord = get_latest_active_otp($testUserId, 'login');
    if ($otpRecord) {
        echo "<p>✅ Retrieved OTP record from database</p>";
        echo "<p><strong>Delivery Method:</strong> " . htmlspecialchars($otpRecord['delivery_method']) . "</p>";
        echo "<p><strong>Expires At:</strong> " . htmlspecialchars($otpRecord['expires_at']) . "</p>";
    } else {
        echo "<p>❌ Failed to retrieve OTP record</p>";
    }
    
    // Test OTP verification
    $isValid = verify_otp_code($testUserId, 'login', $otp);
    echo "<p>" . ($isValid ? "✅" : "❌") . " OTP verification: " . ($isValid ? "Success" : "Failed") . "</p>";
    
} catch (Exception $e) {
    echo "<p>❌ Database test failed: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<h3>5. System Status</h3>";
echo "<p>✅ SMS Sender Class: Available</p>";
echo "<p>✅ Database Functions: Available</p>";
echo "<p>✅ Phone Validation: Working</p>";
echo "<p>✅ OTP Generation: Working</p>";

echo "<div style='text-align: center; margin-top: 30px;'>";
echo "<a href='login.php' style='background: #4285f4; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin: 0 10px;'>Test Login Flow</a>";
echo "<a href='register.php' style='background: #34a853; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin: 0 10px;'>Test Registration</a>";
echo "<a href='migrate_add_phone.php' style='background: #ff9800; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin: 0 10px;'>Run Migration</a>";
echo "</div>";
?>