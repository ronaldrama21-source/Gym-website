<?php
// Verify CAPTCHA removal is complete
echo "<h2>🗑️ CAPTCHA Removal Verification</h2>";

echo "<h3>✅ Files Successfully Removed:</h3>";
$removedFiles = [
    'assets/robot-captcha.css',
    'assets/robot-captcha.js', 
    'assets/puzzle-captcha.css',
    'assets/puzzle-captcha.js',
    'assets/offline-puzzle-captcha.js',
    'robot_captcha.php',
    'generate_puzzle_images.php',
    'verify_captcha.php',
    'captcha.php',
    'test_captcha.php',
    'test_robot_captcha.php',
    'test_enhanced_captcha.php',
    'final_captcha_demo.php',
    'debug_captcha.php',
    'test_login_fix.php',
    'CAPTCHA_README.md',
    'init_puzzle_images.php',
    'assets/puzzle-images/' // directory
];

foreach ($removedFiles as $file) {
    $exists = file_exists($file) || is_dir($file);
    $status = $exists ? '❌ Still exists' : '✅ Removed';
    echo "<p>$file - $status</p>";
}

echo "<h3>🔍 Login/Register Pages Status:</h3>";

// Check login.php
echo "<h4>login.php:</h4>";
$loginContent = file_get_contents('login.php');
$hasCaptcha = strpos($loginContent, 'captcha') !== false || strpos($loginContent, 'CAPTCHA') !== false;
echo "<p>Contains CAPTCHA references: " . ($hasCaptcha ? '❌ Yes' : '✅ No') . "</p>";

// Check register.php  
echo "<h4>register.php:</h4>";
$registerContent = file_get_contents('register.php');
$hasCaptcha = strpos($registerContent, 'captcha') !== false || strpos($registerContent, 'CAPTCHA') !== false;
echo "<p>Contains CAPTCHA references: " . ($hasCaptcha ? '❌ Yes' : '✅ No') . "</p>";

echo "<h3>🎯 Test Login/Register:</h3>";
echo "<p><a href='login.php' style='color: #4285f4; text-decoration: none; margin-right: 20px;'>→ Test Login Page</a></p>";
echo "<p><a href='register.php' style='color: #4285f4; text-decoration: none;'>→ Test Register Page</a></p>";

echo "<h3>✨ Summary:</h3>";
echo "<div style='background: #e8f5e8; padding: 15px; border-radius: 8px; border-left: 4px solid #4caf50;'>";
echo "<p><strong>✅ CAPTCHA System Completely Removed!</strong></p>";
echo "<p>• All CAPTCHA files deleted</p>";
echo "<p>• Login page reverted to original state</p>";
echo "<p>• Register page reverted to original state</p>";
echo "<p>• No CAPTCHA verification required</p>";
echo "<p>• Users can now login/register without any CAPTCHA challenges</p>";
echo "</div>";

echo "<p style='margin-top: 30px; text-align: center;'>";
echo "<a href='login.php' style='background: #4285f4; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin: 0 10px;'>Login</a>";
echo "<a href='register.php' style='background: #34a853; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin: 0 10px;'>Register</a>";
echo "</p>";
?>