<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../functions.php';

require_admin();

$pdo = db();
$user = current_user();

function back_to_page(array $params = []): never
{
    $url = url_for('admin/class_schedule.php');
    if ($params) {
        $url .= '?' . http_build_query($params);
    }
    header('Location: ' . $url);
    exit;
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

function is_valid_date(string $date): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function derive_day_from_date(string $date): string
{
    if (!is_valid_date($date)) {
        return 'Monday';
    }
    return (new DateTime($date))->format('l');
}

function calculate_end_date(string $classDate, int $durationValue, string $durationUnit): string
{
    if (!is_valid_date($classDate)) {
        $classDate = date('Y-m-d');
    }

    $durationValue = max(1, $durationValue);
    $durationUnit = in_array($durationUnit, ['day', 'week', 'month'], true) ? $durationUnit : 'week';

    $dt = new DateTime($classDate);

    if ($durationUnit === 'day') {
        $daysToAdd = $durationValue - 1;
        if ($daysToAdd > 0) {
            $dt->modify('+' . $daysToAdd . ' day');
        }
    } elseif ($durationUnit === 'week') {
        $daysToAdd = ($durationValue * 7) - 1;
        if ($daysToAdd > 0) {
            $dt->modify('+' . $daysToAdd . ' day');
        }
    } else {
        $dt->modify('+' . $durationValue . ' month');
        $dt->modify('-1 day');
    }

    return $dt->format('Y-m-d');
}

if (!table_exists($pdo, 'class_schedules')) {
    $pdo->exec("
        CREATE TABLE class_schedules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            class_name VARCHAR(150) NOT NULL,
            trainer_name VARCHAR(150) NOT NULL,
            class_date DATE NOT NULL,
            schedule_day ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            duration_value INT NOT NULL DEFAULT 1,
            duration_unit ENUM('day','week','month') NOT NULL DEFAULT 'week',
            end_date DATE NOT NULL,
            room_name VARCHAR(100) DEFAULT NULL,
            capacity INT NOT NULL DEFAULT 10,
            level ENUM('All Levels','Beginner','Intermediate','Advanced') NOT NULL DEFAULT 'All Levels',
            status ENUM('active','draft','inactive') NOT NULL DEFAULT 'active',
            description TEXT DEFAULT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
}

if (!column_exists($pdo, 'class_schedules', 'class_date')) {
    $pdo->exec("ALTER TABLE class_schedules ADD COLUMN class_date DATE NULL AFTER trainer_name");
}
if (!column_exists($pdo, 'class_schedules', 'duration_value')) {
    $pdo->exec("ALTER TABLE class_schedules ADD COLUMN duration_value INT NOT NULL DEFAULT 1 AFTER end_time");
}
if (!column_exists($pdo, 'class_schedules', 'duration_unit')) {
    $pdo->exec("ALTER TABLE class_schedules ADD COLUMN duration_unit ENUM('day','week','month') NOT NULL DEFAULT 'week' AFTER duration_value");
}
if (!column_exists($pdo, 'class_schedules', 'end_date')) {
    $pdo->exec("ALTER TABLE class_schedules ADD COLUMN end_date DATE NULL AFTER duration_unit");
}
if (!column_exists($pdo, 'class_schedules', 'class_fee')) {
    $pdo->exec("ALTER TABLE class_schedules ADD COLUMN class_fee DECIMAL(10,2) DEFAULT 0.00 AFTER level");
}

$pdo->exec("
    UPDATE class_schedules
    SET class_date = COALESCE(class_date, DATE(created_at), CURDATE())
    WHERE class_date IS NULL
");

$pdo->exec("
    UPDATE class_schedules
    SET schedule_day = DAYNAME(class_date)
    WHERE class_date IS NOT NULL
");

$pdo->exec("
    UPDATE class_schedules
    SET end_date = COALESCE(
        end_date,
        CASE
            WHEN duration_unit = 'day' THEN DATE_ADD(class_date, INTERVAL GREATEST(duration_value - 1, 0) DAY)
            WHEN duration_unit = 'week' THEN DATE_ADD(class_date, INTERVAL GREATEST((duration_value * 7) - 1, 0) DAY)
            WHEN duration_unit = 'month' THEN DATE_SUB(DATE_ADD(class_date, INTERVAL duration_value MONTH), INTERVAL 1 DAY)
            ELSE class_date
        END
    )
    WHERE class_date IS NOT NULL
");

$hasBookingsTable = table_exists($pdo, 'class_bookings');

$errors = [];
$form = [
    'id' => 0,
    'class_name' => '',
    'trainer_name' => '',
    'class_date' => date('Y-m-d'),
    'schedule_day' => derive_day_from_date(date('Y-m-d')),
    'start_time' => '08:00',
    'end_time' => '09:00',
    'duration_value' => 1,
    'duration_unit' => 'week',
    'end_date' => calculate_end_date(date('Y-m-d'), 1, 'week'),
    'room_name' => '',
    'capacity' => 10,
    'level' => 'All Levels',
    'class_fee' => 0.00,
    'status' => 'active',
    'description' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string) ($_POST['action'] ?? '');

    // Handle class schedule request approval/rejection
    if ($action === 'approve_request' || $action === 'reject_request') {
        $requestId = (int) ($_POST['request_id'] ?? 0);
        $adminNotes = trim((string) ($_POST['admin_notes'] ?? ''));
        
        if ($requestId > 0) {
            $newStatus = $action === 'approve_request' ? 'approved' : 'rejected';
            $adminId = (int) ($user['id'] ?? 0);
            
            try {
                // Update the request status
                $stmt = $pdo->prepare("
                    UPDATE class_schedule_requests 
                    SET status = ?, admin_notes = ?, reviewed_at = NOW(), reviewed_by = ?
                    WHERE id = ?
                ");
                $stmt->execute([$newStatus, $adminNotes, $adminId, $requestId]);
                
                // If approved, optionally create the actual class schedule
                if ($action === 'approve_request') {
                    $createSchedule = isset($_POST['create_schedule']) && $_POST['create_schedule'] === '1';
                    
                    if ($createSchedule) {
                        // Get the request details
                        $stmt = $pdo->prepare("SELECT * FROM class_schedule_requests WHERE id = ?");
                        $stmt->execute([$requestId]);
                        $request = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($request) {
                            // Create the actual class schedule
                            $stmt = $pdo->prepare("
                                INSERT INTO class_schedules (
                                    class_name, trainer_name, class_date, schedule_day,
                                    start_time, end_time, duration_value, duration_unit, end_date,
                                    room_name, capacity, level, class_fee, status, description, created_by
                                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)
                            ");
                            
                            $classFee = (float) ($_POST['class_fee'] ?? 0.00);
                            
                            $stmt->execute([
                                $request['class_name'],
                                trim((string) ($_POST['assigned_trainer'] ?? $request['trainer_name'] ?? '')),
                                $request['class_date'],
                                $request['schedule_day'] ?: derive_day_from_date($request['class_date']),
                                $request['start_time'],
                                $request['end_time'],
                                $request['duration_value'],
                                $request['duration_unit'],
                                $request['end_date'] ?: calculate_end_date($request['class_date'], $request['duration_value'], $request['duration_unit']),
                                $request['room_name'],
                                $request['capacity'],
                                $request['level'],
                                $classFee,
                                $request['description'],
                                $adminId
                            ]);
                        }
                    }
                }
                
                $message = $action === 'approve_request' ? 'Request approved successfully!' : 'Request rejected successfully!';
                set_flash('success', $message);
                
            } catch (Exception $e) {
                set_flash('error', 'Error processing request: ' . $e->getMessage());
            }
        }
        
        back_to_page();
    }

    if ($action === 'save') {
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);

        $classDate = trim((string) ($_POST['class_date'] ?? date('Y-m-d')));
        $scheduleDay = derive_day_from_date($classDate);
        $durationValue = max(1, (int) ($_POST['duration_value'] ?? 1));
        $durationUnit = trim((string) ($_POST['duration_unit'] ?? 'week'));
        $endDate = calculate_end_date($classDate, $durationValue, $durationUnit);

        $form = [
            'id' => $scheduleId,
            'class_name' => trim((string) ($_POST['class_name'] ?? '')),
            'trainer_name' => trim((string) ($_POST['trainer_name'] ?? '')),
            'class_date' => $classDate,
            'schedule_day' => $scheduleDay,
            'start_time' => trim((string) ($_POST['start_time'] ?? '08:00')),
            'end_time' => trim((string) ($_POST['end_time'] ?? '09:00')),
            'duration_value' => $durationValue,
            'duration_unit' => $durationUnit,
            'end_date' => $endDate,
            'room_name' => trim((string) ($_POST['room_name'] ?? '')),
            'capacity' => (int) ($_POST['capacity'] ?? 0),
            'level' => trim((string) ($_POST['level'] ?? 'All Levels')),
            'class_fee' => (float) ($_POST['class_fee'] ?? 0.00),
            'status' => trim((string) ($_POST['status'] ?? 'active')),
            'description' => trim((string) ($_POST['description'] ?? '')),
        ];

        $allowedLevels = ['All Levels', 'Beginner', 'Intermediate', 'Advanced'];
        $allowedStatus = ['active', 'draft', 'inactive'];
        $allowedDurationUnits = ['day', 'week', 'month'];

        if ($form['class_name'] === '') {
            $errors[] = 'Class name is required.';
        }

        if ($form['trainer_name'] === '') {
            $errors[] = 'Trainer name is required.';
        }

        if (!is_valid_date($form['class_date'])) {
            $errors[] = 'Please select a valid class date.';
        }

        if (!in_array($form['level'], $allowedLevels, true)) {
            $errors[] = 'Invalid class level selected.';
        }

        if (!in_array($form['status'], $allowedStatus, true)) {
            $errors[] = 'Invalid status selected.';
        }

        if (!in_array($form['duration_unit'], $allowedDurationUnits, true)) {
            $errors[] = 'Invalid duration unit selected.';
        }

        if ($form['duration_value'] < 1 || $form['duration_value'] > 60) {
            $errors[] = 'Duration value must be between 1 and 60.';
        }

        if ($form['start_time'] === '' || $form['end_time'] === '') {
            $errors[] = 'Start time and end time are required.';
        }

        if ($form['start_time'] >= $form['end_time']) {
            $errors[] = 'End time must be later than start time.';
        }

        if ($form['capacity'] < 1 || $form['capacity'] > 500) {
            $errors[] = 'Capacity must be between 1 and 500.';
        }

        if (!$errors) {
            if ($scheduleId > 0) {
                $stmt = $pdo->prepare("
                    UPDATE class_schedules
                    SET class_name = :class_name,
                        trainer_name = :trainer_name,
                        class_date = :class_date,
                        schedule_day = :schedule_day,
                        start_time = :start_time,
                        end_time = :end_time,
                        duration_value = :duration_value,
                        duration_unit = :duration_unit,
                        end_date = :end_date,
                        room_name = :room_name,
                        capacity = :capacity,
                        level = :level,
                        class_fee = :class_fee,
                        status = :status,
                        description = :description
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':class_name' => $form['class_name'],
                    ':trainer_name' => $form['trainer_name'],
                    ':class_date' => $form['class_date'],
                    ':schedule_day' => $form['schedule_day'],
                    ':start_time' => $form['start_time'],
                    ':end_time' => $form['end_time'],
                    ':duration_value' => $form['duration_value'],
                    ':duration_unit' => $form['duration_unit'],
                    ':end_date' => $form['end_date'],
                    ':room_name' => $form['room_name'] !== '' ? $form['room_name'] : null,
                    ':capacity' => $form['capacity'],
                    ':level' => $form['level'],
                    ':class_fee' => $form['class_fee'],
                    ':status' => $form['status'],
                    ':description' => $form['description'] !== '' ? $form['description'] : null,
                    ':id' => $scheduleId,
                ]);

                set_flash('success', 'Class schedule updated successfully.');
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO class_schedules
                    (
                        class_name,
                        trainer_name,
                        class_date,
                        schedule_day,
                        start_time,
                        end_time,
                        duration_value,
                        duration_unit,
                        end_date,
                        room_name,
                        capacity,
                        level,
                        class_fee,
                        status,
                        description,
                        created_by
                    )
                    VALUES
                    (
                        :class_name,
                        :trainer_name,
                        :class_date,
                        :schedule_day,
                        :start_time,
                        :end_time,
                        :duration_value,
                        :duration_unit,
                        :end_date,
                        :room_name,
                        :capacity,
                        :level,
                        :class_fee,
                        :status,
                        :description,
                        :created_by
                    )
                ");
                $stmt->execute([
                    ':class_name' => $form['class_name'],
                    ':trainer_name' => $form['trainer_name'],
                    ':class_date' => $form['class_date'],
                    ':schedule_day' => $form['schedule_day'],
                    ':start_time' => $form['start_time'],
                    ':end_time' => $form['end_time'],
                    ':duration_value' => $form['duration_value'],
                    ':duration_unit' => $form['duration_unit'],
                    ':end_date' => $form['end_date'],
                    ':room_name' => $form['room_name'] !== '' ? $form['room_name'] : null,
                    ':capacity' => $form['capacity'],
                    ':level' => $form['level'],
                    ':class_fee' => $form['class_fee'],
                    ':status' => $form['status'],
                    ':description' => $form['description'] !== '' ? $form['description'] : null,
                    ':created_by' => (int) ($user['id'] ?? 0),
                ]);

                set_flash('success', 'Class schedule added successfully.');
            }

            back_to_page();
        }
    }

    if ($action === 'delete') {
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);

        if ($scheduleId > 0) {
            $stmt = $pdo->prepare("DELETE FROM class_schedules WHERE id = :id");
            $stmt->execute([':id' => $scheduleId]);
            set_flash('success', 'Class schedule deleted successfully.');
        }

        back_to_page();
    }

    if ($action === 'set_status') {
        $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
        $newStatus = trim((string) ($_POST['new_status'] ?? ''));

        if ($scheduleId > 0 && in_array($newStatus, ['active', 'draft', 'inactive'], true)) {
            $stmt = $pdo->prepare("
                UPDATE class_schedules
                SET status = :status
                WHERE id = :id
            ");
            $stmt->execute([
                ':status' => $newStatus,
                ':id' => $scheduleId,
            ]);
            set_flash('success', 'Class status updated.');
        }

        back_to_page();
    }
}

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];

    if ($editId > 0) {
        $stmt = $pdo->prepare("SELECT * FROM class_schedules WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $editId]);
        $editItem = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($editItem) {
            $classDate = !empty($editItem['class_date']) ? (string) $editItem['class_date'] : date('Y-m-d');
            $durationValue = isset($editItem['duration_value']) ? (int) $editItem['duration_value'] : 1;
            $durationUnit = !empty($editItem['duration_unit']) ? (string) $editItem['duration_unit'] : 'week';
            $endDate = !empty($editItem['end_date'])
                ? (string) $editItem['end_date']
                : calculate_end_date($classDate, $durationValue, $durationUnit);

            $form = [
                'id' => (int) $editItem['id'],
                'class_name' => (string) $editItem['class_name'],
                'trainer_name' => (string) $editItem['trainer_name'],
                'class_date' => $classDate,
                'schedule_day' => !empty($editItem['schedule_day']) ? (string) $editItem['schedule_day'] : derive_day_from_date($classDate),
                'start_time' => substr((string) $editItem['start_time'], 0, 5),
                'end_time' => substr((string) $editItem['end_time'], 0, 5),
                'duration_value' => $durationValue,
                'duration_unit' => $durationUnit,
                'end_date' => $endDate,
                'room_name' => (string) ($editItem['room_name'] ?? ''),
                'capacity' => (int) $editItem['capacity'],
                'level' => (string) $editItem['level'],
                'class_fee' => (float) ($editItem['class_fee'] ?? 0.00),
                'status' => (string) $editItem['status'],
                'description' => (string) ($editItem['description'] ?? ''),
            ];
        }
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$filterDay = trim((string) ($_GET['day'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));

$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(cs.class_name LIKE :q OR cs.trainer_name LIKE :q OR cs.room_name LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

if ($filterDay !== '' && in_array($filterDay, ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], true)) {
    $where[] = "cs.schedule_day = :day";
    $params[':day'] = $filterDay;
}

if ($filterStatus !== '' && in_array($filterStatus, ['active', 'draft', 'inactive'], true)) {
    $where[] = "cs.status = :status";
    $params[':status'] = $filterStatus;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_count,
        SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) AS inactive_count
    FROM class_schedules
");
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [
    'total' => 0,
    'active_count' => 0,
    'draft_count' => 0,
    'inactive_count' => 0,
];

$creatorField = null;
if (table_exists($pdo, 'users')) {
    if (column_exists($pdo, 'users', 'full_name')) {
        $creatorField = 'u.full_name';
    } elseif (column_exists($pdo, 'users', 'name')) {
        $creatorField = 'u.name';
    } elseif (column_exists($pdo, 'users', 'username')) {
        $creatorField = 'u.username';
    } elseif (column_exists($pdo, 'users', 'email')) {
        $creatorField = 'u.email';
    }
}

$bookingsJoin = $hasBookingsTable ? "
    LEFT JOIN (
        SELECT schedule_id, COUNT(*) AS booked_count
        FROM class_bookings
        WHERE booking_status = 'active'
        GROUP BY schedule_id
    ) cb ON cb.schedule_id = cs.id
" : "";

$bookingsSelect = $hasBookingsTable
    ? "COALESCE(cb.booked_count, 0) AS booked_count,"
    : "0 AS booked_count,";

if ($creatorField !== null) {
    $sql = "
        SELECT
            cs.*,
            {$bookingsSelect}
            {$creatorField} AS creator_name
        FROM class_schedules cs
        {$bookingsJoin}
        LEFT JOIN users u ON u.id = cs.created_by
        {$whereSql}
        ORDER BY cs.class_date ASC, cs.start_time ASC, cs.id DESC
    ";
} else {
    $sql = "
        SELECT
            cs.*,
            {$bookingsSelect}
            CONCAT('Admin #', cs.created_by) AS creator_name
        FROM class_schedules cs
        {$bookingsJoin}
        {$whereSql}
        ORDER BY cs.class_date ASC, cs.start_time ASC, cs.id DESC
    ";
}

$schedulesStmt = $pdo->prepare($sql);
$schedulesStmt->execute($params);
$schedules = $schedulesStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch class schedule requests
$requests = [];
$requestsStats = ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];

if (table_exists($pdo, 'class_schedule_requests')) {
    // Get requests statistics
    $requestsStatsStmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS rejected
        FROM class_schedule_requests
    ");
    $requestsStats = $requestsStatsStmt->fetch(PDO::FETCH_ASSOC) ?: $requestsStats;

    // Get all requests with user information
    $requestsStmt = $pdo->prepare("
        SELECT 
            csr.*,
            u.full_name AS user_name,
            u.email AS user_email,
            reviewer.full_name AS reviewer_name
        FROM class_schedule_requests csr
        LEFT JOIN users u ON u.id = csr.user_id
        LEFT JOIN users reviewer ON reviewer.id = csr.reviewed_by
        ORDER BY 
            CASE WHEN csr.status = 'pending' THEN 0 ELSE 1 END,
            csr.requested_at DESC
    ");
    $requestsStmt->execute();
    $requests = $requestsStmt->fetchAll(PDO::FETCH_ASSOC);
}

$success = get_flash('success');
$adminName = trim((string) ($user['full_name'] ?? $user['name'] ?? 'Admin'));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Schedule - GymFitness</title>
    <link rel="stylesheet" href="<?= e(url_for('assets/style.css')) ?>?v=<?= time() ?>">
    <link rel="stylesheet" href="<?= e(url_for('assets/admin-white-theme.css')) ?>?v=<?= time() ?>">
    <script src="<?= e(url_for('assets/session-timeout.js')) ?>?v=<?= time() ?>"></script>
    <style>
        /* CRITICAL INLINE STYLES - BYPASS CSS CACHE */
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
        
        .dashboard-main .admin-panels-grid {
            grid-template-columns: 1fr !important;
            gap: 30px !important;
        }
        
        .dashboard-main .form-grid {
            display: grid !important;
            grid-template-columns: 1fr !important;
            gap: 12px !important;
        }
        
        .dashboard-main .form-grid .auth-row {
            display: grid !important;
            grid-template-columns: 1fr 1fr !important;
            gap: 12px 16px !important;
        }
        
        .dashboard-main .form-grid .auth-field {
            margin-bottom: 0 !important;
        }
        
        .dashboard-main .form-grid .auth-field label {
            font-size: 13px !important;
            font-weight: 600 !important;
            margin-bottom: 2px !important;
            display: block !important;
        }
        
        .dashboard-main .form-grid .auth-field input,
        .dashboard-main .form-grid .auth-field select,
        .dashboard-main .form-grid .auth-field textarea {
            padding: 8px 12px !important;
            font-size: 14px !important;
            border-radius: 6px !important;
            min-height: 38px !important;
            width: 100% !important;
        }
        
        .dashboard-main .form-grid .inline-actions {
            margin-top: 16px !important;
            padding-top: 16px !important;
            border-top: 1px solid rgba(148, 163, 184, 0.2) !important;
            display: flex !important;
            gap: 12px !important;
            justify-content: flex-start !important;
        }
        
        .dashboard-main .form-grid .inline-actions .btn {
            padding: 12px 20px !important;
            font-size: 14px !important;
            min-height: 44px !important;
        }
        
        /* Filter section styling */
        .dashboard-main .admin-panels-grid .admin-panel:last-child .form-grid {
            grid-template-columns: 1fr !important;
            gap: 16px !important;
        }
        
        .dashboard-main .admin-panels-grid .admin-panel:last-child .auth-field {
            grid-column: 1 !important;
        }
        
        .dashboard-main .admin-panels-grid .admin-panel:last-child .inline-actions {
            display: flex !important;
            flex-direction: column !important;
            gap: 12px !important;
        }
        
        .dashboard-main .admin-panels-grid .admin-panel:last-child .inline-actions .btn {
            width: 100% !important;
        }
        
        .dashboard-main .payment-table {
            font-size: 14px !important;
        }
        
        .dashboard-main .payment-table th {
            padding: 15px 18px !important;
            font-size: 12px !important;
        }
        
        .dashboard-main .payment-table td {
            padding: 15px 18px !important;
            font-size: 14px !important;
        }
        
        .dashboard-main .admin-stats-grid {
            display: grid !important;
            grid-template-columns: repeat(4, 1fr) !important;
            gap: 20px !important;
            margin-bottom: 30px !important;
        }
        
        /* Responsive - stack on smaller screens */
        @media (max-width: 768px) {
            .dashboard-main .admin-stats-grid {
                grid-template-columns: repeat(2, 1fr) !important;
            }
        }
        
        @media (max-width: 480px) {
            .dashboard-main .admin-stats-grid {
                grid-template-columns: 1fr !important;
            }
            .dashboard-main .auth-row {
                grid-template-columns: 1fr !important;
            }
        }
    </style>
</head>

<body>
    <div class="dashboard-shell">
        <!-- Modern Admin Sidebar -->
        <aside class="dashboard-sidebar modern-sidebar admin-sidebar">
            <div class="admin-sidebar-header">
                <div class="admin-logo">
                    <div>
                        <h2>GymFitness</h2>
                        <p>Admin Panel</p>
                    </div>
                </div>
            </div>

            <nav class="admin-sidebar-nav">
                <div class="admin-nav-section">
                    <div class="admin-nav-label">MAIN</div>
                    <div class="admin-nav-menu">
                        <a href="<?= e(url_for('admin/admin_dashboard.php')) ?>" class="admin-nav-item">
                            📊 Dashboard
                        </a>
                        <a href="<?= e(url_for('admin/reports.php')) ?>" class="admin-nav-item">
                            📈 Analytics
                        </a>
                    </div>
                </div>

                <div class="admin-nav-section">
                    <div class="admin-nav-label">MANAGEMENT</div>
                    <div class="admin-nav-menu">
                        <a href="<?= e(url_for('admin/manage_users.php')) ?>" class="admin-nav-item">
                            👥 Users
                        </a>
                        <a href="<?= e(url_for('admin/membership_plans.php')) ?>" class="admin-nav-item">
                            💳 Membership Plans
                        </a>
                        <a href="<?= e(url_for('admin/workout_plans.php')) ?>" class="admin-nav-item">
                            💪 Workout Plans
                        </a>
                        <a href="<?= e(url_for('admin/class_schedule.php')) ?>" class="admin-nav-item active">
                            📅 Class Schedule
                        </a>
                    </div>
                </div>

                <div class="admin-nav-section">
                    <div class="admin-nav-label">OPERATIONS</div>
                    <div class="admin-nav-menu">
                        <a href="<?= e(url_for('admin/progress.php')) ?>" class="admin-nav-item">
                            📊 Progress Tracking
                        </a>
                        <a href="<?= e(url_for('admin/payments.php')) ?>" class="admin-nav-item">
                            💰 Payments
                        </a>
                        <a href="<?= e(url_for('admin/gym_tips.php')) ?>" class="admin-nav-item">
                            💡 Gym Tips
                        </a>
                    </div>
                </div>

                <div class="admin-nav-section">
                    <div class="admin-nav-label">ACCOUNT</div>
                    <div class="admin-nav-menu">
                        <a href="<?= e(url_for('logout.php')) ?>" class="admin-nav-item">
                            🚪 Logout
                        </a>
                    </div>
                </div>
            </nav>
        </aside>

        <!-- Admin Main -->
        <main class="dashboard-main">
            <div class="admin-content">
            <section class="admin-hero-panel">

                <div>
                    <span class="eyebrow">Class Schedule Management</span>
                    <h1>Manage Class Schedules</h1>
                    <p class="muted">
                        Create class schedules with a fixed class date and duration like 1 day, 1 week, or 1 month.
                    </p>

                    <div class="inline-actions" style="margin-top:18px;">
                        <a href="<?= e(url_for('admin/admin_dashboard.php')) ?>" class="btn btn-secondary">Back to
                            Dashboard</a>
                        <?php if ($form['id'] === 0): ?>
                            <button type="button" onclick="toggleAddClassPanel()" class="btn btn-primary" id="addClassBtn">
                                ➕ Add Class
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="admin-hero-card">
                    <span>Admin User</span>
                    <strong><?= e($adminName) ?></strong>
                    <small>Manage yoga, cardio, strength, HIIT, dance fitness, and other gym classes.</small>
                </div>
            </section>

            <?php if ($success): ?>
                <div class="alert alert-success"><?= e($success) ?></div>
            <?php endif; ?>

            <?php if ($errors): ?>
                <div class="alert alert-error">
                    <ul style="margin:0; padding-left:18px;">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <section class="admin-stats-grid">
                <div class="admin-stat-tile">
                    <span>Total Classes</span>
                    <strong><?= (int) $stats['total'] ?></strong>
                    <small>All class schedules in the system</small>
                </div>

                <div class="admin-stat-tile">
                    <span>Active Classes</span>
                    <strong><?= (int) $stats['active_count'] ?></strong>
                    <small>Classes available for members</small>
                </div>

                <div class="admin-stat-tile">
                    <span>Draft Classes</span>
                    <strong><?= (int) $stats['draft_count'] ?></strong>
                    <small>Classes still being prepared</small>
                </div>

                <div class="admin-stat-tile">
                    <span>Inactive Classes</span>
                    <strong><?= (int) $stats['inactive_count'] ?></strong>
                    <small>Archived or paused classes</small>
                </div>
            </section>

            <section class="admin-panels-grid" style="margin-bottom:20px;" id="addClassPanel" style="<?= $form['id'] === 0 ? 'display: none;' : '' ?>">
                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2><?= $form['id'] > 0 ? 'Edit Class Schedule' : 'Add Class Schedule' ?></h2>
                        <?php if ($form['id'] === 0): ?>
                            <button type="button" onclick="toggleAddClassPanel()" class="btn btn-secondary" style="padding: 8px 16px !important; font-size: 13px !important;">
                                ✕ Close
                            </button>
                        <?php endif; ?>
                    </div>

                    <form method="POST" class="form-grid">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="schedule_id" value="<?= (int) $form['id'] ?>">

                        <div class="auth-field">
                            <label for="class_name">Class Name</label>
                            <input type="text" id="class_name" name="class_name" value="<?= e($form['class_name']) ?>"
                                placeholder="Example: Morning Yoga" required>
                        </div>

                        <div class="auth-field">
                            <label for="trainer_name">Trainer Name</label>
                            <input type="text" id="trainer_name" name="trainer_name"
                                value="<?= e($form['trainer_name']) ?>" placeholder="Example: Coach Maria" required>
                        </div>

                        <div class="auth-row">
                            <div class="auth-field">
                                <label for="class_date">Set Date</label>
                                <input type="date" id="class_date" name="class_date"
                                    value="<?= e($form['class_date']) ?>" required>
                            </div>

                            <div class="auth-field">
                                <label for="schedule_day_preview">Day</label>
                                <input type="text" id="schedule_day_preview" value="<?= e($form['schedule_day']) ?>"
                                    readonly>
                            </div>
                        </div>

                        <div class="auth-row">
                            <div class="auth-field">
                                <label for="start_time">Start Time</label>
                                <input type="time" id="start_time" name="start_time"
                                    value="<?= e($form['start_time']) ?>" required>
                            </div>

                            <div class="auth-field">
                                <label for="end_time">End Time</label>
                                <input type="time" id="end_time" name="end_time" value="<?= e($form['end_time']) ?>"
                                    required>
                            </div>
                        </div>

                        <div class="auth-row">
                            <div class="auth-field">
                                <label for="duration_value">Duration Value</label>
                                <input type="number" id="duration_value" name="duration_value" min="1" max="60"
                                    value="<?= (int) $form['duration_value'] ?>" required>
                            </div>

                            <div class="auth-field">
                                <label for="duration_unit">Duration Unit</label>
                                <select id="duration_unit" name="duration_unit">
                                    <option value="day" <?= $form['duration_unit'] === 'day' ? 'selected' : '' ?>>Day(s)
                                    </option>
                                    <option value="week" <?= $form['duration_unit'] === 'week' ? 'selected' : '' ?>>Week(s)
                                    </option>
                                    <option value="month" <?= $form['duration_unit'] === 'month' ? 'selected' : '' ?>>
                                        Month(s)</option>
                                </select>
                            </div>
                        </div>

                        <div class="auth-field">
                            <label for="end_date_preview">End Date</label>
                            <input type="date" id="end_date_preview" value="<?= e($form['end_date']) ?>" readonly>
                        </div>

                        <div class="auth-row">
                            <div class="auth-field">
                                <label for="room_name">Room / Area</label>
                                <input type="text" id="room_name" name="room_name" value="<?= e($form['room_name']) ?>"
                                    placeholder="Example: Studio A">
                            </div>

                            <div class="auth-field">
                                <label for="capacity">Capacity</label>
                                <input type="number" id="capacity" name="capacity" min="1" max="500"
                                    value="<?= (int) $form['capacity'] ?>" required>
                            </div>
                        </div>

                        <div class="auth-row">
                            <div class="auth-field">
                                <label for="class_fee">Class Fee (₱)</label>
                                <input type="number" id="class_fee" name="class_fee" min="0" step="0.01"
                                    value="<?= number_format((float) ($form['class_fee'] ?? 0), 2, '.', '') ?>" placeholder="0.00">
                            </div>

                            <div class="auth-field">
                                <label for="level">Level</label>
                                <select id="level" name="level">
                                    <?php foreach (['All Levels', 'Beginner', 'Intermediate', 'Advanced'] as $level): ?>
                                        <option value="<?= e($level) ?>" <?= $form['level'] === $level ? 'selected' : '' ?>>
                                            <?= e($level) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="auth-row">
                            <div class="auth-field">
                                <label for="status">Status</label>
                                <select id="status" name="status">
                                    <option value="active" <?= $form['status'] === 'active' ? 'selected' : '' ?>>Active
                                    </option>
                                    <option value="draft" <?= $form['status'] === 'draft' ? 'selected' : '' ?>>Draft
                                    </option>
                                    <option value="inactive" <?= $form['status'] === 'inactive' ? 'selected' : '' ?>>
                                        Inactive</option>
                                </select>
                            </div>
                        </div>

                        <div class="auth-field">
                            <label for="description">Description</label>
                            <textarea id="description" name="description"
                                placeholder="Add class details, training focus, reminders, or notes..."><?= e($form['description']) ?></textarea>
                        </div>

                        <div class="inline-actions">
                            <button type="submit" class="btn btn-primary">
                                <?= $form['id'] > 0 ? 'Update Schedule' : 'Save Schedule' ?>
                            </button>

                            <?php if ($form['id'] > 0): ?>
                                <a href="<?= e(url_for('admin/class_schedule.php')) ?>" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Filter Schedules</h2>
                    </div>

                    <form method="GET" class="form-grid">
                        <div class="auth-field">
                            <label for="q">Search</label>
                            <input type="text" id="q" name="q" value="<?= e($q) ?>"
                                placeholder="Search class, trainer, room">
                        </div>

                        <div class="auth-row">
                            <div class="auth-field">
                                <label for="day">Day</label>
                                <select id="day" name="day">
                                    <option value="">All Days</option>
                                    <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day): ?>
                                        <option value="<?= e($day) ?>" <?= $filterDay === $day ? 'selected' : '' ?>>
                                            <?= e($day) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="auth-field">
                                <label for="filter_status">Status</label>
                                <select id="filter_status" name="status">
                                    <option value="">All Status</option>
                                    <option value="active" <?= $filterStatus === 'active' ? 'selected' : '' ?>>Active
                                    </option>
                                    <option value="draft" <?= $filterStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                                    <option value="inactive" <?= $filterStatus === 'inactive' ? 'selected' : '' ?>>Inactive
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="inline-actions">
                            <button type="submit" class="btn btn-primary">Apply Filter</button>
                            <a href="<?= e(url_for('admin/class_schedule.php')) ?>" class="btn btn-secondary">Reset</a>
                        </div>
                    </form>
                </div>
            </section>

            <!-- Class Schedule Requests Section -->
            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>Class Schedule Requests</h2>
                    <div style="display: flex; gap: 15px; font-size: 12px; color: #666;">
                        <span style="background: rgba(0,0,0,0.05); padding: 4px 8px; border-radius: 4px;">Pending: <?= (int) $requestsStats['pending'] ?></span>
                        <span style="background: rgba(0,0,0,0.05); padding: 4px 8px; border-radius: 4px;">Total: <?= (int) $requestsStats['total'] ?></span>
                    </div>
                </div>

                <?php if (!$requests): ?>
                    <div class="empty-state">No class schedule requests found.</div>
                <?php else: ?>
                    <div class="payment-table-wrap">
                        <table class="payment-table">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Class Name</th>
                                    <th>Date & Time</th>
                                    <th>Details</th>
                                    <th>Status</th>
                                    <th>Requested</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($requests as $request): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($request['user_name'] ?? 'Unknown User') ?></strong><br>
                                            <small><?= e($request['user_email'] ?? '') ?></small>
                                        </td>
                                        <td>
                                            <strong><?= e($request['class_name']) ?></strong><br>
                                            <small><?= e($request['level'] ?? 'All Levels') ?></small>
                                        </td>
                                        <td>
                                            <strong><?= e(date('M d, Y', strtotime($request['class_date']))) ?></strong><br>
                                            <small><?= e(substr($request['start_time'], 0, 5)) ?> - <?= e(substr($request['end_time'], 0, 5)) ?></small>
                                        </td>
                                        <td>
                                            <small>
                                                <?php if (!empty($request['room_name'])): ?>
                                                    Room: <?= e($request['room_name']) ?><br>
                                                <?php endif; ?>
                                                Capacity: <?= e($request['capacity']) ?><br>
                                                Duration: <?= e($request['duration_value']) ?> <?= e($request['duration_unit']) ?>(s)<br>
                                                Fee: ₱<?= number_format((float) $request['class_fee'], 2) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <span style="padding: 4px 8px; border-radius: 12px; font-size: 11px; font-weight: bold; text-transform: uppercase; 
                                                  background: <?= $request['status'] === 'approved' ? 'rgba(34, 197, 94, 0.2)' : ($request['status'] === 'rejected' ? 'rgba(239, 68, 68, 0.2)' : 'rgba(245, 158, 11, 0.2)') ?>; 
                                                  color: <?= $request['status'] === 'approved' ? '#22c55e' : ($request['status'] === 'rejected' ? '#ef4444' : '#f59e0b') ?>;">
                                                <?= ucfirst(e($request['status'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <small><?= e(date('M d, Y', strtotime($request['requested_at']))) ?></small>
                                        </td>
                                        <td>
                                            <?php if ($request['status'] === 'pending'): ?>
                                                <div class="inline-actions">
                                                    <button type="button" class="btn btn-sm btn-success" 
                                                            onclick="showRequestModal(<?= (int) $request['id'] ?>, 'approve', <?= htmlspecialchars(json_encode($request), ENT_QUOTES) ?>)">
                                                        Approve
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-danger" 
                                                            onclick="showRequestModal(<?= (int) $request['id'] ?>, 'reject', <?= htmlspecialchars(json_encode($request), ENT_QUOTES) ?>)">
                                                        Reject
                                                    </button>
                                                </div>
                                            <?php else: ?>
                                                <small>
                                                    <?php if (!empty($request['reviewer_name'])): ?>
                                                        By: <?= e($request['reviewer_name']) ?><br>
                                                    <?php endif; ?>
                                                    <?php if (!empty($request['reviewed_at'])): ?>
                                                        <?= e(date('M d, Y', strtotime($request['reviewed_at']))) ?>
                                                    <?php endif; ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php if (!empty($request['description'])): ?>
                                        <tr>
                                            <td colspan="7" style="background: rgba(0,0,0,0.05); padding: 10px;">
                                                <strong>Description:</strong> <?= nl2br(e($request['description'])) ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php if (!empty($request['admin_notes'])): ?>
                                        <tr>
                                            <td colspan="7" style="background: rgba(0,100,200,0.05); padding: 10px;">
                                                <strong>Admin Notes:</strong> <?= nl2br(e($request['admin_notes'])) ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>All Class Schedules</h2>
                </div>

                <?php if (!$schedules): ?>
                    <div class="empty-state">No class schedules found.</div>
                <?php else: ?>
                    <div class="payment-table-wrap">
                        <table class="payment-table">
                            <thead>
                                <tr>
                                    <th>Class</th>
                                    <th>Trainer</th>
                                    <th>Date</th>
                                    <th>Day</th>
                                    <th>Time</th>
                                    <th>Duration</th>
                                    <th>End Date</th>
                                    <th>Room</th>
                                    <th>Level</th>
                                    <th>Booked / Capacity</th>
                                    <th>Status</th>
                                    <th>Created By</th>
                                    <th>Manage</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($schedules as $item): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($item['class_name']) ?></strong><br>
                                            <span
                                                class="muted"><?= e(mb_strimwidth((string) ($item['description'] ?? ''), 0, 60, '...')) ?></span>
                                        </td>
                                        <td><?= e($item['trainer_name']) ?></td>
                                        <td><?= e(!empty($item['class_date']) ? date('M d, Y', strtotime((string) $item['class_date'])) : '—') ?>
                                        </td>
                                        <td><?= e($item['schedule_day']) ?></td>
                                        <td><?= e(substr((string) $item['start_time'], 0, 5)) ?> -
                                            <?= e(substr((string) $item['end_time'], 0, 5)) ?></td>
                                        <td><?= (int) ($item['duration_value'] ?? 1) ?>
                                            <?= e((string) ($item['duration_unit'] ?? 'week')) ?>(s)</td>
                                        <td><?= e(!empty($item['end_date']) ? date('M d, Y', strtotime((string) $item['end_date'])) : '—') ?>
                                        </td>
                                        <td><?= e((string) ($item['room_name'] ?: '—')) ?></td>
                                        <td><?= e($item['level']) ?></td>
                                        <td><?= (int) $item['booked_count'] ?> / <?= (int) $item['capacity'] ?></td>
                                        <td>
                                            <span class="badge <?= e((string) $item['status']) ?>">
                                                <?= ucfirst(e((string) $item['status'])) ?>
                                            </span>
                                        </td>
                                        <td><?= e($item['creator_name'] ?? ('Admin #' . (int) $item['created_by'])) ?></td>
                                        <td>
                                            <div class="inline-actions">
                                                <a href="<?= e(url_for('admin/class_schedule.php')) . '?edit=' . (int) $item['id'] ?>"
                                                    class="btn btn-secondary">Edit</a>

                                                <?php if ($item['status'] !== 'active'): ?>
                                                    <form method="POST">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="set_status">
                                                        <input type="hidden" name="schedule_id" value="<?= (int) $item['id'] ?>">
                                                        <input type="hidden" name="new_status" value="active">
                                                        <button type="submit" class="btn btn-secondary">Activate</button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if ($item['status'] !== 'draft'): ?>
                                                    <form method="POST">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="set_status">
                                                        <input type="hidden" name="schedule_id" value="<?= (int) $item['id'] ?>">
                                                        <input type="hidden" name="new_status" value="draft">
                                                        <button type="submit" class="btn btn-secondary">Draft</button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if ($item['status'] !== 'inactive'): ?>
                                                    <form method="POST">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="set_status">
                                                        <input type="hidden" name="schedule_id" value="<?= (int) $item['id'] ?>">
                                                        <input type="hidden" name="new_status" value="inactive">
                                                        <button type="submit" class="btn btn-secondary">Inactive</button>
                                                    </form>
                                                <?php endif; ?>

                                                <form method="POST" onsubmit="return confirm('Delete this class schedule?');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="schedule_id" value="<?= (int) $item['id'] ?>">
                                                    <button type="submit" class="btn btn-secondary">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            </div><!-- /.admin-content -->
        </main>
    </div>

    <script>
        (function () {
            const classDate = document.getElementById('class_date');
            const dayPreview = document.getElementById('schedule_day_preview');
            const durationValue = document.getElementById('duration_value');
            const durationUnit = document.getElementById('duration_unit');
            const endDatePreview = document.getElementById('end_date_preview');

            function formatDate(date) {
                const year = date.getFullYear();
                const month = String(date.getMonth() + 1).padStart(2, '0');
                const day = String(date.getDate()).padStart(2, '0');
                return `${year}-${month}-${day}`;
            }

            function getDayName(dateString) {
                const date = new Date(dateString + 'T00:00:00');
                if (Number.isNaN(date.getTime())) return '';
                return date.toLocaleDateString('en-US', { weekday: 'long' });
            }

            function updatePreview() {
                if (!classDate.value) return;

                const date = new Date(classDate.value + 'T00:00:00');
                if (Number.isNaN(date.getTime())) return;

                if (dayPreview) {
                    dayPreview.value = getDayName(classDate.value);
                }

                const value = Math.max(1, parseInt(durationValue.value || '1', 10));
                const unit = durationUnit.value || 'week';
                const endDate = new Date(classDate.value + 'T00:00:00');

                if (unit === 'day') {
                    endDate.setDate(endDate.getDate() + (value - 1));
                } else if (unit === 'week') {
                    endDate.setDate(endDate.getDate() + ((value * 7) - 1));
                } else {
                    endDate.setMonth(endDate.getMonth() + value);
                    endDate.setDate(endDate.getDate() - 1);
                }

                if (endDatePreview) {
                    endDatePreview.value = formatDate(endDate);
                }
            }

            if (classDate) classDate.addEventListener('change', updatePreview);
            if (durationValue) durationValue.addEventListener('input', updatePreview);
            if (durationUnit) durationUnit.addEventListener('change', updatePreview);

            updatePreview();
        })();
    </script>

    <!-- Request Approval/Rejection Modal -->
    <div id="requestModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000;">
        <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: #ffffff !important; padding: 30px; border-radius: 10px; max-width: 600px; width: 90%; color: #1a1a1a !important; box-shadow: 0 10px 25px rgba(0,0,0,0.3);">
            <h3 id="modalTitle" style="color: #1a1a1a !important; margin-bottom: 20px; font-weight: bold;">Approve Request</h3>
            <form method="POST" id="requestForm">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" id="modalAction" value="">
                <input type="hidden" name="request_id" id="modalRequestId" value="">
                
                <div id="requestDetails" style="background: #f8f9fa !important; padding: 15px; border-radius: 5px; margin: 15px 0; color: #1a1a1a !important; border: 1px solid #dee2e6;"></div>
                
                <div id="approveOptions" style="display: none; margin: 15px 0;">
                    <label style="display: block; margin-bottom: 10px; color: #1a1a1a !important; font-weight: bold;">
                        <input type="checkbox" name="create_schedule" value="1" checked style="margin-right: 8px;"> 
                        Create actual class schedule after approval
                    </label>
                    <div style="margin-top: 10px;">
                        <label style="display: block; margin-bottom: 5px; color: #1a1a1a !important; font-weight: bold;">Assign Trainer:</label>
                        <input type="text" name="assigned_trainer" placeholder="Enter trainer name" 
                               style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; color: #1a1a1a !important; background: #ffffff !important;">
                    </div>
                    <div style="margin-top: 10px;">
                        <label style="display: block; margin-bottom: 5px; color: #1a1a1a !important; font-weight: bold;">Class Fee (₱):</label>
                        <input type="number" name="class_fee" placeholder="0.00" min="0" step="0.01" 
                               style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; color: #1a1a1a !important; background: #ffffff !important;">
                    </div>
                </div>
                
                <div style="margin: 15px 0;">
                    <label style="display: block; margin-bottom: 5px; color: #1a1a1a !important; font-weight: bold;">Admin Notes:</label>
                    <textarea name="admin_notes" rows="3" placeholder="Add notes for the user..." 
                              style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; color: #1a1a1a !important; background: #ffffff !important;"></textarea>
                </div>
                
                <div style="text-align: right; margin-top: 20px;">
                    <button type="button" onclick="closeRequestModal()" class="btn btn-secondary" style="margin-right: 10px; background: #6c757d !important; color: #ffffff !important; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">Cancel</button>
                    <button type="submit" id="modalSubmitBtn" class="btn btn-primary" style="background: #007bff !important; color: #ffffff !important; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">Approve</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function showRequestModal(requestId, action, requestData) {
            const modal = document.getElementById('requestModal');
            const title = document.getElementById('modalTitle');
            const actionInput = document.getElementById('modalAction');
            const requestIdInput = document.getElementById('modalRequestId');
            const details = document.getElementById('requestDetails');
            const approveOptions = document.getElementById('approveOptions');
            const submitBtn = document.getElementById('modalSubmitBtn');
            
            // Set form data
            actionInput.value = action + '_request';
            requestIdInput.value = requestId;
            
            // Set title and button
            if (action === 'approve') {
                title.textContent = 'Approve Class Schedule Request';
                submitBtn.textContent = 'Approve Request';
                submitBtn.className = 'btn btn-success';
                approveOptions.style.display = 'block';
            } else {
                title.textContent = 'Reject Class Schedule Request';
                submitBtn.textContent = 'Reject Request';
                submitBtn.className = 'btn btn-danger';
                approveOptions.style.display = 'none';
            }
            
            // Show request details
            details.innerHTML = `
                <h4 style="color: #1a1a1a !important; margin-bottom: 15px;">${requestData.class_name}</h4>
                <p style="color: #1a1a1a !important; margin: 8px 0;"><strong>Date:</strong> ${new Date(requestData.class_date).toLocaleDateString()}</p>
                <p style="color: #1a1a1a !important; margin: 8px 0;"><strong>Time:</strong> ${requestData.start_time.substring(0,5)} - ${requestData.end_time.substring(0,5)}</p>
                <p style="color: #1a1a1a !important; margin: 8px 0;"><strong>Duration:</strong> ${requestData.duration_value} ${requestData.duration_unit}(s)</p>
                <p style="color: #1a1a1a !important; margin: 8px 0;"><strong>Capacity:</strong> ${requestData.capacity} people</p>
                <p style="color: #1a1a1a !important; margin: 8px 0;"><strong>Level:</strong> ${requestData.level}</p>
                <p style="color: #1a1a1a !important; margin: 8px 0;"><strong>Room:</strong> ${requestData.room_name || 'Not specified'}</p>
                <p style="color: #1a1a1a !important; margin: 8px 0;"><strong>Fee:</strong> ₱${parseFloat(requestData.class_fee).toFixed(2)}</p>
                ${requestData.description ? `<p style="color: #1a1a1a !important; margin: 8px 0;"><strong>Description:</strong> ${requestData.description}</p>` : ''}
            `;
            
            modal.style.display = 'block';
        }
        
        function closeRequestModal() {
            document.getElementById('requestModal').style.display = 'none';
        }
        
        // Close modal when clicking outside
        document.getElementById('requestModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeRequestModal();
            }
        });

        // Toggle Add Class Form
        function toggleAddClassPanel() {
            const panel = document.getElementById('addClassPanel');
            const btn = document.getElementById('addClassBtn');
            
            if (panel.style.display === 'none') {
                panel.style.display = 'block';
                if (btn) {
                    btn.textContent = '➖ Hide Form';
                }
                // Scroll to the form
                panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                panel.style.display = 'none';
                if (btn) {
                    btn.textContent = '➕ Add Class';
                }
            }
        }
    </script>
</body>

</html>
