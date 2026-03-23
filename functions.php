<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function project_base_path(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

    foreach (['/admin/', '/user/'] as $segment) {
        $pos = strpos($script, $segment);
        if ($pos !== false) {
            $base = substr($script, 0, $pos);
            return $base !== '' ? $base : '';
        }
    }

    $dir = str_replace('\\', '/', dirname($script));
    return $dir === '/' ? '' : rtrim($dir, '/');
}

function url_for(string $path = ''): string
{
    $path = ltrim($path, '/');
    $base = project_base_path();

    if ($path === '') {
        return $base !== '' ? $base : '/';
    }

    return ($base !== '' ? $base : '') . '/' . $path;
}

function redirect(string $path): never
{
    if (
        str_starts_with($path, 'http://') ||
        str_starts_with($path, 'https://') ||
        str_starts_with($path, '/')
    ) {
        header('Location: ' . $path);
        exit;
    }

    header('Location: ' . url_for($path));
    exit;
}

function set_flash(string $key, string $message): void
{
    $_SESSION['flash'][$key] = $message;
}

function get_flash(string $key): ?string
{
    if (!isset($_SESSION['flash'][$key])) {
        return null;
    }

    $message = (string) $_SESSION['flash'][$key];
    unset($_SESSION['flash'][$key]);
    return $message;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = (string) ($_POST['csrf_token'] ?? '');

    if ($token === '' || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $token)) {
        http_response_code(419);
        exit('Invalid CSRF token. Please go back and try again.');
    }
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function check_session_timeout(): void
{
    // Set timeout to 5 minutes (300 seconds)
    $timeout_duration = 300;
    
    // Check if last activity is set
    if (isset($_SESSION['last_activity'])) {
        // Calculate time since last activity
        $time_since_last_activity = time() - $_SESSION['last_activity'];
        
        // If more than 5 minutes have passed, logout
        if ($time_since_last_activity > $timeout_duration) {
            // Clear session
            session_unset();
            session_destroy();
            
            // Start new session for flash message
            session_start();
            set_flash('error', 'Your session has expired due to inactivity. Please log in again.');
            
            // Redirect to login
            redirect('login.php');
        }
    }
    
    // Update last activity time
    $_SESSION['last_activity'] = time();
}

function update_session_activity(): void
{
    if (is_logged_in()) {
        $_SESSION['last_activity'] = time();
    }
}

function normalize_role(?string $role): string
{
    $role = strtolower(trim((string) $role));

    return match ($role) {
        'admin', 'administrator' => 'admin',
        'user', 'member', '' => 'user',
        default => $role,
    };
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare('
        SELECT id, full_name, email, is_verified, role, created_at
        FROM users
        WHERE id = ?
        LIMIT 1
    ');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        return null;
    }

    $user['role'] = normalize_role((string) ($user['role'] ?? 'user'));
    return $user;
}

function current_role(): string
{
    if (!empty($_SESSION['role'])) {
        return normalize_role((string) $_SESSION['role']);
    }

    $user = current_user();

    if ($user) {
        $_SESSION['role'] = normalize_role((string) ($user['role'] ?? 'user'));
        return (string) $_SESSION['role'];
    }

    return 'user';
}

function is_admin(): bool
{
    return current_role() === 'admin';
}

function dashboard_path_by_role(?array $user = null): string
{
    $role = $user
        ? normalize_role((string) ($user['role'] ?? 'user'))
        : current_role();

    if ($role === 'admin') {
        return url_for('admin/admin_dashboard.php');
    }

    return url_for('user/user_dashboard.php');
}

function require_guest(): void
{
    if (is_logged_in()) {
        redirect(dashboard_path_by_role());
    }
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('error', 'Please log in first.');
        redirect('login.php');
    }
    
    // Check for session timeout
    check_session_timeout();
}

function require_admin(): void
{
    require_login();

    $user = current_user();

    if (!$user) {
        redirect('logout.php');
    }

    $_SESSION['role'] = normalize_role((string) ($user['role'] ?? 'user'));

    if ($_SESSION['role'] !== 'admin') {
        redirect('user/user_dashboard.php');
    }
}

function require_user_role(): void
{
    require_login();

    $user = current_user();

    if (!$user) {
        redirect('logout.php');
    }

    $_SESSION['role'] = normalize_role((string) ($user['role'] ?? 'user'));

    if ($_SESSION['role'] !== 'user') {
        redirect('admin/admin_dashboard.php');
    }
}

function find_user_by_email(string $email): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user) {
        return null;
    }

    $user['role'] = normalize_role((string) ($user['role'] ?? 'user'));
    return $user;
}

function generate_otp(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function invalidate_active_otp(int $userId, string $purpose): void
{
    $stmt = db()->prepare("
        UPDATE otp_codes
        SET used_at = NOW()
        WHERE user_id = ?
          AND purpose = ?
          AND used_at IS NULL
    ");
    $stmt->execute([$userId, $purpose]);
}

function issue_otp(int $userId, string $purpose, string $deliveryMethod = 'email'): string
{
    $otp = generate_otp();

    invalidate_active_otp($userId, $purpose);

    $expiresAt = date('Y-m-d H:i:s', strtotime('+' . OTP_EXPIRES_MINUTES . ' minutes'));

    $stmt = db()->prepare("
        INSERT INTO otp_codes (user_id, purpose, otp_hash, expires_at, used_at)
        VALUES (?, ?, ?, ?, NULL)
    ");
    $stmt->execute([
        $userId,
        $purpose,
        password_hash($otp, PASSWORD_DEFAULT),
        $expiresAt,
    ]);

    return $otp;
}

function get_latest_active_otp(int $userId, string $purpose): ?array
{
    $stmt = db()->prepare("
        SELECT *
        FROM otp_codes
        WHERE user_id = ?
          AND purpose = ?
          AND used_at IS NULL
          AND expires_at >= NOW()
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$userId, $purpose]);
    $otp = $stmt->fetch();

    return $otp ?: null;
}

function verify_otp_code(int $userId, string $purpose, string $inputOtp): bool
{
    $inputOtp = trim($inputOtp);
    $record = get_latest_active_otp($userId, $purpose);

    if (!$record) {
        return false;
    }

    if (!password_verify($inputOtp, (string) $record['otp_hash'])) {
        return false;
    }

    $stmt = db()->prepare("
        UPDATE otp_codes
        SET used_at = NOW()
        WHERE id = ?
          AND used_at IS NULL
    ");
    $stmt->execute([(int) $record['id']]);

    return true;
}

function ensure_payment_confirmations_table(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payment_confirmations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            booking_id INT NOT NULL,
            confirmation_token VARCHAR(64) NOT NULL UNIQUE,
            status ENUM('pending', 'confirmed', 'expired') DEFAULT 'pending',
            expires_at DATETIME NOT NULL,
            confirmed_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_payment_conf_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_token (confirmation_token),
            INDEX idx_user_booking (user_id, booking_id),
            INDEX idx_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function generate_payment_confirmation_token(): string
{
    return bin2hex(random_bytes(32));
}

function create_payment_confirmation(PDO $pdo, int $userId, int $bookingId): string
{
    ensure_payment_confirmations_table($pdo);
    
    $token = generate_payment_confirmation_token();
    $expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));
    
    // Invalidate any existing pending confirmations for this booking
    $stmt = $pdo->prepare("
        UPDATE payment_confirmations 
        SET status = 'expired' 
        WHERE user_id = ? AND booking_id = ? AND status = 'pending'
    ");
    $stmt->execute([$userId, $bookingId]);
    
    // Create new confirmation
    $stmt = $pdo->prepare("
        INSERT INTO payment_confirmations (user_id, booking_id, confirmation_token, expires_at)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$userId, $bookingId, $token, $expiresAt]);
    
    return $token;
}

function is_payment_confirmed(PDO $pdo, int $userId, int $bookingId): bool
{
    $stmt = $pdo->prepare("
        SELECT id FROM payment_confirmations 
        WHERE user_id = ? AND booking_id = ? AND status = 'confirmed'
        LIMIT 1
    ");
    $stmt->execute([$userId, $bookingId]);
    return (bool)$stmt->fetchColumn();
}

function format_seconds_remaining(?string $expiresAt): string
{
    if (!$expiresAt) {
        return 'Unknown';
    }

    $remaining = strtotime($expiresAt) - time();

    if ($remaining <= 0) {
        return 'Expired';
    }

    $minutes = intdiv($remaining, 60);
    $seconds = $remaining % 60;

    return sprintf('%02d:%02d', $minutes, $seconds);
}