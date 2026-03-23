<?php
require_once __DIR__ . '/../functions.php';
require_user_role();

$user = current_user();
$pdo = db();
$currentPage = 'progress';

function pr_table_exists(PDO $pdo, string $table): bool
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

function pr_column_exists(PDO $pdo, string $table, string $column): bool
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

// Ensure attendance table exists
if (!pr_table_exists($pdo, 'attendance')) {
    $pdo->exec("
        CREATE TABLE attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            booking_id INT DEFAULT NULL,
            schedule_id INT DEFAULT NULL,
            check_in_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            check_out_time TIMESTAMP NULL,
            status ENUM('present','absent','late') DEFAULT 'present',
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (booking_id) REFERENCES class_bookings(id) ON DELETE SET NULL,
            FOREIGN KEY (schedule_id) REFERENCES class_schedules(id) ON DELETE SET NULL
        )
    ");
}

$userId = (int) ($user['id'] ?? 0);

// Handle QR code check-in
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $action = (string) ($_POST['action'] ?? '');
    
    if ($action === 'checkin') {
        $bookingId = (int) ($_POST['booking_id'] ?? 0);
        
        if ($bookingId > 0) {
            // Verify booking belongs to user
            $stmt = $pdo->prepare("
                SELECT cb.*, cs.class_name, cs.class_date, cs.start_time, cs.end_time
                FROM class_bookings cb
                JOIN class_schedules cs ON cs.id = cb.schedule_id
                WHERE cb.id = ? AND cb.user_id = ? AND cb.booking_status = 'active'
            ");
            $stmt->execute([$bookingId, $userId]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($booking) {
                // Check if already checked in
                $stmt = $pdo->prepare("
                    SELECT id FROM attendance 
                    WHERE user_id = ? AND booking_id = ? 
                    ORDER BY created_at DESC LIMIT 1
                ");
                $stmt->execute([$userId, $bookingId]);
                $existingAttendance = $stmt->fetchColumn();
                
                if (!$existingAttendance) {
                    // Create attendance record
                    $stmt = $pdo->prepare("
                        INSERT INTO attendance (user_id, booking_id, schedule_id, status)
                        VALUES (?, ?, ?, 'present')
                    ");
                    $stmt->execute([$userId, $bookingId, $booking['schedule_id']]);
                    
                    set_flash('success', 'Successfully checked in to ' . $booking['class_name'] . '!');
                } else {
                    set_flash('error', 'You have already checked in to this class.');
                }
            } else {
                set_flash('error', 'Invalid booking or class not found.');
            }
        }
        
        header('Location: ' . url_for('user/progress.php'));
        exit;
    }
}

// Get user's booked classes (upcoming and past)
$upcomingClasses = [];
$pastClasses = [];
$totalAttendance = 0;
$thisMonthAttendance = 0;

if (pr_table_exists($pdo, 'class_bookings') && pr_table_exists($pdo, 'class_schedules')) {
    // Upcoming classes
    $stmt = $pdo->prepare("
        SELECT 
            cb.*,
            cs.class_name,
            cs.trainer_name,
            cs.class_date,
            cs.start_time,
            cs.end_time,
            cs.room_name,
            cs.class_fee,
            a.id as attendance_id,
            a.check_in_time,
            a.status as attendance_status
        FROM class_bookings cb
        JOIN class_schedules cs ON cs.id = cb.schedule_id
        LEFT JOIN attendance a ON a.booking_id = cb.id
        WHERE cb.user_id = ? 
          AND cb.booking_status = 'active'
          AND cs.class_date >= CURDATE()
        ORDER BY cs.class_date ASC, cs.start_time ASC
        LIMIT 10
    ");
    $stmt->execute([$userId]);
    $upcomingClasses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Past classes with attendance
    $stmt = $pdo->prepare("
        SELECT 
            cb.*,
            cs.class_name,
            cs.trainer_name,
            cs.class_date,
            cs.start_time,
            cs.end_time,
            cs.room_name,
            a.id as attendance_id,
            a.check_in_time,
            a.check_out_time,
            a.status as attendance_status
        FROM class_bookings cb
        JOIN class_schedules cs ON cs.id = cb.schedule_id
        LEFT JOIN attendance a ON a.booking_id = cb.id
        WHERE cb.user_id = ? 
          AND cb.booking_status = 'active'
          AND cs.class_date < CURDATE()
        ORDER BY cs.class_date DESC, cs.start_time DESC
        LIMIT 20
    ");
    $stmt->execute([$userId]);
    $pastClasses = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get attendance statistics
if (pr_table_exists($pdo, 'attendance')) {
    // Total attendance
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE user_id = ?");
    $stmt->execute([$userId]);
    $totalAttendance = (int) $stmt->fetchColumn();
    
    // This month attendance
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM attendance 
        WHERE user_id = ? 
          AND MONTH(check_in_time) = MONTH(CURDATE()) 
          AND YEAR(check_in_time) = YEAR(CURDATE())
    ");
    $stmt->execute([$userId]);
    $thisMonthAttendance = (int) $stmt->fetchColumn();
}

// Get weekly attendance data (last 4 weeks) - FIXED to show booked classes
$weeklyAttendance = [];
if (pr_table_exists($pdo, 'class_bookings') && pr_table_exists($pdo, 'class_schedules')) {
    for ($i = 3; $i >= 0; $i--) {
        $weekStart = date('Y-m-d', strtotime("-$i weeks monday"));
        $weekEnd = date('Y-m-d', strtotime("-$i weeks sunday"));
        
        // Get all booked classes for this week
        $stmt = $pdo->prepare("
            SELECT 
                cs.class_date,
                cb.id as booking_id,
                a.id as attendance_id,
                a.check_in_time
            FROM class_bookings cb
            JOIN class_schedules cs ON cs.id = cb.schedule_id
            LEFT JOIN attendance a ON a.booking_id = cb.id
            WHERE cb.user_id = ? 
              AND cb.booking_status = 'active'
              AND cs.class_date BETWEEN ? AND ?
            ORDER BY cs.class_date ASC
        ");
        $stmt->execute([$userId, $weekStart, $weekEnd]);
        $weekData = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $weeklyAttendance[] = [
            'start' => $weekStart,
            'end' => $weekEnd,
            'data' => $weekData
        ];
    }
}

// Get pending payments count
$pendingPayments = 0;
if (pr_table_exists($pdo, 'payments')) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM payments 
        WHERE user_id = ? AND status = 'pending'
    ");
    $stmt->execute([$userId]);
    $pendingPayments = (int) $stmt->fetchColumn();
}

$success = get_flash('success');
$error = get_flash('error');

$stylePath = __DIR__ . '/../assets/style.css';
$styleVersion = file_exists($stylePath) ? filemtime($stylePath) : time();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Progress & Attendance | <?= e(APP_NAME) ?></title>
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
            <div class="dashboard-main" style="margin-left: 0; padding: 40px 36px;">
                <?php if ($success): ?>
                    <div class="alert alert-success"><?= e($success) ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>

                <section class="admin-hero-panel" style="margin-bottom: 40px;">
                    <div>
                        <span class="eyebrow">CLASS PROGRESS & ATTENDANCE</span>
                        <h1>Track Your Fitness Journey</h1>
                        <p class="muted">Monitor your class attendance, view your schedule, and track your progress over time.</p>
                    </div>
                </section>

                <!-- Progress Stats with Visual Indicators -->
                <section style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
                    <div class="admin-stat-tile" style="background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%) !important; color: white !important; border: none !important;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important;">Total Classes Booked</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-top: 8px;"><?= count($upcomingClasses) + count($pastClasses) ?></strong>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">📚</span>
                        </div>
                    </div>

                    <div class="admin-stat-tile" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important; color: white !important; border: none !important;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important;">Total Attendance</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-top: 8px;"><?= e((string) $totalAttendance) ?></strong>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">✅</span>
                        </div>
                    </div>

                    <div class="admin-stat-tile" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important; color: white !important; border: none !important;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important;">This Month</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-top: 8px;"><?= e((string) $thisMonthAttendance) ?></strong>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">📅</span>
                        </div>
                    </div>

                    <div class="admin-stat-tile" style="background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%) !important; color: white !important; border: none !important;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important;">Attendance Rate</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-top: 8px;">
                                    <?php 
                                    $totalBooked = count($pastClasses);
                                    $rate = $totalBooked > 0 ? round(($totalAttendance / $totalBooked) * 100) : 0;
                                    echo $rate;
                                    ?>%
                                </strong>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">📊</span>
                        </div>
                    </div>
                </section>

                <section class="admin-panel" style="margin-bottom: 30px;">
                    <div class="admin-panel-head">
                        <h2>My Weekly Schedule</h2>
                    </div>

                        <?php
                        // Create a weekly schedule grid
                        $weekDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                        $timeSlots = [];
                        $scheduleGrid = [];
                        
                        // Initialize grid
                        foreach ($weekDays as $day) {
                            $scheduleGrid[$day] = [];
                        }
                        
                        // Populate grid with user's classes
                        foreach (array_merge($upcomingClasses, $pastClasses) as $class) {
                            if (!empty($class['class_date'])) {
                                $dayOfWeek = date('l', strtotime($class['class_date']));
                                $startTime = substr($class['start_time'], 0, 5);
                                $endTime = substr($class['end_time'], 0, 5);
                                $timeSlot = $startTime . ' - ' . $endTime;
                                
                                if (!in_array($timeSlot, $timeSlots)) {
                                    $timeSlots[] = $timeSlot;
                                }
                                
                                $scheduleGrid[$dayOfWeek][] = [
                                    'class' => $class,
                                    'time_slot' => $timeSlot,
                                    'start_time' => $startTime
                                ];
                            }
                        }
                        
                        // Sort time slots
                        sort($timeSlots);
                        
                        // Sort classes within each day by time
                        foreach ($scheduleGrid as $day => $classes) {
                            usort($scheduleGrid[$day], function($a, $b) {
                                return strcmp($a['start_time'], $b['start_time']);
                            });
                        }
                        ?>

                        <?php if (empty($timeSlots)): ?>
                            <p class="muted">No classes scheduled yet. <a href="class_schedule.php" style="color: #22c55e;">Book your first class</a> to see your schedule!</p>
                        <?php else: ?>
                            <div class="payment-table-wrap">
                                <table class="payment-table">
                                    <thead>
                                        <tr>
                                            <th>Time Slot</th>
                                            <?php foreach ($weekDays as $day): ?>
                                                <th style="text-align: center;"><?= $day ?></th>
                                            <?php endforeach; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($timeSlots as $timeSlot): ?>
                                            <tr>
                                                <td><strong><?= e($timeSlot) ?></strong></td>
                                                <?php foreach ($weekDays as $day): ?>
                                                    <td style="text-align: center;">
                                                        <?php
                                                        $dayClasses = array_filter($scheduleGrid[$day], function($item) use ($timeSlot) {
                                                            return $item['time_slot'] === $timeSlot;
                                                        });
                                                        ?>
                                                        <?php if (empty($dayClasses)): ?>
                                                            <span style="color: #9db0c3; font-size: 13px;">—</span>
                                                        <?php endif; ?>
                                                        <?php foreach ($dayClasses as $item): ?>
                                                            <?php 
                                                            $class = $item['class'];
                                                            $isPast = strtotime($class['class_date']) < strtotime('today');
                                                            $isToday = date('Y-m-d') === $class['class_date'];
                                                            $hasAttended = !empty($class['attendance_id']);
                                                            ?>
                                                            <div style="background: <?= $isPast ? ($hasAttended ? 'rgba(34, 197, 94, 0.15)' : 'rgba(107, 114, 128, 0.15)') : ($isToday ? 'rgba(245, 158, 11, 0.15)' : 'rgba(6, 182, 212, 0.15)') ?>; padding: 8px; border-radius: 8px; margin: 4px 0; font-size: 12px;">
                                                                <strong><?= e(substr($class['class_name'], 0, 15)) ?></strong>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </td>
                                                <?php endforeach; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                </section>

                <!-- Weekly Attendance Calendar -->
                <section class="admin-panel" style="margin-bottom: 30px;">
                    <div class="admin-panel-head">
                        <h2>📅 Weekly Attendance Tracker</h2>
                    </div>
                    <div class="admin-panel-content">
                        <p style="color: #6b7280 !important; font-size: 13px !important; margin: 0 0 20px 0;">Track your gym attendance over the past 4 weeks</p>
                        
                        <div style="display: grid; gap: 20px;">
                            <?php foreach ($weeklyAttendance as $week): ?>
                                <?php
                                $weekLabel = date('M d', strtotime($week['start'])) . ' - ' . date('M d', strtotime($week['end']));
                                
                                // Count attended and total classes
                                $attendedCount = 0;
                                $totalClasses = count($week['data']);
                                $classesByDate = [];
                                
                                foreach ($week['data'] as $class) {
                                    $date = $class['class_date'];
                                    if (!isset($classesByDate[$date])) {
                                        $classesByDate[$date] = [
                                            'has_class' => true,
                                            'attended' => false
                                        ];
                                    }
                                    if (!empty($class['attendance_id'])) {
                                        $classesByDate[$date]['attended'] = true;
                                        $attendedCount++;
                                    }
                                }
                                ?>
                                <div style="background: #ffffff; border: 2px solid #e5e7eb; border-radius: 12px; padding: 20px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                                        <h3 style="color: #000000 !important; font-size: 14px !important; font-weight: 700 !important; margin: 0;">
                                            <?= e($weekLabel) ?>
                                        </h3>
                                        <span style="background: linear-gradient(135deg, #3b82f6, #8b5cf6); color: white !important; padding: 4px 12px; border-radius: 12px; font-size: 11px !important; font-weight: 600 !important;">
                                            <?= $attendedCount ?> / <?= $totalClasses ?> attended
                                        </span>
                                    </div>
                                    
                                    <div style="display: grid; grid-template-columns: repeat(7, 1fr); gap: 8px;">
                                        <?php
                                        $currentDate = strtotime($week['start']);
                                        $endDate = strtotime($week['end']);
                                        
                                        while ($currentDate <= $endDate) {
                                            $dateStr = date('Y-m-d', $currentDate);
                                            $dayName = date('D', $currentDate);
                                            $dayNum = date('j', $currentDate);
                                            $isToday = $dateStr === date('Y-m-d');
                                            $isFuture = $currentDate > strtotime('today');
                                            
                                            $hasClass = isset($classesByDate[$dateStr]) && $classesByDate[$dateStr]['has_class'];
                                            $attended = isset($classesByDate[$dateStr]) && $classesByDate[$dateStr]['attended'];
                                            
                                            // Determine colors based on class status
                                            if ($isFuture) {
                                                if ($hasClass) {
                                                    // Future class scheduled
                                                    $bgColor = '#dbeafe !important';
                                                    $borderColor = '#3b82f6 !important';
                                                    $textColor = '#1e40af';
                                                    $icon = '📅';
                                                } else {
                                                    // Future, no class
                                                    $bgColor = '#f9fafb !important';
                                                    $borderColor = '#e5e7eb !important';
                                                    $textColor = '#d1d5db';
                                                    $icon = '';
                                                }
                                            } elseif ($isToday) {
                                                if ($hasClass) {
                                                    if ($attended) {
                                                        // Today, attended
                                                        $bgColor = '#10b981 !important';
                                                        $borderColor = '#10b981 !important';
                                                        $textColor = 'white';
                                                        $icon = '✓';
                                                    } else {
                                                        // Today, not yet attended
                                                        $bgColor = '#f59e0b !important';
                                                        $borderColor = '#f59e0b !important';
                                                        $textColor = 'white';
                                                        $icon = '⏰';
                                                    }
                                                } else {
                                                    // Today, no class
                                                    $bgColor = '#f59e0b !important';
                                                    $borderColor = '#f59e0b !important';
                                                    $textColor = 'white';
                                                    $icon = '';
                                                }
                                            } else {
                                                // Past date
                                                if ($hasClass) {
                                                    if ($attended) {
                                                        // Had class, attended
                                                        $bgColor = '#10b981 !important';
                                                        $borderColor = '#10b981 !important';
                                                        $textColor = 'white';
                                                        $icon = '✓';
                                                    } else {
                                                        // Had class, missed
                                                        $bgColor = '#ef4444 !important';
                                                        $borderColor = '#ef4444 !important';
                                                        $textColor = 'white';
                                                        $icon = '✗';
                                                    }
                                                } else {
                                                    // No class scheduled
                                                    $bgColor = '#ffffff !important';
                                                    $borderColor = '#e5e7eb !important';
                                                    $textColor = '#6b7280';
                                                    $icon = '';
                                                }
                                            }
                                            ?>
                                            <div style="background: <?= $bgColor ?>; border: 2px solid <?= $borderColor ?>; border-radius: 8px; padding: 12px 8px; text-align: center; position: relative; min-height: 70px;">
                                                <div style="color: <?= $textColor ?> !important; font-size: 10px !important; font-weight: 600 !important; text-transform: uppercase; margin-bottom: 4px;">
                                                    <?= e($dayName) ?>
                                                </div>
                                                <div style="color: <?= $textColor ?> !important; font-size: 16px !important; font-weight: 700 !important;">
                                                    <?= e((string) $dayNum) ?>
                                                </div>
                                                <?php if ($icon): ?>
                                                    <div style="position: absolute; top: 4px; right: 4px; font-size: 12px; color: <?= $textColor ?> !important;"><?= $icon ?></div>
                                                <?php endif; ?>
                                            </div>
                                            <?php
                                            $currentDate = strtotime('+1 day', $currentDate);
                                        }
                                        ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div style="display: flex; gap: 20px; margin-top: 20px; padding: 16px; background: #f9fafb; border-radius: 8px; flex-wrap: wrap; justify-content: center;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div style="width: 24px; height: 24px; background: #10b981 !important; border-radius: 4px; display: flex; align-items: center; justify-content: center; color: white !important; font-size: 12px; font-weight: bold;">✓</div>
                                <span style="color: #000000 !important; font-size: 13px !important; font-weight: 600 !important;">Green = Attended</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div style="width: 24px; height: 24px; background: #ef4444 !important; border-radius: 4px; display: flex; align-items: center; justify-content: center; color: white !important; font-size: 12px; font-weight: bold;">✗</div>
                                <span style="color: #000000 !important; font-size: 13px !important; font-weight: 600 !important;">Red = Missed Class</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div style="width: 24px; height: 24px; background: #f59e0b !important; border-radius: 4px; display: flex; align-items: center; justify-content: center; color: white !important; font-size: 12px; font-weight: bold;">⏰</div>
                                <span style="color: #000000 !important; font-size: 13px !important; font-weight: 600 !important;">Orange = Today</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div style="width: 24px; height: 24px; background: #dbeafe !important; border: 2px solid #3b82f6; border-radius: 4px; display: flex; align-items: center; justify-content: center; font-size: 12px;">📅</div>
                                <span style="color: #000000 !important; font-size: 13px !important; font-weight: 600 !important;">Blue = Upcoming Class</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div style="width: 24px; height: 24px; background: #ffffff !important; border: 2px solid #e5e7eb; border-radius: 4px;"></div>
                                <span style="color: #000000 !important; font-size: 13px !important; font-weight: 600 !important;">White = No Class</span>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="admin-panel" style="margin-bottom: 30px;">
                    <div class="admin-panel-head">
                        <h2>📚 My Classes & Attendance</h2>
                    </div>
                    <div class="admin-panel-content">
                        <?php if (empty($upcomingClasses) && empty($pastClasses)): ?>
                            <div style="text-align: center; padding: 40px; color: #6b7280;">
                                <span style="font-size: 64px; display: block; margin-bottom: 16px;">📅</span>
                                <p style="font-size: 14px; margin: 0 0 16px 0;">No classes scheduled yet. Start booking classes to track your attendance!</p>
                                <a href="class_schedule.php" class="btn btn-primary" style="padding: 10px 20px; font-size: 13px;">Book a Class</a>
                            </div>
                        <?php else: ?>
                            <!-- Upcoming Classes -->
                            <?php if (!empty($upcomingClasses)): ?>
                                <div style="margin-bottom: 32px;">
                                    <h3 style="color: #000000 !important; font-size: 16px !important; font-weight: 700 !important; margin: 0 0 16px 0; padding-bottom: 8px; border-bottom: 2px solid #3b82f6;">
                                        🎯 Upcoming Classes
                                    </h3>
                                    <div style="display: grid; gap: 12px;">
                                        <?php foreach ($upcomingClasses as $class): ?>
                                            <?php 
                                            $isToday = date('Y-m-d') === $class['class_date'];
                                            $dayOfWeek = date('l', strtotime($class['class_date']));
                                            $monthDay = date('M d', strtotime($class['class_date']));
                                            $startTime = date('g:i A', strtotime($class['start_time']));
                                            $endTime = date('g:i A', strtotime($class['end_time']));
                                            ?>
                                            <div style="display: grid; grid-template-columns: 140px 1fr auto; gap: 16px; padding: 16px; background: <?= $isToday ? 'linear-gradient(135deg, rgba(59, 130, 246, 0.05), rgba(139, 92, 246, 0.05))' : '#ffffff' ?>; border: 2px solid <?= $isToday ? '#3b82f6' : '#e5e7eb' ?>; border-radius: 12px; align-items: center; transition: all 0.2s ease;" onmouseover="this.style.boxShadow='0 4px 12px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
                                                
                                                <!-- Date/Time Column -->
                                                <div style="text-align: center; padding: 16px; background: <?= $isToday ? '#3b82f6' : '#ffffff' ?> !important; border: 2px solid <?= $isToday ? '#3b82f6' : '#d1d5db' ?> !important; border-radius: 10px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                                                    <div style="color: <?= $isToday ? '#ffffff' : '#000000' ?> !important; font-size: 12px !important; font-weight: 700 !important; text-transform: uppercase; margin-bottom: 6px; letter-spacing: 0.5px;"><?= e($dayOfWeek) ?></div>
                                                    <div style="color: <?= $isToday ? '#ffffff' : '#000000' ?> !important; font-size: 20px !important; font-weight: 800 !important; margin-bottom: 10px; line-height: 1;"><?= e($monthDay) ?></div>
                                                    <div style="color: <?= $isToday ? '#ffffff' : '#000000' ?> !important; font-size: 13px !important; font-weight: 700 !important; margin-bottom: 2px;"><?= e($startTime) ?></div>
                                                    <div style="color: <?= $isToday ? 'rgba(255,255,255,0.8)' : '#6b7280' ?> !important; font-size: 11px !important; margin-bottom: 2px;">to</div>
                                                    <div style="color: <?= $isToday ? '#ffffff' : '#000000' ?> !important; font-size: 13px !important; font-weight: 700 !important;"><?= e($endTime) ?></div>
                                                </div>

                                                <!-- Class Details Column -->
                                                <div>
                                                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                                                        <h4 style="color: #000000 !important; font-size: 16px !important; font-weight: 700 !important; margin: 0;"><?= e($class['class_name']) ?></h4>
                                                        <?php if ($isToday): ?>
                                                            <span style="background: linear-gradient(135deg, #3b82f6, #8b5cf6); color: white !important; padding: 4px 10px; border-radius: 12px; font-size: 10px !important; font-weight: 600 !important; text-transform: uppercase;">
                                                                Today
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div style="display: flex; gap: 16px; flex-wrap: wrap;">
                                                        <div style="display: flex; align-items: center; gap: 6px;">
                                                            <span style="font-size: 14px;">👤</span>
                                                            <span style="color: #6b7280 !important; font-size: 12px !important;"><?= e($class['trainer_name']) ?></span>
                                                        </div>
                                                        <div style="display: flex; align-items: center; gap: 6px;">
                                                            <span style="font-size: 14px;">📍</span>
                                                            <span style="color: #6b7280 !important; font-size: 12px !important;"><?= e($class['room_name']) ?></span>
                                                        </div>
                                                        <?php if (!empty($class['class_fee'])): ?>
                                                        <div style="display: flex; align-items: center; gap: 6px;">
                                                            <span style="font-size: 14px;">💰</span>
                                                            <span style="color: #6b7280 !important; font-size: 12px !important;">₱<?= e(number_format($class['class_fee'], 2)) ?></span>
                                                        </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>

                                                <!-- Action Column -->
                                                <div style="text-align: right;">
                                                    <?php if (!$class['attendance_id']): ?>
                                                        <form method="POST" style="display: inline;">
                                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                            <input type="hidden" name="action" value="checkin">
                                                            <input type="hidden" name="booking_id" value="<?= (int) $class['id'] ?>">
                                                            <button type="submit" class="btn btn-primary" style="padding: 10px 20px; font-size: 13px; white-space: nowrap; display: flex; align-items: center; gap: 8px;">
                                                                <span>✅</span> Check In
                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <div style="background: rgba(16, 185, 129, 0.1); color: #10b981 !important; padding: 10px 20px; border-radius: 8px; font-size: 12px !important; font-weight: 600 !important; display: inline-flex; align-items: center; gap: 6px;">
                                                            <span>✅</span> Checked In
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Past Classes with Attendance -->
                            <?php if (!empty($pastClasses)): ?>
                                <div>
                                    <h3 style="color: #000000 !important; font-size: 16px !important; font-weight: 700 !important; margin: 0 0 16px 0; padding-bottom: 8px; border-bottom: 2px solid #6b7280;">
                                        📋 Attendance History
                                    </h3>
                                    <div style="display: grid; gap: 12px;">
                                        <?php foreach (array_slice($pastClasses, 0, 10) as $class): ?>
                                            <?php 
                                            $hasAttended = !empty($class['attendance_id']);
                                            $statusColor = $hasAttended ? '#10b981' : '#ef4444';
                                            $statusBg = $hasAttended ? 'rgba(16, 185, 129, 0.1)' : 'rgba(239, 68, 68, 0.1)';
                                            $statusText = $hasAttended ? 'Present' : 'Absent';
                                            $statusIcon = $hasAttended ? '✅' : '❌';
                                            $dayOfWeek = date('l', strtotime($class['class_date']));
                                            $monthDay = date('M d', strtotime($class['class_date']));
                                            $startTime = date('g:i A', strtotime($class['start_time']));
                                            $endTime = date('g:i A', strtotime($class['end_time']));
                                            ?>
                                            <div style="display: grid; grid-template-columns: 140px 1fr auto; gap: 16px; padding: 16px; background: #ffffff; border: 2px solid #e5e7eb; border-left: 4px solid <?= $statusColor ?>; border-radius: 12px; align-items: center; opacity: 0.9;">
                                                
                                                <!-- Date/Time Column -->
                                                <div style="text-align: center; padding: 16px; background: #ffffff !important; border: 2px solid #d1d5db !important; border-radius: 10px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                                                    <div style="color: #000000 !important; font-size: 12px !important; font-weight: 700 !important; text-transform: uppercase; margin-bottom: 6px; letter-spacing: 0.5px;"><?= e($dayOfWeek) ?></div>
                                                    <div style="color: #000000 !important; font-size: 20px !important; font-weight: 800 !important; margin-bottom: 10px; line-height: 1;"><?= e($monthDay) ?></div>
                                                    <div style="color: #000000 !important; font-size: 13px !important; font-weight: 700 !important; margin-bottom: 2px;"><?= e($startTime) ?></div>
                                                    <div style="color: #6b7280 !important; font-size: 11px !important; margin-bottom: 2px;">to</div>
                                                    <div style="color: #000000 !important; font-size: 13px !important; font-weight: 700 !important;"><?= e($endTime) ?></div>
                                                </div>

                                                <!-- Class Details Column -->
                                                <div>
                                                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                                                        <h4 style="color: #000000 !important; font-size: 16px !important; font-weight: 700 !important; margin: 0;"><?= e($class['class_name']) ?></h4>
                                                    </div>
                                                    <div style="display: flex; gap: 16px; flex-wrap: wrap;">
                                                        <div style="display: flex; align-items: center; gap: 6px;">
                                                            <span style="font-size: 14px;">👤</span>
                                                            <span style="color: #6b7280 !important; font-size: 12px !important;"><?= e($class['trainer_name']) ?></span>
                                                        </div>
                                                        <?php if ($hasAttended && !empty($class['check_in_time'])): ?>
                                                            <div style="display: flex; align-items: center; gap: 6px;">
                                                                <span style="font-size: 14px;">⏰</span>
                                                                <span style="color: #10b981 !important; font-size: 12px !important;">Checked in at <?= e(date('g:i A', strtotime($class['check_in_time']))) ?></span>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>

                                                <!-- Status Column -->
                                                <div style="text-align: right;">
                                                    <div style="background: <?= $statusBg ?>; color: <?= $statusColor ?> !important; padding: 10px 20px; border-radius: 8px; font-size: 12px !important; font-weight: 600 !important; display: inline-flex; align-items: center; gap: 6px;">
                                                        <span><?= $statusIcon ?></span> <?= $statusText ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    
                                    <?php if (count($pastClasses) > 10): ?>
                                        <div style="text-align: center; margin-top: 20px;">
                                            <p style="color: #6b7280 !important; font-size: 12px !important;">Showing 10 of <?= count($pastClasses) ?> past classes</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </section>

                    <section class="admin-panel">
                        <div class="admin-panel-head">
                            <h2>Quick Actions</h2>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; padding: 24px;">
                            <a href="class_schedule.php" class="quick-link-card" style="display: flex; flex-direction: column; align-items: center; padding: 24px; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; text-decoration: none; transition: all 0.3s ease; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);">
                                <span style="font-size: 40px; margin-bottom: 12px;">📅</span>
                                <strong style="color: #000000 !important; font-size: 14px !important; font-weight: 700 !important; margin-bottom: 6px; text-align: center;">Book New Class</strong>
                                <p style="font-size: 12px !important; margin: 0; color: #6b7280 !important; text-align: center;">Browse available classes</p>
                            </a>

                            <a href="payments.php" class="quick-link-card" style="display: flex; flex-direction: column; align-items: center; padding: 24px; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; text-decoration: none; transition: all 0.3s ease; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);">
                                <span style="font-size: 40px; margin-bottom: 12px;">💳</span>
                                <strong style="color: #000000 !important; font-size: 14px !important; font-weight: 700 !important; margin-bottom: 6px; text-align: center;">Complete Payments</strong>
                                <p style="font-size: 12px !important; margin: 0; color: #6b7280 !important; text-align: center;"><?= $pendingPayments ?> pending</p>
                            </a>

                            <a href="user_dashboard.php" class="quick-link-card" style="display: flex; flex-direction: column; align-items: center; padding: 24px; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; text-decoration: none; transition: all 0.3s ease; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);">
                                <span style="font-size: 40px; margin-bottom: 12px;">🏠</span>
                                <strong style="color: #000000 !important; font-size: 14px !important; font-weight: 700 !important; margin-bottom: 6px; text-align: center;">Dashboard</strong>
                                <p style="font-size: 12px !important; margin: 0; color: #6b7280 !important; text-align: center;">View overall progress</p>
                            </a>

                            <a href="membership.php" class="quick-link-card" style="display: flex; flex-direction: column; align-items: center; padding: 24px; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; text-decoration: none; transition: all 0.3s ease; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);">
                                <span style="font-size: 40px; margin-bottom: 12px;">💪</span>
                                <strong style="color: #000000 !important; font-size: 14px !important; font-weight: 700 !important; margin-bottom: 6px; text-align: center;">My Membership</strong>
                                <p style="font-size: 12px !important; margin: 0; color: #6b7280 !important; text-align: center;">View membership details</p>
                            </a>

                            <a href="workout_plans.php" class="quick-link-card" style="display: flex; flex-direction: column; align-items: center; padding: 24px; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; text-decoration: none; transition: all 0.3s ease; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);">
                                <span style="font-size: 40px; margin-bottom: 12px;">🏋️</span>
                                <strong style="color: #000000 !important; font-size: 14px !important; font-weight: 700 !important; margin-bottom: 6px; text-align: center;">Workout Plans</strong>
                                <p style="font-size: 12px !important; margin: 0; color: #6b7280 !important; text-align: center;">View your workout plans</p>
                            </a>

                            <a href="gym_tips.php" class="quick-link-card" style="display: flex; flex-direction: column; align-items: center; padding: 24px; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; text-decoration: none; transition: all 0.3s ease; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);">
                                <span style="font-size: 40px; margin-bottom: 12px;">💡</span>
                                <strong style="color: #000000 !important; font-size: 14px !important; font-weight: 700 !important; margin-bottom: 6px; text-align: center;">Gym Tips</strong>
                                <p style="font-size: 12px !important; margin: 0; color: #6b7280 !important; text-align: center;">Get fitness advice</p>
                            </a>
                        </div>

                        <style>
                            .quick-link-card:hover {
                                transform: translateY(-4px);
                                box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15) !important;
                                border-color: #3b82f6 !important;
                            }
                        </style>
                    </section>
            </div>
        </main>
    </div>



</body>

</html>





