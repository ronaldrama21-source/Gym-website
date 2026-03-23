<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

define('APP_NAME', 'GymFitness');
define('APP_URL', 'http://localhost/securityproject');
define('TIMEZONE', 'Asia/Manila');

date_default_timezone_set(TIMEZONE);

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'securitydatabase');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_PORT', '3306');

define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_USERNAME', 'ronaldrama689@gmail.com');
define('MAIL_PASSWORD', 'nxwc zely zaxm fxpw');
define('MAIL_FROM_EMAIL', 'ronaldrama689@gmail.com');
define('MAIL_FROM_NAME', 'GymFitness Auth');

define('OTP_EXPIRES_MINUTES', 10);
define('PASSWORD_MIN_LENGTH', 8);

if (!function_exists('env_value')) {
    function env_value(string $key, ?string $default = null): ?string
    {
        $value = getenv($key);
        return ($value !== false && $value !== '') ? $value : $default;
    }
}

if (!function_exists('app_url')) {
    function app_url(string $path = ''): string
    {
        $base = rtrim(APP_URL, '/');
        $path = ltrim($path, '/');
        return $path === '' ? $base : $base . '/' . $path;
    }
}