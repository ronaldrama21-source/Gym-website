<?php
require_once __DIR__ . '/../functions.php';
require_user_role();

$user = current_user();
$success = get_flash('success');
$error = get_flash('error');
$pdo = db();
$currentPage = 'dashboard';

// Check if user is admin to show admin features
$isAdmin = isset($user['role']) && in_array(strtolower(trim($user['role'])), ['admin', 'administrator']);

function ud_table_exists(PDO $pdo, string $table): bool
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

function ud_column_exists(PDO $pdo, string $table, string $column): bool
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

// Admin statistics (if user is admin)
$adminStats = [];
if ($isAdmin) {
    $usersTable = ud_table_exists($pdo, 'users') ? 'users' : null;
    $plansTable = ud_table_exists($pdo, 'membership_plans') ? 'membership_plans' : null;
    $applicationsTable = ud_table_exists($pdo, 'membership_applications') ? 'membership_applications' : null;
    $workoutPlansTable = ud_table_exists($pdo, 'workout_plans') ? 'workout_plans' : null;
    $classSchedulesTable = ud_table_exists($pdo, 'class_schedules') ? 'class_schedules' : null;
    $progressTable = ud_table_exists($pdo, 'member_progress') ? 'member_progress' : null;
    $gymTipsTable = ud_table_exists($pdo, 'gym_tips') ? 'gym_tips' : null;

    $adminStats = [
        'memberCount' => $usersTable ? (int) $pdo->query("SELECT COUNT(*) FROM `{$usersTable}` WHERE LOWER(TRIM(role)) IN ('user', 'member')")->fetchColumn() : 0,
        'planCount' => $plansTable ? (int) $pdo->query("SELECT COUNT(*) FROM `{$plansTable}`")->fetchColumn() : 0,
        'activePlanCount' => $plansTable ? (int) $pdo->query("SELECT COUNT(*) FROM `{$plansTable}` WHERE status = 'active'")->fetchColumn() : 0,
        'workoutPlanCount' => $workoutPlansTable ? (int) $pdo->query("SELECT COUNT(*) FROM `{$workoutPlansTable}`")->fetchColumn() : 0,
        'activeWorkoutPlanCount' => $workoutPlansTable ? (int) $pdo->query("SELECT COUNT(*) FROM `{$workoutPlansTable}` WHERE status = 'active'")->fetchColumn() : 0,
        'classScheduleCount' => $classSchedulesTable ? (int) $pdo->query("SELECT COUNT(*) FROM `{$classSchedulesTable}`")->fetchColumn() : 0,
        'progressCount' => $progressTable ? (int) $pdo->query("SELECT COUNT(*) FROM `{$progressTable}`")->fetchColumn() : 0,
        'gymTipsCount' => $gymTipsTable ? (int) $pdo->query("SELECT COUNT(*) FROM `{$gymTipsTable}`")->fetchColumn() : 0,
        'applicationCount' => $applicationsTable ? (int) $pdo->query("SELECT COUNT(*) FROM `{$applicationsTable}`")->fetchColumn() : 0,
        'pendingApplicationCount' => $applicationsTable ? (int) $pdo->query("SELECT COUNT(*) FROM `{$applicationsTable}` WHERE status = 'pending' OR payment_status = 'pending'")->fetchColumn() : 0,
        'totalPaid' => $applicationsTable ? (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM `{$applicationsTable}` WHERE payment_status = 'paid'")->fetchColumn() : 0.0
    ];

    // Recent admin data
    $recentApplications = [];
    if ($applicationsTable) {
        try {
            $joinPlans = $plansTable ? "LEFT JOIN `{$plansTable}` mp ON mp.id = ma.plan_id" : "";
            $planSelect = $plansTable ? "mp.name AS plan_name" : "'No Plan' AS plan_name";

            $stmt = $pdo->query("
                SELECT
                    ma.id,
                    ma.applicant_name,
                    ma.amount,
                    ma.status,
                    ma.payment_status,
                    ma.created_at,
                    {$planSelect}
                FROM `{$applicationsTable}` ma
                {$joinPlans}
                ORDER BY ma.created_at DESC, ma.id DESC
                LIMIT 5
            ");
            $recentApplications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $recentApplications = [];
        }
    }

    $recentWorkoutPlans = [];
    if ($workoutPlansTable) {
        try {
            $stmt = $pdo->query("
                SELECT
                    id,
                    title,
                    goal,
                    difficulty,
                    duration_weeks,
                    days_per_week,
                    status,
                    created_at
                FROM `{$workoutPlansTable}`
                ORDER BY created_at DESC, id DESC
                LIMIT 5
            ");
            $recentWorkoutPlans = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $recentWorkoutPlans = [];
        }
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $action = (string) ($_POST['action'] ?? '');
    
    if ($action === 'add_progress') {
        $weight = (float) ($_POST['current_weight'] ?? 0);
        $targetWeight = (float) ($_POST['target_weight'] ?? 0);
        $bodyFat = (float) ($_POST['body_fat'] ?? 0);
        $goal = trim((string) ($_POST['goal'] ?? ''));
        $notes = trim((string) ($_POST['progress_notes'] ?? ''));
        $progressPercent = (int) ($_POST['progress_percent'] ?? 0);
        
        if ($weight > 0 && !empty($goal)) {
            // Ensure progress table exists
            if (!ud_table_exists($pdo, 'member_progress')) {
                $pdo->exec("
                    CREATE TABLE member_progress (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        user_id INT UNSIGNED NOT NULL,
                        current_weight DECIMAL(6,2) DEFAULT NULL,
                        target_weight DECIMAL(6,2) DEFAULT NULL,
                        body_fat DECIMAL(5,2) DEFAULT NULL,
                        bmi DECIMAL(5,2) DEFAULT NULL,
                        goal VARCHAR(150) DEFAULT NULL,
                        result_status ENUM('improving','stable','needs_attention','completed') NOT NULL DEFAULT 'stable',
                        progress_notes TEXT DEFAULT NULL,
                        progress_percent INT DEFAULT 0,
                        recorded_at DATE NOT NULL,
                        created_by INT UNSIGNED DEFAULT NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                        INDEX idx_user_id (user_id),
                        INDEX idx_recorded_at (recorded_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }
            
            // Add progress_percent column if it doesn't exist
            if (!ud_column_exists($pdo, 'member_progress', 'progress_percent')) {
                $pdo->exec("ALTER TABLE member_progress ADD COLUMN progress_percent INT DEFAULT 0 AFTER progress_notes");
            }
            
            // Calculate BMI if height is available (assuming average height for BMI calculation)
            $bmi = $weight > 0 ? round($weight / (1.7 * 1.7), 2) : null;
            
            $stmt = $pdo->prepare("
                INSERT INTO member_progress (user_id, current_weight, target_weight, body_fat, bmi, goal, progress_notes, progress_percent, recorded_at, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), ?)
            ");
            $stmt->execute([$userId, $weight, $targetWeight > 0 ? $targetWeight : null, $bodyFat > 0 ? $bodyFat : null, $bmi, $goal, $notes, $progressPercent, $userId]);
            
            // Update the latest goal's progress if exists
            if ($progressPercent > 0) {
                $stmt = $pdo->prepare("
                    UPDATE goals 
                    SET current_value = ?, updated_at = CURRENT_TIMESTAMP 
                    WHERE user_id = ? AND status = 'active' 
                    ORDER BY created_at DESC 
                    LIMIT 1
                ");
                $stmt->execute([$progressPercent, $userId]);
            }
            
            set_flash('success', 'Progress record added successfully!');
        } else {
            set_flash('error', 'Please fill in current weight and goal.');
        }
        
        header('Location: ' . url_for('user/user_dashboard.php'));
        exit;
    }
    
    if ($action === 'add_goal_note') {
        $goalName = trim((string) ($_POST['goal_name'] ?? ''));
        $goalType = trim((string) ($_POST['goal_type'] ?? 'general_fitness'));
        $targetValue = (float) ($_POST['target_value'] ?? 0);
        $unit = trim((string) ($_POST['unit'] ?? ''));
        $targetDate = trim((string) ($_POST['target_date'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        
        if (!empty($goalName)) {
            // Ensure goals table exists
            if (!ud_table_exists($pdo, 'goals')) {
                $pdo->exec("
                    CREATE TABLE goals (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        user_id INT UNSIGNED NOT NULL,
                        goal_name VARCHAR(150) NOT NULL,
                        goal_type ENUM('weight_loss','weight_gain','muscle_building','endurance','strength','flexibility','general_fitness') DEFAULT 'general_fitness',
                        target_value DECIMAL(8,2) DEFAULT NULL,
                        current_value DECIMAL(8,2) DEFAULT NULL,
                        unit VARCHAR(20) DEFAULT NULL,
                        target_date DATE DEFAULT NULL,
                        status ENUM('active','completed','paused','cancelled') NOT NULL DEFAULT 'active',
                        description TEXT DEFAULT NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        CONSTRAINT fk_goal_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                        INDEX idx_user_id (user_id),
                        INDEX idx_goal_type (goal_type),
                        INDEX idx_status (status)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }
            
            $stmt = $pdo->prepare("
                INSERT INTO goals (user_id, goal_name, goal_type, target_value, unit, target_date, description)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $userId, 
                $goalName, 
                $goalType, 
                $targetValue > 0 ? $targetValue : null, 
                $unit ?: null, 
                $targetDate ?: null, 
                $description ?: null
            ]);
            
            set_flash('success', 'Goal created successfully!');
        } else {
            set_flash('error', 'Please enter a goal name.');
        }
        
        header('Location: ' . url_for('user/user_dashboard.php'));
        exit;
    }
}

$memberStatus = 'Active Member';
$membershipPlan = 'No plan selected yet';
$attendanceCount = 0;
$paymentStatus = 'No payment yet';
$bodyGoal = 'No goal set yet';
$progressPercent = 0;
$nextSession = 'No session scheduled';
$planPrice = '—';
$memberSince = !empty($user['created_at']) ? date('F d, Y', strtotime((string) $user['created_at'])) : date('F d, Y');

// Workout plan variables
$workoutPlanCount = 0;
$latestWorkoutPlan = 'No workout plan yet';
$latestWorkoutCategory = 'Not set';
$latestWorkoutDifficulty = 'Not set';
$latestWorkoutDuration = 'Not set';

$userId = (int) ($user['id'] ?? 0);

// Get recent progress records
$recentProgress = [];
if (ud_table_exists($pdo, 'member_progress')) {
    $stmt = $pdo->prepare("
        SELECT * FROM member_progress 
        WHERE user_id = ? 
        ORDER BY recorded_at DESC, created_at DESC 
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $recentProgress = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get user goals
$userGoals = [];
if (ud_table_exists($pdo, 'goals')) {
    $stmt = $pdo->prepare("
        SELECT * FROM goals 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $userGoals = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if (ud_table_exists($pdo, 'memberships')) {
    $hasUserId = ud_column_exists($pdo, 'memberships', 'user_id');
    $hasPlanName = ud_column_exists($pdo, 'memberships', 'plan_name');
    $hasStatus = ud_column_exists($pdo, 'memberships', 'status');
    $hasPrice = ud_column_exists($pdo, 'memberships', 'price');

    if ($hasUserId) {
        $fields = ['id'];
        if ($hasPlanName)
            $fields[] = 'plan_name';
        if ($hasStatus)
            $fields[] = 'status';
        if ($hasPrice)
            $fields[] = 'price';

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

if (ud_table_exists($pdo, 'payments')) {
    $hasUserId = ud_column_exists($pdo, 'payments', 'user_id');
    $hasAmount = ud_column_exists($pdo, 'payments', 'amount');
    $hasStatus = ud_column_exists($pdo, 'payments', 'status');
    $hasCreatedAt = ud_column_exists($pdo, 'payments', 'created_at');

    if ($hasUserId) {
        $fields = ['id'];
        if ($hasAmount)
            $fields[] = 'amount';
        if ($hasStatus)
            $fields[] = 'status';
        if ($hasCreatedAt)
            $fields[] = 'created_at';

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

// Class booking statistics
$totalBookings = 0;
$pendingPayments = 0;
$upcomingClasses = 0;

if (ud_table_exists($pdo, 'class_bookings') && ud_column_exists($pdo, 'class_bookings', 'user_id')) {
    // Total bookings
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_bookings WHERE user_id = ? AND booking_status = 'active'");
    $stmt->execute([$userId]);
    $totalBookings = (int) $stmt->fetchColumn();
    
    // Pending payments
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_bookings WHERE user_id = ? AND payment_status = 'pending'");
    $stmt->execute([$userId]);
    $pendingPayments = (int) $stmt->fetchColumn();
    
    // Upcoming classes (next 30 days)
    if (ud_table_exists($pdo, 'class_schedules')) {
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

if (ud_table_exists($pdo, 'attendance') && ud_column_exists($pdo, 'attendance', 'user_id')) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE user_id = ?");
    $stmt->execute([$userId]);
    $attendanceCount = (int) $stmt->fetchColumn();
}

if (ud_table_exists($pdo, 'goals')) {
    $hasUserId = ud_column_exists($pdo, 'goals', 'user_id');
    $hasGoalName = ud_column_exists($pdo, 'goals', 'goal_name');
    $hasProgress = ud_column_exists($pdo, 'goals', 'progress_percent');

    if ($hasUserId) {
        $fields = ['id'];
        if ($hasGoalName)
            $fields[] = 'goal_name';
        if ($hasProgress)
            $fields[] = 'progress_percent';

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

// Calculate progress percentage based on goals and progress records
if (ud_table_exists($pdo, 'goals') && ud_table_exists($pdo, 'member_progress')) {
    // Get the latest active goal
    $stmt = $pdo->prepare("
        SELECT * FROM goals 
        WHERE user_id = ? AND status = 'active' 
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $activeGoal = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($activeGoal) {
        $bodyGoal = $activeGoal['goal_name'];
        
        // Calculate progress based on goal type
        if ($activeGoal['goal_type'] === 'weight_loss' || $activeGoal['goal_type'] === 'weight_gain') {
            // Get latest progress record
            $stmt = $pdo->prepare("
                SELECT current_weight FROM member_progress 
                WHERE user_id = ? 
                ORDER BY recorded_at DESC, created_at DESC 
                LIMIT 1
            ");
            $stmt->execute([$userId]);
            $latestProgress = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get first progress record for baseline
            $stmt = $pdo->prepare("
                SELECT current_weight FROM member_progress 
                WHERE user_id = ? 
                ORDER BY recorded_at ASC, created_at ASC 
                LIMIT 1
            ");
            $stmt->execute([$userId]);
            $firstProgress = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($latestProgress && $firstProgress && $activeGoal['target_value']) {
                $currentWeight = (float) $latestProgress['current_weight'];
                $startWeight = (float) $firstProgress['current_weight'];
                $targetWeight = (float) $activeGoal['target_value'];
                
                if ($activeGoal['goal_type'] === 'weight_loss') {
                    // For weight loss: progress = (start - current) / (start - target) * 100
                    if ($startWeight > $targetWeight) {
                        $weightLost = $startWeight - $currentWeight;
                        $totalToLose = $startWeight - $targetWeight;
                        $progressPercent = min(100, max(0, ($weightLost / $totalToLose) * 100));
                    }
                } else {
                    // For weight gain: progress = (current - start) / (target - start) * 100
                    if ($targetWeight > $startWeight) {
                        $weightGained = $currentWeight - $startWeight;
                        $totalToGain = $targetWeight - $startWeight;
                        $progressPercent = min(100, max(0, ($weightGained / $totalToGain) * 100));
                    }
                }
            }
        } else {
            // For other goal types, use a simple time-based progress
            if ($activeGoal['target_date']) {
                $startDate = strtotime($activeGoal['created_at']);
                $targetDate = strtotime($activeGoal['target_date']);
                $currentDate = time();
                
                if ($targetDate > $startDate) {
                    $totalDays = ($targetDate - $startDate) / (24 * 60 * 60);
                    $daysPassed = ($currentDate - $startDate) / (24 * 60 * 60);
                    $progressPercent = min(100, max(0, ($daysPassed / $totalDays) * 100));
                }
            }
        }
        
        // Update the goal with calculated progress
        if ($progressPercent > 0) {
            $stmt = $pdo->prepare("
                UPDATE goals 
                SET current_value = ?, updated_at = CURRENT_TIMESTAMP 
                WHERE id = ?
            ");
            $stmt->execute([$progressPercent, $activeGoal['id']]);
        }
    }
}

// Get user's selected workout plans
if (ud_table_exists($pdo, 'user_selected_plans')) {
    $hasUserId = ud_column_exists($pdo, 'user_selected_plans', 'user_id');
    $hasPlanTitle = ud_column_exists($pdo, 'user_selected_plans', 'plan_title');
    $hasPlanGoal = ud_column_exists($pdo, 'user_selected_plans', 'plan_goal');
    $hasPlanDifficulty = ud_column_exists($pdo, 'user_selected_plans', 'plan_difficulty');
    $hasPlanDuration = ud_column_exists($pdo, 'user_selected_plans', 'plan_duration_weeks');

    if ($hasUserId) {
        // Get count of selected plans
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_selected_plans WHERE user_id = ?");
        $stmt->execute([$userId]);
        $workoutPlanCount = (int) $stmt->fetchColumn();

        // Get latest selected plan
        $fields = ['id'];
        if ($hasPlanTitle) $fields[] = 'plan_title';
        if ($hasPlanGoal) $fields[] = 'plan_goal';
        if ($hasPlanDifficulty) $fields[] = 'plan_difficulty';
        if ($hasPlanDuration) $fields[] = 'plan_duration_weeks';

        $sql = "SELECT " . implode(', ', $fields) . " FROM user_selected_plans WHERE user_id = ? ORDER BY selected_at DESC LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
        $selectedPlan = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($selectedPlan) {
            if (!empty($selectedPlan['plan_title'])) {
                $latestWorkoutPlan = (string) $selectedPlan['plan_title'];
            }
            if (!empty($selectedPlan['plan_goal'])) {
                $latestWorkoutCategory = (string) $selectedPlan['plan_goal'];
            }
            if (!empty($selectedPlan['plan_difficulty'])) {
                $latestWorkoutDifficulty = (string) $selectedPlan['plan_difficulty'];
            }
            if (!empty($selectedPlan['plan_duration_weeks'])) {
                $latestWorkoutDuration = $selectedPlan['plan_duration_weeks'] . ' weeks';
            }
        }
    }
}

$stylePath = __DIR__ . '/../assets/style.css';
$styleVersion = file_exists($stylePath) ? filemtime($stylePath) : time();

$displayName = $user['full_name'] ?? $user['username'] ?? 'User';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../assets/user-white-theme.css?v=<?= time() ?>">
    <script src="../assets/session-timeout.js?v=<?= time() ?>"></script>
    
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
        <!-- User Sidebar -->
        <?php include __DIR__ . '/partials/sidebar.php'; ?>        <!-- User Main Content -->
        <main class="dashboard-main">
            <!-- User Content Area -->
            <div class="admin-content" style="max-width: 100%; padding: 0;">
                <section class="admin-hero-panel">
                    <div>
                        <span class="eyebrow">Member Dashboard</span>
                        <h1>Welcome back, <?= e($displayName) ?>!</h1>
                        <p class="muted">Ready to crush your fitness goals today?</p>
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

                <!-- Stats Grid -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 32px;">
                    <!-- Membership Card -->
                    <div class="admin-stat-card stat-gradient-blue" style="cursor: pointer;" onclick="window.location.href='membership.php'">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Membership</span>
                                <strong style="color: white !important; font-size: 28px !important; display: block; margin-bottom: 4px;"><?= e($memberStatus) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;"><?= e($membershipPlan) ?></span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">💳</span>
                        </div>
                    </div>

                    <!-- Progress Card -->
                    <div class="admin-stat-card stat-gradient-green" style="cursor: pointer;" onclick="window.location.href='progress.php'">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Goal Progress</span>
                                <strong style="color: white !important; font-size: 28px !important; display: block; margin-bottom: 4px;"><?= (int) $progressPercent ?>%</strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;">Goal: <?= e($bodyGoal) ?></span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">📈</span>
                        </div>
                    </div>

                    <!-- Classes Card -->
                    <div class="admin-stat-card stat-gradient-orange" style="cursor: pointer;" onclick="window.location.href='class_schedule.php'">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Classes Booked</span>
                                <strong style="color: white !important; font-size: 28px !important; display: block; margin-bottom: 4px;"><?= e((string) $totalBookings) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;"><?= e((string) $upcomingClasses) ?> upcoming</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">📅</span>
                        </div>
                    </div>

                    <!-- Attendance Card -->
                    <div class="admin-stat-card stat-gradient-purple" style="cursor: pointer;" onclick="window.location.href='progress.php'">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Gym Visits</span>
                                <strong style="color: white !important; font-size: 28px !important; display: block; margin-bottom: 4px;"><?= e((string) $attendanceCount) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;">Total visits</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">🗓️</span>
                        </div>
                    </div>
                </div>

                <!-- Main Content Panels -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 24px;">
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
                                <a href="workout_plans.php" style="display: flex !important; align-items: center !important; padding: 16px !important; background: #f9fafb !important; border-radius: 12px !important; text-decoration: none !important; transition: all 0.2s ease !important; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06) !important;" onmouseover="this.style.boxShadow='0 4px 12px rgba(0, 0, 0, 0.12)'; this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='0 1px 3px rgba(0, 0, 0, 0.06)'; this.style.transform='translateY(0)';">
                                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #8b5cf6, #7c3aed); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-right: 16px;">💪</div>
                                    <div style="text-align: left;">
                                        <h3 style="margin: 0 !important; color: #000000 !important; font-size: 15px !important; font-weight: 700 !important;">Workout Plans</h3>
                                        <p style="margin: 0 !important; color: #374151 !important; font-size: 13px !important; font-weight: 500 !important;">View and select plans</p>
                                    </div>
                                </a>

                                <a href="class_schedule.php" style="display: flex !important; align-items: center !important; padding: 16px !important; background: #f9fafb !important; border-radius: 12px !important; text-decoration: none !important; transition: all 0.2s ease !important; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06) !important;" onmouseover="this.style.boxShadow='0 4px 12px rgba(0, 0, 0, 0.12)'; this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='0 1px 3px rgba(0, 0, 0, 0.06)'; this.style.transform='translateY(0)';">
                                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #f59e0b, #d97706); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-right: 16px;">📅</div>
                                    <div style="text-align: left;">
                                        <h3 style="margin: 0 !important; color: #000000 !important; font-size: 15px !important; font-weight: 700 !important;">Class Schedule</h3>
                                        <p style="margin: 0 !important; color: #374151 !important; font-size: 13px !important; font-weight: 500 !important;">Book classes now</p>
                                    </div>
                                </a>

                                <a href="gym_tips.php" style="display: flex !important; align-items: center !important; padding: 16px !important; background: #f9fafb !important; border-radius: 12px !important; text-decoration: none !important; transition: all 0.2s ease !important; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06) !important;" onmouseover="this.style.boxShadow='0 4px 12px rgba(0, 0, 0, 0.12)'; this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='0 1px 3px rgba(0, 0, 0, 0.06)'; this.style.transform='translateY(0)';">
                                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #10b981, #059669); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-right: 16px;">💡</div>
                                    <div style="text-align: left;">
                                        <h3 style="margin: 0 !important; color: #000000 !important; font-size: 15px !important; font-weight: 700 !important;">Gym Tips</h3>
                                        <p style="margin: 0 !important; color: #374151 !important; font-size: 13px !important; font-weight: 500 !important;">Get expert advice</p>
                                    </div>
                                </a>

                                <a href="user_dashboard.php" style="display: flex !important; align-items: center !important; padding: 16px !important; background: #f9fafb !important; border-radius: 12px !important; text-decoration: none !important; transition: all 0.2s ease !important; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06) !important;" onmouseover="this.style.boxShadow='0 4px 12px rgba(0, 0, 0, 0.12)'; this.style.transform='translateY(-2px)';" onmouseout="this.style.boxShadow='0 1px 3px rgba(0, 0, 0, 0.06)'; this.style.transform='translateY(0)';">
                                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #3b82f6, #2563eb); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-right: 16px;">📊</div>
                                    <div style="text-align: left;">
                                        <h3 style="margin: 0 !important; color: #000000 !important; font-size: 15px !important; font-weight: 700 !important;">Dashboard</h3>
                                        <p style="margin: 0 !important; color: #374151 !important; font-size: 13px !important; font-weight: 500 !important;">View your overview</p>
                                    </div>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Modern dashboard interactions can be added here
        console.log('GymFitness User Dashboard Loaded');
    </script>