<?php
// Database migration to add phone number support
require_once __DIR__ . '/db.php';

echo "<h2>📱 Database Migration: Adding SMS Support</h2>";

try {
    $pdo = db();
    
    // Check if phone_number column exists
    $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'phone_number'");
    $columnExists = $stmt->fetch() !== false;
    
    if (!$columnExists) {
        echo "<p>Adding phone_number column to users table...</p>";
        $pdo->exec("ALTER TABLE users ADD COLUMN phone_number VARCHAR(20) NULL DEFAULT NULL AFTER email");
        $pdo->exec("ALTER TABLE users ADD INDEX idx_phone (phone_number)");
        echo "<p>✅ Added phone_number column</p>";
    } else {
        echo "<p>✅ phone_number column already exists</p>";
    }
    
    // Check if delivery_method column exists in otp_codes
    $stmt = $pdo->query("SHOW COLUMNS FROM otp_codes LIKE 'delivery_method'");
    $columnExists = $stmt->fetch() !== false;
    
    if (!$columnExists) {
        echo "<p>Adding delivery_method column to otp_codes table...</p>";
        $pdo->exec("ALTER TABLE otp_codes ADD COLUMN delivery_method ENUM('email', 'sms') NOT NULL DEFAULT 'email' AFTER purpose");
        $pdo->exec("ALTER TABLE otp_codes ADD INDEX idx_delivery (delivery_method)");
        echo "<p>✅ Added delivery_method column</p>";
    } else {
        echo "<p>✅ delivery_method column already exists</p>";
    }
    
    echo "<h3>✅ Migration Completed Successfully!</h3>";
    echo "<p>Your database now supports:</p>";
    echo "<ul>";
    echo "<li>📱 Phone numbers for users</li>";
    echo "<li>📧 Email OTP delivery</li>";
    echo "<li>📱 SMS OTP delivery</li>";
    echo "<li>🔄 Delivery method tracking</li>";
    echo "</ul>";
    
    // Show current table structure
    echo "<h3>📋 Updated Table Structures:</h3>";
    
    echo "<h4>Users Table:</h4>";
    $stmt = $pdo->query("DESCRIBE users");
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>";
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
    
    echo "<h4>OTP Codes Table:</h4>";
    $stmt = $pdo->query("DESCRIBE otp_codes");
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>";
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
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Migration failed: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<div style='text-align: center; margin-top: 30px;'>";
echo "<a href='test_sms.php' style='background: #4285f4; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin: 0 10px;'>Test SMS</a>";
echo "<a href='login.php' style='background: #34a853; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin: 0 10px;'>Login</a>";
echo "<a href='register.php' style='background: #ff9800; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin: 0 10px;'>Register</a>";
echo "</div>";
?>