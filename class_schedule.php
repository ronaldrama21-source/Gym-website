<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../functions.php';

if (function_exists('require_user_role')) {
    require_user_role();
} else {
    require_login();
    if (($_SESSION['role'] ?? '') === 'admin') {
        header('Location: ' . (function_exists('url_for') ? url_for('admin/admin_dashboard.php') : '../admin/admin_dashboard.php'));
        exit;
    }
}

$pdo = db();
$user = current_user();
$currentPage = 'class_schedule';

function user_url(string $path): string
{
    return function_exists('url_for') ? url_for('user/' . ltrim($path, '/')) : $path;
}

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = ?
    ");
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
          AND column_name = ?
    ");
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function ensure_class_bookings_table(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS class_bookings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            schedule_id INT NOT NULL,
            user_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            payment_status ENUM('pending','paid','waived') NOT NULL DEFAULT 'pending',
            booking_status ENUM('active','cancelled') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
}

function create_payment_record(PDO $pdo, int $userId, int $scheduleId, int $bookingId, string $className, float $amount): bool
{
    if (!table_exists($pdo, 'payments')) {
        return false;
    }

    if (!column_exists($pdo, 'payments', 'user_id') || !column_exists($pdo, 'payments', 'amount') || !column_exists($pdo, 'payments', 'status')) {
        return false;
    }

    $columns = [];
    $values = [];
    $params = [];

    $columns[] = 'user_id';
    $values[] = ':user_id';
    $params[':user_id'] = $userId;

    $columns[] = 'amount';
    $values[] = ':amount';
    $params[':amount'] = $amount;

    $columns[] = 'status';
    $values[] = ':status';
    $params[':status'] = 'pending';

    if (column_exists($pdo, 'payments', 'payment_for')) {
        $columns[] = 'payment_for';
        $values[] = ':payment_for';
        $params[':payment_for'] = 'Class Schedule';
    }

    if (column_exists($pdo, 'payments', 'payment_type')) {
        $columns[] = 'payment_type';
        $values[] = ':payment_type';
        $params[':payment_type'] = 'class_schedule';
    }

    if (column_exists($pdo, 'payments', 'reference_id')) {
        $columns[] = 'reference_id';
        $values[] = ':reference_id';
        $params[':reference_id'] = $scheduleId;
    }

    if (column_exists($pdo, 'payments', 'booking_id')) {
        $columns[] = 'booking_id';
        $values[] = ':booking_id';
        $params[':booking_id'] = $bookingId;
    }

    if (column_exists($pdo, 'payments', 'description')) {
        $columns[] = 'description';
        $values[] = ':description';
        $params[':description'] = 'Class booking payment for ' . $className;
    }

    if (column_exists($pdo, 'payments', 'notes')) {
        $columns[] = 'notes';
        $values[] = ':notes';
        $params[':notes'] = 'Class booking payment for ' . $className;
    }

    if (column_exists($pdo, 'payments', 'created_at')) {
        $columns[] = 'created_at';
        $values[] = ':created_at';
        $params[':created_at'] = date('Y-m-d H:i:s');
    }

    try {
        $sql = "INSERT INTO payments (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $values) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

ensure_class_bookings_table($pdo);

$userId = (int) ($user['id'] ?? 0);
$success = get_flash('success');
$error = get_flash('error');

// Handle class schedule request submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_class_schedule'])) {
    if (function_exists('verify_csrf')) {
        verify_csrf();
    }
    
    $userId = (int) ($user['id'] ?? 0);
    $requestData = [
        'class_name' => trim((string) ($_POST['class_name'] ?? '')),
        'class_date' => trim((string) ($_POST['class_date'] ?? '')),
        'schedule_day' => trim((string) ($_POST['schedule_day'] ?? '')),
        'start_time' => trim((string) ($_POST['start_time'] ?? '')),
        'end_time' => trim((string) ($_POST['end_time'] ?? '')),
        'duration_value' => (int) ($_POST['duration_value'] ?? 1),
        'duration_unit' => trim((string) ($_POST['duration_unit'] ?? 'week')),
        'end_date' => trim((string) ($_POST['end_date'] ?? '')),
        'room_name' => trim((string) ($_POST['room_name'] ?? '')),
        'level' => trim((string) ($_POST['level'] ?? 'All Levels')),
        'capacity' => (int) ($_POST['capacity'] ?? 10),
        'class_fee' => 0.00, // Default fee, only admin can set this
        'description' => trim((string) ($_POST['description'] ?? ''))
    ];
    
    // Validation
    $errors = [];
    if (empty($requestData['class_name'])) {
        $errors[] = 'Class name is required.';
    }
    if (empty($requestData['class_date'])) {
        $errors[] = 'Class date is required.';
    }
    if (empty($requestData['start_time'])) {
        $errors[] = 'Start time is required.';
    }
    if (empty($requestData['end_time'])) {
        $errors[] = 'End time is required.';
    }
    if ($requestData['capacity'] < 1) {
        $errors[] = 'Capacity must be at least 1.';
    }
    
    if (empty($errors)) {
        try {
            // Create class_schedule_requests table if it doesn't exist
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS class_schedule_requests (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT UNSIGNED NOT NULL,
                    class_name VARCHAR(150) NOT NULL,
                    trainer_name VARCHAR(100) DEFAULT NULL,
                    class_date DATE NOT NULL,
                    schedule_day VARCHAR(20) DEFAULT NULL,
                    start_time TIME NOT NULL,
                    end_time TIME NOT NULL,
                    duration_value INT DEFAULT 1,
                    duration_unit VARCHAR(20) DEFAULT 'week',
                    end_date DATE DEFAULT NULL,
                    room_name VARCHAR(100) DEFAULT NULL,
                    level VARCHAR(50) DEFAULT 'All Levels',
                    capacity INT DEFAULT 10,
                    class_fee DECIMAL(10,2) DEFAULT 0.00,
                    description TEXT DEFAULT NULL,
                    status ENUM('pending','approved','rejected') DEFAULT 'pending',
                    admin_notes TEXT DEFAULT NULL,
                    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    reviewed_at TIMESTAMP NULL DEFAULT NULL,
                    reviewed_by INT UNSIGNED NULL,
                    INDEX idx_user_id (user_id),
                    INDEX idx_status (status),
                    CONSTRAINT fk_class_request_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                    CONSTRAINT fk_class_request_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            
            // Insert the request
            $stmt = $pdo->prepare("
                INSERT INTO class_schedule_requests (
                    user_id, class_name, class_date, schedule_day,
                    start_time, end_time, duration_value, duration_unit, end_date,
                    room_name, level, capacity, class_fee, description
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $userId,
                $requestData['class_name'],
                $requestData['class_date'],
                $requestData['schedule_day'],
                $requestData['start_time'],
                $requestData['end_time'],
                $requestData['duration_value'],
                $requestData['duration_unit'],
                $requestData['end_date'],
                $requestData['room_name'],
                $requestData['level'],
                $requestData['capacity'],
                $requestData['class_fee'],
                $requestData['description']
            ]);
            
            set_flash('success', 'Class schedule request submitted successfully! Admin will review your request.');
            header('Location: ' . user_url('class_schedule.php'));
            exit;
            
        } catch (Exception $e) {
            set_flash('error', 'Error submitting request: ' . $e->getMessage());
        }
    } else {
        set_flash('error', implode(' ', $errors));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('verify_csrf')) {
        verify_csrf();
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'book_class') {
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);

        if ($scheduleId <= 0) {
            set_flash('error', 'Invalid class selected.');
            header('Location: ' . user_url('class_schedule.php'));
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT cs.*
            FROM class_schedules cs
            WHERE cs.id = ?
              AND cs.status = 'active'
            LIMIT 1
        ");
        $stmt->execute([$scheduleId]);
        $schedule = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$schedule) {
            set_flash('error', 'Selected class is not available.');
            header('Location: ' . user_url('class_schedule.php'));
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT id
            FROM class_bookings
            WHERE schedule_id = ?
              AND user_id = ?
              AND booking_status = 'active'
            LIMIT 1
        ");
        $stmt->execute([$scheduleId, $userId]);
        $existingBookingId = (int) ($stmt->fetchColumn() ?: 0);

        if ($existingBookingId > 0) {
            set_flash('error', 'You already availed this class.');
            header('Location: ' . user_url('class_schedule.php'));
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM class_bookings
            WHERE schedule_id = ?
              AND booking_status = 'active'
        ");
        $stmt->execute([$scheduleId]);
        $bookedCount = (int) $stmt->fetchColumn();

        $capacity = (int) ($schedule['capacity'] ?? 0);
        if ($capacity > 0 && $bookedCount >= $capacity) {
            set_flash('error', 'This class is already full.');
            header('Location: ' . user_url('class_schedule.php'));
            exit;
        }

        $amount = 0.00;
        if (array_key_exists('class_fee', $schedule)) {
            $amount = (float) ($schedule['class_fee'] ?? 0);
        } elseif (column_exists($pdo, 'class_schedules', 'class_fee')) {
            $amount = (float) ($schedule['class_fee'] ?? 0);
        }

        $paymentStatus = $amount > 0 ? 'pending' : 'paid';

        $stmt = $pdo->prepare("
            INSERT INTO class_bookings (
                schedule_id,
                user_id,
                amount,
                payment_status,
                booking_status
            ) VALUES (?, ?, ?, ?, 'active')
        ");
        $stmt->execute([
            $scheduleId,
            $userId,
            $amount,
            $paymentStatus
        ]);

        $bookingId = (int) $pdo->lastInsertId();

        if ($amount > 0) {
            create_payment_record(
                $pdo,
                $userId,
                $scheduleId,
                $bookingId,
                (string) ($schedule['class_name'] ?? 'Class Schedule'),
                $amount
            );

            set_flash('success', 'Class availed successfully. Please complete your payment.');
        } else {
            set_flash('success', 'Class availed successfully. No payment required for this class.');
        }

        // Always redirect to payments page after availing a class
        header('Location: ' . user_url('payments.php') . '?booking=' . $bookingId);
        exit;
    }
    
    if ($action === 'cancel_booking') {
        $bookingId = (int) ($_POST['booking_id'] ?? 0);
        
        if ($bookingId <= 0) {
            set_flash('error', 'Invalid booking selected.');
            header('Location: ' . user_url('class_schedule.php'));
            exit;
        }
        
        // Verify booking belongs to user and get details
        $stmt = $pdo->prepare("
            SELECT cb.*, cs.class_name, cs.class_date, cs.start_time
            FROM class_bookings cb
            JOIN class_schedules cs ON cs.id = cb.schedule_id
            WHERE cb.id = ? AND cb.user_id = ? AND cb.booking_status = 'active'
            LIMIT 1
        ");
        $stmt->execute([$bookingId, $userId]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$booking) {
            set_flash('error', 'Booking not found or already cancelled.');
            header('Location: ' . user_url('class_schedule.php'));
            exit;
        }
        
        // Check if class is in the future (allow cancellation only for future classes)
        $classDateTime = $booking['class_date'] . ' ' . $booking['start_time'];
        if (strtotime($classDateTime) <= time()) {
            set_flash('error', 'Cannot cancel past or ongoing classes.');
            header('Location: ' . user_url('class_schedule.php'));
            exit;
        }
        
        try {
            // Start transaction
            $pdo->beginTransaction();
            
            // Update booking status to cancelled
            $stmt = $pdo->prepare("
                UPDATE class_bookings 
                SET booking_status = 'cancelled', updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$bookingId]);
            
            // If there was a payment, mark it as refunded (optional - you might want different logic)
            if ($booking['payment_status'] === 'paid' && $booking['amount'] > 0) {
                $stmt = $pdo->prepare("
                    UPDATE payments 
                    SET status = 'refunded', updated_at = NOW()
                    WHERE booking_id = ? AND user_id = ?
                ");
                $stmt->execute([$bookingId, $userId]);
            }
            
            // Remove any attendance records for this booking
            $stmt = $pdo->prepare("
                DELETE FROM attendance 
                WHERE booking_id = ? AND user_id = ?
            ");
            $stmt->execute([$bookingId, $userId]);
            
            $pdo->commit();
            
            set_flash('success', 'Class booking cancelled successfully. ' . 
                     ($booking['amount'] > 0 ? 'Refund will be processed if applicable.' : ''));
            
        } catch (Exception $e) {
            $pdo->rollback();
            set_flash('error', 'Failed to cancel booking. Please try again.');
        }
        
        header('Location: ' . user_url('class_schedule.php'));
        exit;
    }
}

$totalSchedules = 0;
$myBookingsCount = 0;
$pendingPaymentsCount = 0;
$myRequestsCount = 0;
$availableSchedules = [];
$myBookings = [];
$myRequests = [];

if (table_exists($pdo, 'class_schedules')) {
    $totalSchedulesStmt = $pdo->query("
        SELECT COUNT(*)
        FROM class_schedules
        WHERE status = 'active'
    ");
    $totalSchedules = (int) $totalSchedulesStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM class_bookings
        WHERE user_id = ?
          AND booking_status = 'active'
    ");
    $stmt->execute([$userId]);
    $myBookingsCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM class_bookings
        WHERE user_id = ?
          AND booking_status = 'active'
          AND payment_status = 'pending'
    ");
    $stmt->execute([$userId]);
    $pendingPaymentsCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT
            cs.*,
            COALESCE(cb.booked_count, 0) AS booked_count
        FROM class_schedules cs
        LEFT JOIN (
            SELECT schedule_id, COUNT(*) AS booked_count
            FROM class_bookings
            WHERE booking_status = 'active'
            GROUP BY schedule_id
        ) cb ON cb.schedule_id = cs.id
        WHERE cs.status = 'active'
        ORDER BY cs.class_date ASC, cs.start_time ASC, cs.id DESC
    ");
    $stmt->execute();
    $availableSchedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("
        SELECT
            cb.id AS booking_id,
            cb.amount,
            cb.payment_status,
            cs.class_name,
            cs.trainer_name,
            cs.class_date,
            cs.schedule_day,
            cs.start_time,
            cs.end_time,
            cs.duration_value,
            cs.duration_unit,
            cs.end_date,
            cs.room_name,
            cs.level
        FROM class_bookings cb
        INNER JOIN class_schedules cs ON cs.id = cb.schedule_id
        WHERE cb.user_id = ?
          AND cb.booking_status = 'active'
        ORDER BY cs.class_date ASC, cs.start_time ASC, cb.id DESC
    ");
    $stmt->execute([$userId]);
    $myBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$bookedScheduleMap = [];
foreach ($myBookings as $booking) {
    $key = (string) ($booking['booking_id'] ?? '');
    $bookedScheduleMap[(string) ($booking['booking_id'] ?? '')] = $booking;
}

$userBookedBySchedule = [];
foreach ($myBookings as $booking) {
    $scheduleKeyStmt = $pdo->prepare("
        SELECT schedule_id
        FROM class_bookings
        WHERE id = ?
        LIMIT 1
    ");
    $scheduleKeyStmt->execute([(int) $booking['booking_id']]);
    $sid = (int) $scheduleKeyStmt->fetchColumn();
    if ($sid > 0) {
        $userBookedBySchedule[$sid] = $booking;
    }
}

// Get user's class schedule requests
if (table_exists($pdo, 'class_schedule_requests')) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM class_schedule_requests
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $myRequestsCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT *
        FROM class_schedule_requests
        WHERE user_id = ?
        ORDER BY requested_at DESC
        LIMIT 10
    ");
    $stmt->execute([$userId]);
    $myRequests = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Schedule | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../assets/user-white-theme.css?v=<?= time() ?>">
    
    <!-- CRITICAL INLINE STYLES - BYPASS CSS CACHE -->
    <style>
        body { margin: 0 !important; padding: 0 !important; background: #f5f5f5 !important; }
        .dashboard-shell { display: flex !important; min-height: 100vh !important; background: #f5f5f5 !important; }
        .dashboard-sidebar { width: 300px !important; flex-shrink: 0 !important; background: #1a1d29 !important; color: #e5eef7 !important; }
        .dashboard-main { flex: 1 !important; background: #f5f5f5 !important; padding: 24px !important; min-height: 100vh !important; overflow-x: auto !important; }
        .dashboard-main, .dashboard-main * { color: #000000 !important; }
        .dashboard-main h1 { font-size: 30px !important; font-weight: 800 !important; color: #000000 !important; }
        .dashboard-main h2 { font-size: 22px !important; font-weight: 700 !important; color: #000000 !important; }
        .dashboard-main h3 { font-size: 18px !important; font-weight: 600 !important; color: #000000 !important; }
        .admin-stat-card, .admin-panel, .admin-hero-panel, .topbar, .card { background: #ffffff !important; border: 1px solid #e5e7eb !important; border-radius: 12px !important; box-shadow: 0 6px 16px rgba(0, 0, 0, 0.18), 0 3px 8px rgba(0, 0, 0, 0.12) !important; }
        .dashboard-main table { background: #ffffff !important; width: 100% !important; border-collapse: collapse !important; box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15), 0 3px 8px rgba(0, 0, 0, 0.1) !important; }
        .dashboard-main thead th { background: #f9fafb !important; color: #374151 !important; font-weight: 700 !important; padding: 14px !important; border-bottom: 2px solid #e5e7eb !important; }
        .dashboard-main tbody td { color: #212529 !important; background: #ffffff !important; padding: 14px !important; border-bottom: 1px solid #f3f4f6 !important; }
        .dashboard-main button, .dashboard-main .btn { background: #3b82f6 !important; color: #ffffff !important; border: none !important; padding: 10px 18px !important; border-radius: 8px !important; font-size: 14px !important; font-weight: 600 !important; cursor: pointer !important; }
        .dashboard-main button:hover, .dashboard-main .btn:hover { background: #2563eb !important; }
    </style>
</head>

<body>

    <div class="dashboard-shell">
        <?php require __DIR__ . '/partials/sidebar.php'; ?>

        <main class="dashboard-main">
            <div class="up-page">
                <section class="admin-hero-panel" style="margin-bottom: 40px;">
                    <div>
                        <span class="eyebrow">Class Schedule</span>
                        <h1>Available Classes</h1>
                        <p class="muted">View admin-created classes, avail a schedule, and continue to payment if the class has a fee.</p>
                    </div>
                </section>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?= e($success) ?></div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>

                <section style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
                    <div class="admin-stat-card stat-gradient-blue">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Active Classes</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-bottom: 4px;"><?= e((string) $totalSchedules) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;">Available to book</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">📚</span>
                        </div>
                    </div>

                    <div class="admin-stat-card stat-gradient-green">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">My Bookings</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-bottom: 4px;"><?= e((string) $myBookingsCount) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;">Classes booked</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">✅</span>
                        </div>
                    </div>

                    <div class="admin-stat-card stat-gradient-purple">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">My Requests</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-bottom: 4px;"><?= e((string) $myRequestsCount) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;">Pending requests</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">📝</span>
                        </div>
                    </div>
                </section>

                <!-- Request Class Button -->
                <div style="margin-bottom: 30px; text-align: center;">
                    <button onclick="openRequestModal()" class="btn btn-primary" style="padding: 14px 32px; font-size: 15px; font-weight: 600; display: inline-flex; align-items: center; gap: 10px;">
                        <span style="font-size: 20px;">➕</span> Request New Class Schedule
                    </button>
                </div>

                <!-- Class Schedule Request Modal -->
                <div id="requestModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.5); z-index: 9999; overflow-y: auto; padding: 20px;">
                    <div style="background: white; border-radius: 12px; max-width: 800px; margin: 40px auto; box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);">
                        <div style="padding: 24px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <h2 style="color: #000000 !important; font-size: 20px !important; font-weight: 700 !important; margin: 0 0 4px 0;">Request New Class Schedule</h2>
                                <p style="color: #6b7280 !important; font-size: 13px !important; margin: 0;">Create your own class schedule request and submit it to admin for approval.</p>
                            </div>
                            <button onclick="closeRequestModal()" style="background: none; border: none; font-size: 24px; color: #6b7280; cursor: pointer; padding: 0; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; border-radius: 6px; transition: all 0.2s;" onmouseover="this.style.background='#f3f4f6'" onmouseout="this.style.background='none'">
                                ×
                            </button>
                        </div>
                        
                        <div style="padding: 24px;">
                            <form method="POST" class="form-grid">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                
                                <div class="auth-field">
                                    <label>Class Name *</label>
                                    <input type="text" name="class_name" required placeholder="e.g., Morning Yoga, HIIT Training">
                                </div>

                                <div class="auth-field">
                                    <label>Class Date *</label>
                                    <input type="date" name="class_date" required>
                                </div>

                                <div class="auth-field">
                                    <label>Day of Week</label>
                                    <select name="schedule_day">
                                        <option value="">Select Day</option>
                                        <option value="Monday">Monday</option>
                                        <option value="Tuesday">Tuesday</option>
                                        <option value="Wednesday">Wednesday</option>
                                        <option value="Thursday">Thursday</option>
                                        <option value="Friday">Friday</option>
                                        <option value="Saturday">Saturday</option>
                                        <option value="Sunday">Sunday</option>
                                    </select>
                                </div>

                                <div class="auth-field">
                                    <label>Start Time *</label>
                                    <input type="time" name="start_time" required>
                                </div>

                                <div class="auth-field">
                                    <label>End Time *</label>
                                    <input type="time" name="end_time" required>
                                </div>

                                <div class="auth-field">
                                    <label>Duration Value</label>
                                    <input type="number" name="duration_value" value="1" min="1">
                                </div>

                                <div class="auth-field">
                                    <label>Duration Unit</label>
                                    <select name="duration_unit">
                                        <option value="week">Week(s)</option>
                                        <option value="month">Month(s)</option>
                                        <option value="day">Day(s)</option>
                                    </select>
                                </div>

                                <div class="auth-field">
                                    <label>End Date</label>
                                    <input type="date" name="end_date">
                                </div>

                                <div class="auth-field">
                                    <label>Room/Area</label>
                                    <input type="text" name="room_name" placeholder="e.g., Studio A, Main Floor">
                                </div>

                                <div class="auth-field">
                                    <label>Level</label>
                                    <select name="level">
                                        <option value="All Levels">All Levels</option>
                                        <option value="Beginner">Beginner</option>
                                        <option value="Intermediate">Intermediate</option>
                                        <option value="Advanced">Advanced</option>
                                    </select>
                                </div>

                                <div class="auth-field">
                                    <label>Capacity</label>
                                    <input type="number" name="capacity" value="10" min="1">
                                </div>

                                <div class="auth-field" style="grid-column: 1 / -1;">
                                    <label>Description</label>
                                    <textarea name="description" rows="3" placeholder="Describe the class, what participants can expect, requirements, etc."></textarea>
                                </div>

                                <div style="grid-column: 1 / -1; display: flex; gap: 12px; justify-content: flex-end;">
                                    <button type="button" onclick="closeRequestModal()" class="btn btn-secondary" style="padding: 12px 24px; font-size: 14px; font-weight: 600;">
                                        Cancel
                                    </button>
                                    <button type="submit" name="request_class_schedule" value="1" class="btn btn-primary" style="padding: 12px 24px; font-size: 14px; font-weight: 600;">
                                        Submit Request
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <script>
                function openRequestModal() {
                    document.getElementById('requestModal').style.display = 'block';
                    document.body.style.overflow = 'hidden';
                }

                function closeRequestModal() {
                    document.getElementById('requestModal').style.display = 'none';
                    document.body.style.overflow = 'auto';
                }

                // Close modal when clicking outside
                document.getElementById('requestModal').addEventListener('click', function(e) {
                    if (e.target === this) {
                        closeRequestModal();
                    }
                });
                </script>

                <section class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Available Class Schedules</h2>
                    </div>

                    <?php if (!$availableSchedules): ?>
                        <p class="muted">No active class schedules available yet.</p>
                    <?php else: ?>
                        <div class="payment-table-wrap">
                            <table class="payment-table">
                                <thead>
                                    <tr>
                                        <th>Class Name</th>
                                        <th>Trainer</th>
                                        <th>Date & Time</th>
                                        <th>Level</th>
                                        <th>Slots</th>
                                        <th>Fee</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($availableSchedules as $schedule): ?>
                                        <?php
                                        $scheduleId = (int) ($schedule['id'] ?? 0);
                                        $capacity = (int) ($schedule['capacity'] ?? 0);
                                        $bookedCount = (int) ($schedule['booked_count'] ?? 0);
                                        $slotsLeft = max(0, $capacity - $bookedCount);
                                        $classFee = array_key_exists('class_fee', $schedule) ? (float) ($schedule['class_fee'] ?? 0) : 0.00;
                                        $myBooking = $userBookedBySchedule[$scheduleId] ?? null;
                                        ?>
                                        <tr>
                                            <td><strong><?= e((string) ($schedule['class_name'] ?? 'Class')) ?></strong></td>
                                            <td><?= e((string) ($schedule['trainer_name'] ?? '—')) ?></td>
                                            <td>
                                                <?= !empty($schedule['class_date']) ? e(date('M d, Y', strtotime((string) $schedule['class_date']))) : '—' ?>
                                                <br>
                                                <small><?= e(substr((string) ($schedule['start_time'] ?? ''), 0, 5)) ?> - <?= e(substr((string) ($schedule['end_time'] ?? ''), 0, 5)) ?></small>
                                            </td>
                                            <td><?= e((string) ($schedule['level'] ?? 'All Levels')) ?></td>
                                            <td><?= e((string) $bookedCount) ?> / <?= e((string) $capacity) ?></td>
                                            <td><strong>₱<?= number_format($classFee, 2) ?></strong></td>
                                            <td>
                                                <?php if ($myBooking): ?>
                                                    <?php if (($myBooking['payment_status'] ?? '') === 'pending' && (float) ($myBooking['amount'] ?? 0) > 0): ?>
                                                        <a href="payments.php?booking=<?= e((string) $myBooking['booking_id']) ?>" class="btn btn-primary" style="padding: 8px 12px; font-size: 13px;">Pay</a>
                                                    <?php else: ?>
                                                        <span class="badge approved">Availed</span>
                                                    <?php endif; ?>
                                                <?php elseif ($slotsLeft <= 0 && $capacity > 0): ?>
                                                    <span class="badge gray">Full</span>
                                                <?php else: ?>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="book_class">
                                                        <input type="hidden" name="schedule_id" value="<?= e((string) $scheduleId) ?>">
                                                        <button type="submit" class="btn btn-primary" style="padding: 8px 12px; font-size: 13px;">
                                                            <?= $classFee > 0 ? 'Avail' : 'Avail' ?>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>My Availed Classes</h2>
                    </div>

                    <?php if (!$myBookings): ?>
                        <p class="muted">You have not availed any class yet.</p>
                    <?php else: ?>
                        <div class="payment-table-wrap">
                            <table class="payment-table">
                                <thead>
                                    <tr>
                                        <th>Class Name</th>
                                        <th>Date & Time</th>
                                        <th>Payment Status</th>
                                        <th>Amount</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($myBookings as $booking): ?>
                                        <tr>
                                            <td><strong><?= e((string) ($booking['class_name'] ?? 'Class')) ?></strong></td>
                                            <td>
                                                <?= !empty($booking['class_date']) ? e(date('M d, Y', strtotime((string) $booking['class_date']))) : '—' ?>
                                                <br>
                                                <small><?= e(substr((string) ($booking['start_time'] ?? ''), 0, 5)) ?> - <?= e(substr((string) ($booking['end_time'] ?? ''), 0, 5)) ?></small>
                                            </td>
                                            <td>
                                                <span class="badge <?= ($booking['payment_status'] ?? '') === 'paid' ? 'approved' : 'pending' ?>">
                                                    <?= ucfirst(e((string) ($booking['payment_status'] ?? 'pending'))) ?>
                                                </span>
                                            </td>
                                            <td><strong>₱<?= number_format((float) ($booking['amount'] ?? 0), 2) ?></strong></td>
                                            <td>
                                                <?php if (($booking['payment_status'] ?? '') === 'pending' && (float) ($booking['amount'] ?? 0) > 0): ?>
                                                    <a href="payments.php?booking=<?= e((string) $booking['booking_id']) ?>" class="btn btn-primary" style="padding: 8px 12px; font-size: 13px;">Pay</a>
                                                    <?php 
                                                    $classDateTime = ($booking['class_date'] ?? '') . ' ' . ($booking['start_time'] ?? '');
                                                    $isFutureClass = !empty($booking['class_date']) && strtotime($classDateTime) > time();
                                                    ?>
                                                    <?php if ($isFutureClass): ?>
                                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Cancel this booking?')">
                                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                            <input type="hidden" name="action" value="cancel_booking">
                                                            <input type="hidden" name="booking_id" value="<?= e((string) $booking['booking_id']) ?>">
                                                            <button type="submit" class="btn btn-secondary" style="padding: 8px 12px; font-size: 13px;">Cancel</button>
                                                        </form>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="badge approved">Confirmed</span>
                                                    <?php 
                                                    $classDateTime = ($booking['class_date'] ?? '') . ' ' . ($booking['start_time'] ?? '');
                                                    $isFutureClass = !empty($booking['class_date']) && strtotime($classDateTime) > time();
                                                    ?>
                                                    <?php if ($isFutureClass): ?>
                                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Cancel this booking?')">
                                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                            <input type="hidden" name="action" value="cancel_booking">
                                                            <input type="hidden" name="booking_id" value="<?= e((string) $booking['booking_id']) ?>">
                                                            <button type="submit" class="btn btn-secondary" style="padding: 8px 12px; font-size: 13px;">Cancel</button>
                                                        </form>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- My Class Schedule Requests Section -->
                <section class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>My Class Schedule Requests</h2>
                    </div>

                    <?php if (!$myRequests): ?>
                        <p class="muted">You have not submitted any class schedule requests yet.</p>
                    <?php else: ?>
                        <div class="payment-table-wrap">
                            <table class="payment-table">
                                <thead>
                                    <tr>
                                        <th>Class Name</th>
                                        <th>Date & Time</th>
                                        <th>Status</th>
                                        <th>Capacity</th>
                                        <th>Fee</th>
                                        <th>Requested</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($myRequests as $request): ?>
                                        <tr>
                                            <td><strong><?= e((string) ($request['class_name'] ?? 'Class Request')) ?></strong></td>
                                            <td>
                                                <?= !empty($request['class_date']) ? e(date('M d, Y', strtotime((string) $request['class_date']))) : '—' ?>
                                                <br>
                                                <small><?= e(substr((string) ($request['start_time'] ?? ''), 0, 5)) ?> - <?= e(substr((string) ($request['end_time'] ?? ''), 0, 5)) ?></small>
                                            </td>
                                            <td>
                                                <span class="badge <?= 
                                                    ($request['status'] ?? '') === 'approved' ? 'approved' : 
                                                    (($request['status'] ?? '') === 'rejected' ? 'rejected' : 'pending') 
                                                ?>">
                                                    <?= ucfirst(e((string) ($request['status'] ?? 'pending'))) ?>
                                                </span>
                                            </td>
                                            <td><?= e((string) ($request['capacity'] ?? 10)) ?> people</td>
                                            <td><strong>₱<?= number_format((float) ($request['class_fee'] ?? 0), 2) ?></strong></td>
                                            <td><?= !empty($request['requested_at']) ? e(date('M d', strtotime((string) $request['requested_at']))) : '—' ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>

</body>

</html>





