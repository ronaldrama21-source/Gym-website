<?php
// Fix database - add phone_number column if missing
require_once __DIR__ . '/db.php';

echo "<h2>🔧 Database Fix - Adding Phone Number Support</h2>";

try {
    $pdo = db();
    
    // Check if phone_number column exists in users table
    $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'phone_number'");
    $columnExists = $stmt->fetch() !== false;
    
    if (!$columnExists) {
        echo "<p>Adding phone_number column to users table...</p>";
        $pdo->exec("ALTER TABLE users ADD COLUMN phone_number VARCHAR(20) NULL DEFAULT NULL AFTER email");
        $pdo->exec("ALTER TABLE users ADD INDEX idx_phone (phone_number)");
        echo "<p style='color: green;'>✅ Added phone_number column to users table</p>";
    } else {
        echo "<p style='color: green;'>✅ phone_number column already exists in users table</p>";
    }
    
    // Check if delivery_method column exists in otp_codes table
    $stmt = $pdo->query("SHOW COLUMNS FROM otp_codes LIKE 'delivery_method'");
    $columnExists = $stmt->fetch() !== false;
    
    if (!$columnExists) {
        echo "<p>Adding delivery_method column to otp_codes table...</p>";
        $pdo->exec("ALTER TABLE otp_codes ADD COLUMN delivery_method ENUM('email', 'sms') NOT NULL DEFAULT 'email' AFTER purpose");
        $pdo->exec("ALTER TABLE otp_codes ADD INDEX idx_delivery (delivery_method)");
        echo "<p style='color: green;'>✅ Added delivery_method column to otp_codes table</p>";
    } else {
        echo "<p style='color: green;'>✅ delivery_method column already exists in otp_codes table</p>";
    }
    
    echo "<h3 style='color: green;'>✅ Database Fix Completed Successfully!</h3>";
    echo "<p>Your database now supports:</p>";
    echo "<ul>";
    echo "<li>📱 Phone numbers for users</li>";
    echo "<li>📧 Email OTP delivery</li>";
    echo "<li>📱 SMS OTP delivery</li>";
    echo "<li>🔄 Delivery method tracking</li>";
    echo "</ul>";
    
    // Show current table structure
    echo "<h3>📋 Users Table Structure:</h3>";
    $stmt = $pdo->query("DESCRIBE users");
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0; width: 100%;'>";
    echo "<tr style='background: #f0f0f0;'><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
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
    
    echo "<h3>📋 OTP Codes Table Structure:</h3>";
    $stmt = $pdo->query("DESCRIBE otp_codes");
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0; width: 100%;'>";
    echo "<tr style='background: #f0f0f0;'><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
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
    
    echo "<div style='text-align: center; margin-top: 30px;'>";
    echo "<a href='register.php' style='background: #4285f4; color: white; padding: 12px 24px; text-decoration: none; border-radius: 5px; margin: 0 10px; display: inline-block;'>Try Registration Again</a>";
    echo "<a href='login.php' style='background: #34a853; color: white; padding: 12px 24px; text-decoration: none; border-radius: 5px; margin: 0 10px; display: inline-block;'>Go to Login</a>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Database fix failed: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Please ensure your database connection is working properly.</p>";
}
?>
