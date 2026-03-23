<?php
require_once __DIR__ . '/functions.php';
require_guest();

$cssVersion = @filemtime(__DIR__ . '/assets/style.css') ?: time();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS OTP Demo | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/style.css?v=<?= e((string) $cssVersion) ?>">
    <style>
        .demo-container {
            max-width: 900px;
            margin: 50px auto;
            padding: 30px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            color: #333;
        }
        .demo-header {
            text-align: center;
            margin-bottom: 40px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f0f0f0;
        }
        .demo-title {
            font-size: 36px;
            font-weight: bold;
            color: #4285f4;
            margin: 0 0 10px 0;
        }
        .demo-subtitle {
            font-size: 18px;
            color: #666;
            margin: 0;
        }
        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            margin: 30px 0;
        }
        .feature-card {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            padding: 25px;
            border-radius: 12px;
            border-left: 5px solid #4285f4;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: transform 0.2s ease;
        }
        .feature-card:hover {
            transform: translateY(-5px);
        }
        .feature-icon {
            font-size: 32px;
            margin-bottom: 15px;
        }
        .feature-title {
            font-size: 18px;
            font-weight: bold;
            color: #4285f4;
            margin-bottom: 10px;
        }
        .feature-desc {
            color: #666;
            line-height: 1.6;
        }
        .comparison-table {
            width: 100%;
            border-collapse: collapse;
            margin: 30px 0;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .comparison-table th {
            background: #4285f4;
            color: white;
            padding: 15px;
            text-align: left;
        }
        .comparison-table td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }
        .comparison-table tr:nth-child(even) {
            background: #f8f9fa;
        }
        .action-buttons {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 40px 0;
        }
        .action-btn {
            display: block;
            padding: 15px 25px;
            text-align: center;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 500;
            font-size: 16px;
            transition: all 0.2s ease;
        }
        .btn-primary {
            background: linear-gradient(135deg, #4285f4, #34a853);
            color: white;
        }
        .btn-secondary {
            background: linear-gradient(135deg, #ff9800, #f57c00);
            color: white;
        }
        .btn-info {
            background: linear-gradient(135deg, #2196f3, #03a9f4);
            color: white;
        }
        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        .info-box {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            padding: 20px;
            border-radius: 10px;
            margin: 25px 0;
            border-left: 5px solid #2196f3;
        }
        .warning-box {
            background: linear-gradient(135deg, #fff3e0, #ffcc02);
            padding: 20px;
            border-radius: 10px;
            margin: 25px 0;
            border-left: 5px solid #ff9800;
        }
    </style>
</head>
<body>
    <div class="demo-container">
        <div class="demo-header">
            <h1 class="demo-title">📱 SMS OTP System</h1>
            <p class="demo-subtitle">Offline-capable authentication with free SMS delivery</p>
        </div>
        
        <div class="info-box">
            <h3>🎯 Key Benefits</h3>
            <p><strong>Works Offline:</strong> SMS OTP allows users to authenticate even when internet connectivity is poor or unavailable. Perfect for areas with unreliable internet or mobile-only users.</p>
        </div>
        
        <div class="features-grid">
            <div class="feature-card">
                <div class="feature-icon">📧</div>
                <div class="feature-title">Email OTP</div>
                <div class="feature-desc">
                    Traditional email delivery for users with reliable internet. Instant delivery and rich formatting support.
                </div>
            </div>
            
            <div class="feature-card">
                <div class="feature-icon">📱</div>
                <div class="feature-title">SMS OTP</div>
                <div class="feature-desc">
                    SMS delivery works offline and reaches users anywhere. Perfect for areas with poor internet connectivity.
                </div>
            </div>
            
            <div class="feature-card">
                <div class="feature-icon">🔄</div>
                <div class="feature-title">User Choice</div>
                <div class="feature-desc">
                    Users can choose their preferred delivery method during login. Automatic fallback ensures reliability.
                </div>
            </div>
            
            <div class="feature-card">
                <div class="feature-icon">🆓</div>
                <div class="feature-title">Free Service</div>
                <div class="feature-desc">
                    Uses TextBelt free SMS API with no registration required. Mock SMS fallback for development testing.
                </div>
            </div>
        </div>
        
        <h3>📊 Email vs SMS Comparison</h3>
        <table class="comparison-table">
            <thead>
                <tr>
                    <th>Feature</th>
                    <th>📧 Email OTP</th>
                    <th>📱 SMS OTP</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>Internet Required</strong></td>
                    <td>✅ Yes - needs internet</td>
                    <td>❌ No - works offline</td>
                </tr>
                <tr>
                    <td><strong>Delivery Speed</strong></td>
                    <td>⚡ Instant (with internet)</td>
                    <td>📶 Fast (via cellular)</td>
                </tr>
                <tr>
                    <td><strong>Reliability</strong></td>
                    <td>🌐 Depends on internet</td>
                    <td>📡 Depends on cell signal</td>
                </tr>
                <tr>
                    <td><strong>Cost</strong></td>
                    <td>🆓 Free</td>
                    <td>🆓 Free (limited quota)</td>
                </tr>
                <tr>
                    <td><strong>Setup Required</strong></td>
                    <td>📧 Email address only</td>
                    <td>📱 Phone number required</td>
                </tr>
                <tr>
                    <td><strong>Best For</strong></td>
                    <td>🏢 Office/WiFi environments</td>
                    <td>📱 Mobile/offline scenarios</td>
                </tr>
            </tbody>
        </table>
        
        <div class="warning-box">
            <h3>⚠️ SMS Service Information</h3>
            <p><strong>Primary Service:</strong> TextBelt (free SMS API) - Limited daily quota per phone number</p>
            <p><strong>Fallback Service:</strong> Mock SMS (logs to file) - Perfect for development and testing</p>
            <p><strong>Production Note:</strong> For high-volume production use, consider upgrading to paid SMS services like Twilio or AWS SNS</p>
        </div>
        
        <div class="action-buttons">
            <a href="migrate_add_phone.php" class="action-btn btn-info">
                🔧 Run Database Migration
            </a>
            <a href="test_sms.php" class="action-btn btn-secondary">
                📱 Test SMS Service
            </a>
            <a href="register.php" class="action-btn btn-primary">
                📝 Register with Phone
            </a>
            <a href="login.php" class="action-btn btn-primary">
                🔐 Login with OTP Choice
            </a>
        </div>
        
        <div class="info-box">
            <h3>🚀 Getting Started</h3>
            <ol>
                <li><strong>Run Migration:</strong> Click "Run Database Migration" to add phone number support</li>
                <li><strong>Test SMS:</strong> Use "Test SMS Service" to verify SMS functionality</li>
                <li><strong>Register:</strong> Create account with phone number (optional)</li>
                <li><strong>Login:</strong> Choose between email or SMS OTP delivery</li>
            </ol>
        </div>
        
        <div style="text-align: center; margin-top: 40px; padding-top: 20px; border-top: 2px solid #f0f0f0;">
            <p style="color: #666; font-size: 14px;">
                SMS OTP System - Enabling offline authentication for better user experience
            </p>
        </div>
    </div>
</body>
</html>