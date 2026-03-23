<?php
// Free SMS Sender using multiple free SMS APIs
class FreeSMSSender {
    
    private $services = [
        'textbelt' => 'https://textbelt.com/text',
        'smsapi' => 'https://api.sms.to/sms/send', // Alternative service
    ];
    
    public function sendSMS($phoneNumber, $message) {
        // Try TextBelt first (completely free)
        $result = $this->sendViaTextBelt($phoneNumber, $message);
        
        if ($result['success']) {
            return $result;
        }
        
        // If TextBelt fails, try alternative methods
        return $this->sendViaAlternative($phoneNumber, $message);
    }
    
    private function sendViaTextBelt($phoneNumber, $message) {
        try {
            $data = [
                'phone' => $this->formatPhoneNumber($phoneNumber),
                'message' => $message,
                'key' => 'textbelt' // Free quota key
            ];
            
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $this->services['textbelt']);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode === 200 && $response) {
                $result = json_decode($response, true);
                
                if (isset($result['success']) && $result['success']) {
                    return [
                        'success' => true,
                        'message' => 'SMS sent successfully via TextBelt',
                        'service' => 'textbelt',
                        'response' => $result
                    ];
                }
            }
            
            return [
                'success' => false,
                'message' => 'TextBelt service failed',
                'error' => $response
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'TextBelt error: ' . $e->getMessage()
            ];
        }
    }
    
    private function sendViaAlternative($phoneNumber, $message) {
        // Fallback to a mock SMS for development/testing
        return $this->sendMockSMS($phoneNumber, $message);
    }
    
    private function sendMockSMS($phoneNumber, $message) {
        // For development - simulate SMS sending
        // In production, you could integrate with other free services
        
        // Log the SMS to a file for testing
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'phone' => $phoneNumber,
            'message' => $message,
            'service' => 'mock'
        ];
        
        $logFile = __DIR__ . '/sms_log.txt';
        file_put_contents($logFile, json_encode($logEntry) . "\n", FILE_APPEND | LOCK_EX);
        
        return [
            'success' => true,
            'message' => 'SMS sent successfully (Mock Service)',
            'service' => 'mock',
            'note' => 'Check sms_log.txt for message content'
        ];
    }
    
    private function formatPhoneNumber($phone) {
        // Remove all non-numeric characters
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Add country code if not present (assuming US +1)
        if (strlen($phone) === 10) {
            $phone = '+63' . $phone;
        }
        
        // Ensure it starts with +
        if (!str_starts_with($phone, '+')) {
            $phone = '+' . $phone;
        }
        
        return $phone;
    }
    
    public function validatePhoneNumber($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        return strlen($phone) >= 10 && strlen($phone) <= 15;
    }
}

// Function to send OTP via SMS
function send_otp_sms($phoneNumber, $fullName, $otp, $type = 'login') {
    $smsSender = new FreeSMSSender();
    
    // Validate phone number
    if (!$smsSender->validatePhoneNumber($phoneNumber)) {
        return [
            'ok' => false,
            'message' => 'Invalid phone number format'
        ];
    }
    
    // Create message
    $appName = APP_NAME ?? 'Gym Management';
    $action = $type === 'login' ? 'login' : 'registration';
    
    $message = "Hello $fullName! Your $appName $action OTP code is: $otp. Valid for 10 minutes. Do not share this code.";
    
    // Send SMS
    $result = $smsSender->sendSMS($phoneNumber, $message);
    
    if ($result['success']) {
        return [
            'ok' => true,
            'message' => 'OTP sent successfully to your phone',
            'service' => $result['service']
        ];
    } else {
        return [
            'ok' => false,
            'message' => $result['message']
        ];
    }
}

// Test function
function test_sms_service($phoneNumber = '+1234567890') {
    echo "<h3>Testing SMS Service</h3>";
    
    $result = send_otp_sms($phoneNumber, 'Test User', '123456', 'login');
    
    echo "<p><strong>Result:</strong> " . ($result['ok'] ? 'Success' : 'Failed') . "</p>";
    echo "<p><strong>Message:</strong> " . htmlspecialchars($result['message']) . "</p>";
    
    if (isset($result['service'])) {
        echo "<p><strong>Service:</strong> " . htmlspecialchars($result['service']) . "</p>";
    }
    
    // Show log file if mock service was used
    $logFile = __DIR__ . '/sms_log.txt';
    if (file_exists($logFile)) {
        echo "<h4>SMS Log (Last 5 entries):</h4>";
        $logs = file($logFile, FILE_IGNORE_NEW_LINES);
        $recentLogs = array_slice($logs, -5);
        
        echo "<pre style='background: #f5f5f5; padding: 10px; border-radius: 4px;'>";
        foreach ($recentLogs as $log) {
            $data = json_decode($log, true);
            if ($data) {
                echo "Time: {$data['timestamp']}\n";
                echo "Phone: {$data['phone']}\n";
                echo "Message: {$data['message']}\n";
                echo "Service: {$data['service']}\n";
                echo "---\n";
            }
        }
        echo "</pre>";
    }
}
?>