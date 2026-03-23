<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/sms_sender.php';

$testResult = '';
$phoneNumber = $_POST['phone_number'] ?? '';
$message = $_POST['message'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $phoneNumber && $message) {
    $result = send_otp_sms($phoneNumber, 'Test User', $message, 'login');
    $testResult = $result;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS Service Test | <?= e(APP_NAME) ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #333;
        }
        input, textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 6px;
            font-size: 16px;
        }
        button {
            background: #4285f4;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
        }
        button:hover {
            background: #3367d6;
        }
        .result {
            margin-top: 20px;
            padding: 15px;
            border-radius: 6px;
        }
        .success {
            background: #e8f5e8;
            color: #2e7d32;
            border: 1px solid #4caf50;
        }
        .error {
            background: #ffebee;
            color: #c62828;
            border: 1px solid #f44336;
        }
        .info-box {
            background: #e3f2fd;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #2196f3;
        }
        .service-info {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 6px;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>📱 SMS Service Test</h1>
        
        <div class="info-box">
            <h3>🔧 SMS Service Information</h3>
            <p><strong>Primary Service:</strong> TextBelt (Free SMS API)</p>
            <p><strong>Fallback:</strong> Mock SMS (logs to file for testing)</p>
            <p><strong>Features:</strong> Works offline, no API keys required, free quota available</p>
        </div>
        
        <form method="post">
            <div class="form-group">
                <label for="phone_number">Phone Number:</label>
                <input type="tel" id="phone_number" name="phone_number" 
                       value="<?= e($phoneNumber) ?>" 
                       placeholder="+1234567890 or 09123456789" required>
                <small>Include country code (e.g., +1 for US, +63 for Philippines)</small>
            </div>
            
            <div class="form-group">
                <label for="message">OTP Code:</label>
                <input type="text" id="message" name="message" 
                       value="<?= e($message ?: '123456') ?>" 
                       placeholder="123456" required>
            </div>
            
            <button type="submit">📤 Send Test SMS</button>
        </form>
        
        <?php if ($testResult): ?>
            <div class="result <?= $testResult['ok'] ? 'success' : 'error' ?>">
                <h3><?= $testResult['ok'] ? '✅ Success' : '❌ Failed' ?></h3>
                <p><strong>Message:</strong> <?= e($testResult['message']) ?></p>
                <?php if (isset($testResult['service'])): ?>
                    <p><strong>Service Used:</strong> <?= e($testResult['service']) ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
        <div class="service-info">
            <h3>📋 SMS Service Details</h3>
            
            <h4>🌐 TextBelt API (Primary)</h4>
            <ul>
                <li>✅ Completely free service</li>
                <li>✅ No registration required</li>
                <li>✅ Works internationally</li>
                <li>⚠️ Limited free quota per day</li>
            </ul>
            
            <h4>🔧 Mock SMS (Fallback)</h4>
            <ul>
                <li>✅ Always works for testing</li>
                <li>✅ Logs messages to sms_log.txt</li>
                <li>✅ Perfect for development</li>
                <li>ℹ️ Check sms_log.txt file for message content</li>
            </ul>
        </div>
        
        <?php
        // Show recent SMS log entries
        $logFile = __DIR__ . '/sms_log.txt';
        if (file_exists($logFile)):
            $logs = file($logFile, FILE_IGNORE_NEW_LINES);
            $recentLogs = array_slice($logs, -3); // Last 3 entries
        ?>
            <div class="service-info">
                <h3>📝 Recent SMS Log (Last 3 entries)</h3>
                <?php foreach ($recentLogs as $log): 
                    $data = json_decode($log, true);
                    if ($data):
                ?>
                    <div style="background: #f0f0f0; padding: 10px; margin: 5px 0; border-radius: 4px; font-family: monospace; font-size: 12px;">
                        <strong>Time:</strong> <?= e($data['timestamp']) ?><br>
                        <strong>Phone:</strong> <?= e($data['phone']) ?><br>
                        <strong>Message:</strong> <?= e($data['message']) ?><br>
                        <strong>Service:</strong> <?= e($data['service']) ?>
                    </div>
                <?php endif; endforeach; ?>
            </div>
        <?php endif; ?>
        
        <div style="text-align: center; margin-top: 30px;">
            <a href="login.php" style="color: #4285f4; text-decoration: none; margin: 0 15px;">← Back to Login</a>
            <a href="register.php" style="color: #4285f4; text-decoration: none; margin: 0 15px;">Register →</a>
        </div>
    </div>
</body>
</html>