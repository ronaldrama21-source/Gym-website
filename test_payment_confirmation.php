<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/config.php';

// Simple test for payment confirmation system
echo "<h2>Payment Confirmation System Test</h2>";

try {
    $pdo = db();
    
    // Ensure table exists
    ensure_payment_confirmations_table($pdo);
    echo "<p>✅ payment_confirmations table created/verified</p>";
    
    // Test token generation
    $testToken = generate_payment_confirmation_token();
    echo "<p>✅ Test token generated: " . htmlspecialchars(substr($testToken, 0, 16)) . "...</p>";
    
    // Test URL generation
    $testUrl = APP_URL . '/user/confirm_payment.php?token=' . $testToken;
    echo "<p>✅ Test URL: <a href='" . htmlspecialchars($testUrl) . "' target='_blank'>" . htmlspecialchars($testUrl) . "</a></p>";
    
    echo "<h3>Database Tables Status:</h3>";
    
    // Check if required tables exist
    $tables = ['users', 'class_bookings', 'class_schedules', 'payment_confirmations'];
    foreach ($tables as $table) {
        $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        $exists = $stmt->fetchColumn();
        
        if ($exists) {
            echo "<p>✅ Table '$table' exists</p>";
        } else {
            echo "<p>❌ Table '$table' missing</p>";
        }
    }
    
} catch (Exception $e) {
    echo "<p>❌ Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<p><a href='login.php'>Back to Login</a></p>";
?>