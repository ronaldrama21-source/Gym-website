<?php
require_once __DIR__ . '/../functions.php';
require_user_role();

$user = current_user();
$success = get_flash('success');
$error = get_flash('error');
$pdo = db();
$currentPage = 'overview';

function ov_table_exists(PDO $pdo, string $table): bool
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

function ov_column_exists(PDO $pdo, string $table, string $column): bool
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

$userId = (int) ($user['id'] ?? 0);

$memberStatus = 'Active Member';
$membershipPlan = 'No plan selected yet';
$attendanceCount = 0;
$paymentStatus = 'No payment yet';
$bodyGoal = 'No goal set yet';
$progressPercent = 0;
$planPrice = '—';

// Class booking statistics
$totalBookings = 0;
$pendingPayments = 0;
$upcomingClasses = 0;

if (ov_table_exists($pdo, 'class_bookings') && ov_column_exists($pdo, 'class_bookings', 'user_id')) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_bookings WHERE user_id = ? AND booking_status = 'active'");
    $stmt->execute([$userId]);
    $totalBookings = (int) $stmt->fetchColumn();
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_bookings WHERE user_id = ? AND payment_status = 'pending'");
    $stmt->execute([$userId]);
    $pendingPayments = (int) $stmt->fetchColumn();
    
    if (ov_table_exists($pdo, 'class_schedules')) {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM class_bookings cb
            JOIN class_schedules cs ON cs.id = cb.schedule_id
            WHERE cb.user_id = ? 
              AND cb.booking_status = 'active'
              AND cs.class_date >= CURDATE()
              AND cs.class_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        ");
        $stmt->execute([$userId]);
        $upcomingClasses = (int) $stmt->fetchColumn();
    }
}

if (ov_table_exists($pdo, 'memberships')) {
    $hasUserId = ov_column_exists($pdo, 'memberships', 'user_id');
    $hasPlanName = ov_column_exists($pdo, 'memberships', 'plan_name');
    $hasStatus = ov_column_exists($pdo, 'memberships', 'status');
    $hasPrice = ov_column_exists($pdo, 'memberships', 'price');

    if ($hasUserId) {
        $fields = ['id'];
        if ($hasPlanName) $fields[] = 'plan_name';
        if ($hasStatus) $fields[] = 'status';
        if ($hasPrice) $fields[] = 'price';

        $sql = "SELECT " . implode(', ', $fields) . " FROM memberships WHERE user_id = ? ORDER BY id DESC LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
        $membership = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($membership) {
            if (!empty($membership['plan_name'])) {
                $membershipPlan = (string) $membership['plan_name'];
            }
            if (!empty($membership['status'])) {
                $memberStatus = ucfirst((string) $membership['status']);
            }
            if (isset($membership['price']) && $membership['price'] !== null) {
                $planPrice = '₱' . number_format((float) $membership['price'], 2);
            }
        }
    }
}

if (ov_table_exists($pdo, 'payments')) {
    $hasUserId = ov_column_exists($pdo, 'payments', 'user_id');
    $hasAmount = ov_column_exists($pdo, 'payments', 'amount');
    $hasStatus = ov_column_exists($pdo, 'payments', 'status');
    $hasCreatedAt = ov_column_exists($pdo, 'payments', 'created_at');

    if ($hasUserId) {
        $fields = ['id'];
        if ($hasAmount) $fields[] = 'amount';
        if ($hasStatus) $fields[] = 'status';
        if ($hasCreatedAt) $fields[] = 'created_at';

        $sql = "SELECT " . implode(', ', $fields) . " FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($payment) {
            $parts = [];
            if (!empty($payment['status']))
                $parts[] = ucfirst((string) $payment['status']);
            if (isset($payment['amount']))
                $parts[] = '₱' . number_format((float) $payment['amount'], 2);
            if (!empty($payment['created_at']))
                $parts[] = date('M d, Y', strtotime((string) $payment['created_at']));
            if ($parts)
                $paymentStatus = implode(' • ', $parts);
        }
    }
}

if (ov_table_exists($pdo, 'attendance') && ov_column_exists($pdo, 'attendance', 'user_id')) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE user_id = ?");
    $stmt->execute([$userId]);
    $attendanceCount = (int) $stmt->fetchColumn();
}

if (ov_table_exists($pdo, 'goals')) {
    $hasUserId = ov_column_exists($pdo, 'goals', 'user_id');
    $hasGoalName = ov_column_exists($pdo, 'goals', 'goal_name');
    $hasProgress = ov_column_exists($pdo, 'goals', 'progress_percent');

    if ($hasUserId) {
        $fields = ['id'];
        if ($hasGoalName) $fields[] = 'goal_name';
        if ($hasProgress) $fields[] = 'progress_percent';

        $sql = "SELECT " . implode(', ', $fields) . " FROM goals WHERE user_id = ? ORDER BY id DESC LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
        $goal = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($goal) {
            if (!empty($goal['goal_name']))
                $bodyGoal = (string) $goal['goal_name'];
            if (isset($goal['progress_percent']))
                $progressPercent = max(0, min(100, (int) $goal['progress_percent']));
        }
    }
}

// Get recent progress records
$recentProgress = [];
if (ov_table_exists($pdo, 'member_progress')) {
    $stmt = $pdo->prepare("
        SELECT * FROM member_progress 
        WHERE user_id = ? 
        ORDER BY recorded_at DESC, created_at DESC 
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $recentProgress = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$displayName = $user['full_name'] ?? $user['username'] ?? 'User';
$stylePath = __DIR__ . '/../assets/style.css';
$styleVersion = file_exists($stylePath) ? filemtime($stylePath) : time();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Overview | <?= e(APP_NAME) ?></title>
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
            <!-- User Content Area -->
            <div class="user-content">
                <section class="admin-hero-panel">
                    <div>
                        <span class="eyebrow">Account Overview</span>
                        <h1>Your Gym Summary</h1>
                        <p class="muted">See your account activity, membership, payments, attendance, and goals in one place.</p>
                    </div>

                    <div class="admin-hero-card">
                        <span>Member Portal</span>
                        <strong>GymFitness</strong>
                        <small>Track your progress and achieve your fitness goals</small>
                    </div>
                </section>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?= e($success) ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>

                <div class="admin-stats-grid">
                    <!-- Membership Card -->
                    <div class="admin-stat-card" style="cursor: pointer;" onclick="window.location.href='membership.php'">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #3b82f6, #2563eb); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                💳
                            </div>
                            <h3 class="admin-stat-title">Membership</h3>
                        </div>
                        <div class="admin-stat-value"><?= e($memberStatus) ?></div>
                        <div class="admin-stat-change"><?= e($membershipPlan) ?></div>
                        <div class="admin-stat-footer">Click to view membership details</div>
                    </div>

                    <!-- Progress Card -->
                    <div class="admin-stat-card" style="cursor: pointer;" onclick="window.location.href='progress.php'">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #10b981, #059669); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                📈
                            </div>
                            <h3 class="admin-stat-title">Goal Progress</h3>
                        </div>
                        <div class="admin-stat-value"><?= (int) $progressPercent ?>%</div>
                        <div class="admin-stat-change">Goal: <?= e($bodyGoal) ?></div>
                        <div class="admin-stat-footer">Click to track progress</div>
                    </div>

                    <!-- Classes Card -->
                    <div class="admin-stat-card" style="cursor: pointer;" onclick="window.location.href='class_schedule.php'">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #f59e0b, #d97706); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                📅
                            </div>
                            <h3 class="admin-stat-title">Classes Booked</h3>
                        </div>
                        <div class="admin-stat-value"><?= e((string) $totalBookings) ?></div>
                        <div class="admin-stat-change"><?= e((string) $upcomingClasses) ?> upcoming</div>
                        <div class="admin-stat-footer">Click to view schedule</div>
                    </div>

                    <!-- Attendance Card -->
                    <div class="admin-stat-card" style="cursor: pointer;" onclick="window.location.href='progress.php'">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #a855f7, #7e22ce); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                🗓️
                            </div>
                            <h3 class="admin-stat-title">Gym Visits</h3>
                        </div>
                        <div class="admin-stat-value"><?= e((string) $attendanceCount) ?></div>
                        <div class="admin-stat-change">Total visits</div>
                        <div class="admin-stat-footer">Click to view attendance log</div>
                    </div>
                </div>

                <!-- Main Content Panels -->
                <div class="admin-panels-row">
                    <!-- Progress Overview Panel -->
                    <div class="admin-panel">
                        <div class="admin-panel-header">
                            <h2 class="admin-panel-title">Fitness Progress</h2>
                            <a href="progress.php" class="btn btn-secondary" style="padding: 8px 16px; font-size: 13px;">View Details</a>
                        </div>
                        <div class="admin-panel-content">
                            <?php if (empty($recentProgress)): ?>
                                <div class="empty-state">
                                    <div style="font-size: 48px; margin-bottom: 16px;">📈</div>
                                    <div style="margin-bottom: 8px;">No progress records yet</div>
                                    <small>Start tracking your fitness journey today!</small>
                                </div>
                            <?php else: ?>
                                <div style="display: grid; gap: 16px;">
                                    <?php foreach (array_slice($recentProgress, 0, 3) as $progress): ?>
                                        <div style="padding: 16px; background: #f9fafb; border-radius: 12px; border-left: 4px solid #10b981; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);">
                                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px;">
                                                <div>
                                                    <h4 style="margin: 0 0 4px 0; font-size: 14px; color: #111827; font-weight: 600;"><?= e($progress['goal']) ?></h4>
                                                    <p style="margin: 0; font-size: 12px; color: #6b7280;"><?= e(date('M d, Y', strtotime($progress['recorded_at']))) ?></p>
                                                </div>
                                            </div>
                                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(80px, 1fr)); gap: 12px;">
                                                <?php if ($progress['current_weight']): ?>
                                                    <div style="text-align: center;">
                                                        <span style="color: #6b7280; font-size: 11px; display: block;">Weight</span>
                                                        <strong style="color: #111827; font-size: 14px;"><?= number_format((float) $progress['current_weight'], 1) ?>kg</strong>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (isset($progress['progress_percent']) && $progress['progress_percent'] > 0): ?>
                                                    <div style="text-align: center;">
                                                        <span style="color: #6b7280; font-size: 11px; display: block;">Progress</span>
                                                        <strong style="color: #10b981; font-size: 14px;"><?= (int) $progress['progress_percent'] ?>%</strong>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Quick Actions Panel -->
                    <div class="admin-panel">
                        <div class="admin-panel-header">
                            <h2 class="admin-panel-title">Quick Actions</h2>
                        </div>
                        <div class="admin-panel-content">
                            <div style="display: grid; gap: 12px; grid-template-columns: 1fr;">
                                <a href="workout_plans.php" style="display: flex; align-items: center; padding: 16px; background: #f9fafb; border-radius: 12px; text-decoration: none; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);" onmouseover="this.style.boxShadow='0 4px 12px rgba(0, 0, 0, 0.12)'; this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='0 1px 3px rgba(0, 0, 0, 0.06)'; this.style.transform='translateY(0)';">
                                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #8b5cf6, #7c3aed); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-right: 16px;">💪</div>
                                    <div style="text-align: left;">
                                        <h3 style="margin: 0; color: #111827; font-size: 15px; font-weight: 600;">Workout Plans</h3>
                                        <p style="margin: 0; color: #6b7280; font-size: 13px;">View and select plans</p>
                                    </div>
                                </a>

                                <a href="class_schedule.php" style="display: flex; align-items: center; padding: 16px; background: #f9fafb; border-radius: 12px; text-decoration: none; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);" onmouseover="this.style.boxShadow='0 4px 12px rgba(0, 0, 0, 0.12)'; this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='0 1px 3px rgba(0, 0, 0, 0.06)'; this.style.transform='translateY(0)';">
                                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #f59e0b, #d97706); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-right: 16px;">📅</div>
                                    <div style="text-align: left;">
                                        <h3 style="margin: 0; color: #111827; font-size: 15px; font-weight: 600;">Class Schedule</h3>
                                        <p style="margin: 0; color: #6b7280; font-size: 13px;">Book classes now</p>
                                    </div>
                                </a>

                                <a href="gym_tips.php" style="display: flex; align-items: center; padding: 16px; background: #f9fafb; border-radius: 12px; text-decoration: none; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);" onmouseover="this.style.boxShadow='0 4px 12px rgba(0, 0, 0, 0.12)'; this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='0 1px 3px rgba(0, 0, 0, 0.06)'; this.style.transform='translateY(0)';">
                                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #10b981, #059669); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-right: 16px;">💡</div>
                                    <div style="text-align: left;">
                                        <h3 style="margin: 0; color: #111827; font-size: 15px; font-weight: 600;">Gym Tips</h3>
                                        <p style="margin: 0; color: #6b7280; font-size: 13px;">Get expert advice</p>
                                    </div>
                                </a>

                                <a href="user_dashboard.php" style="display: flex; align-items: center; padding: 16px; background: #f9fafb; border-radius: 12px; text-decoration: none; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);" onmouseover="this.style.boxShadow='0 4px 12px rgba(0, 0, 0, 0.12)'; this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='0 1px 3px rgba(0, 0, 0, 0.06)'; this.style.transform='translateY(0)';">
                                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #3b82f6, #2563eb); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-right: 16px;">📊</div>
                                    <div style="text-align: left;">
                                        <h3 style="margin: 0; color: #111827; font-size: 15px; font-weight: 600;">Dashboard</h3>
                                        <p style="margin: 0; color: #6b7280; font-size: 13px;">Back to main dashboard</p>
                                    </div>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>

</html>




