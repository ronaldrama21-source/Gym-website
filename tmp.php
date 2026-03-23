<?php
$f = 'c:\wamp64\www\securityproject\user\user_dashboard.php';
$c = file_get_contents($f);
$r = [
    'color: #ffffff' => 'color: #111827',
    'color: #9db0c3' => 'color: #6b7280',
    'background: rgba(255, 255, 255, 0.03)' => 'background: #f8fafc',
    'background: rgba(255, 255, 255, 0.05)' => 'background: #f8fafc',
    'background: rgba(255, 255, 255, 0.1)' => 'background: #ffffff',
    'border: 1px solid rgba(255, 255, 255, 0.2)' => 'border: 1px solid rgba(0, 0, 0, 0.12)',
    'border: 1px solid rgba(255, 255, 255, 0.1)' => 'border: 1px solid rgba(0, 0, 0, 0.09)',
    'border-top: 1px solid rgba(255, 255, 255, 0.1)' => 'border-top: 1px solid rgba(0, 0, 0, 0.09)',
    'color: rgba(255, 255, 255, 0.5)' => 'color: rgba(0, 0, 0, 0.5)'
];
$c = strtr($c, $r);
file_put_contents($f, $c);
echo "Replaced successfully\n";
?>
