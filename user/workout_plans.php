<?php
require_once __DIR__ . '/../functions.php';
require_user_role();

$user = current_user();
$pdo = db();
$currentPage = 'workout_plans';

// Handle workout notes saving
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_workout_note'])) {
    verify_csrf();
    
    $noteContent = trim((string) ($_POST['workout_note'] ?? ''));
    $userId = (int) ($user['id'] ?? 0);
    
    if (!empty($noteContent) && $userId > 0) {
        try {
            // Create workout_notes table if it doesn't exist
            $pdo->exec("CREATE TABLE IF NOT EXISTS workout_notes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                note_content TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_user_id (user_id),
                CONSTRAINT fk_workout_note_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // Insert the new note
            $stmt = $pdo->prepare("INSERT INTO workout_notes (user_id, note_content) VALUES (?, ?)");
            $stmt->execute([$userId, $noteContent]);

            $_SESSION['flash'] = [
                'type' => 'success',
                'message' => 'Workout note saved successfully!'
            ];
        } catch (Exception $e) {
            $_SESSION['flash'] = [
                'type' => 'error',
                'message' => 'Error saving workout note: ' . $e->getMessage()
            ];
        }
    } else {
        $_SESSION['flash'] = [
            'type' => 'error',
            'message' => 'Please enter a workout note before saving.'
        ];
    }
    
    header('Location: workout_plans.php');
    exit;
}

// Handle workout note deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_workout_note'])) {
    verify_csrf();
    
    $noteId = (int) ($_POST['delete_workout_note']);
    $userId = (int) ($user['id'] ?? 0);
    
    if ($noteId > 0 && $userId > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM workout_notes WHERE id = ? AND user_id = ?");
            $stmt->execute([$noteId, $userId]);

            $_SESSION['flash'] = [
                'type' => 'success',
                'message' => 'Workout note deleted successfully!'
            ];
        } catch (Exception $e) {
            $_SESSION['flash'] = [
                'type' => 'error',
                'message' => 'Error deleting workout note: ' . $e->getMessage()
            ];
        }
    }
    
    header('Location: workout_plans.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['select_workout_plan'])) {
    verify_csrf();
    
    $selectedPlanId = (int) $_POST['select_workout_plan'];
    $userId = (int) ($user['id'] ?? 0);
    
    if ($selectedPlanId > 0 && $userId > 0) {
        // Get the admin plan details - look for any plan with the ID, regardless of created_by
        $stmt = $pdo->prepare("SELECT * FROM workout_plans WHERE id = ?");
        $stmt->execute([$selectedPlanId]);
        $adminPlan = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($adminPlan) {
            // Create or update user's selected workout plan
            try {
                // First, check if user_selected_plans table exists, if not create it
                $pdo->exec("CREATE TABLE IF NOT EXISTS user_selected_plans (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT UNSIGNED NOT NULL,
                    workout_plan_id INT NOT NULL,
                    plan_title VARCHAR(150) NOT NULL,
                    plan_goal VARCHAR(100) DEFAULT NULL,
                    plan_difficulty VARCHAR(20) DEFAULT NULL,
                    plan_duration_weeks INT DEFAULT NULL,
                    plan_days_per_week INT DEFAULT NULL,
                    plan_description TEXT DEFAULT NULL,
                    selected_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY unique_user_plan (user_id, workout_plan_id),
                    INDEX idx_user_id (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

                // Insert or update the selected plan for this user
                $stmt = $pdo->prepare("
                    INSERT INTO user_selected_plans 
                    (user_id, workout_plan_id, plan_title, plan_goal, plan_difficulty, plan_duration_weeks, plan_days_per_week, plan_description) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                    plan_title = VALUES(plan_title),
                    plan_goal = VALUES(plan_goal),
                    plan_difficulty = VALUES(plan_difficulty),
                    plan_duration_weeks = VALUES(plan_duration_weeks),
                    plan_days_per_week = VALUES(plan_days_per_week),
                    plan_description = VALUES(plan_description),
                    selected_at = CURRENT_TIMESTAMP
                ");
                
                $stmt->execute([
                    $userId,
                    $selectedPlanId,
                    $adminPlan['title'] ?? 'Selected Plan',
                    $adminPlan['goal'] ?? '',
                    $adminPlan['difficulty'] ?? '',
                    $adminPlan['duration_weeks'] ?? 0,
                    $adminPlan['days_per_week'] ?? 0,
                    $adminPlan['description'] ?? ''
                ]);

                $_SESSION['flash'] = [
                    'type' => 'success',
                    'message' => 'Workout plan "' . ($adminPlan['title'] ?? 'Selected Plan') . '" selected successfully! You can now follow this workout routine.'
                ];
            } catch (Exception $e) {
                $_SESSION['flash'] = [
                    'type' => 'error',
                    'message' => 'Error saving selected plan: ' . $e->getMessage()
                ];
            }
        } else {
            $_SESSION['flash'] = [
                'type' => 'error',
                'message' => 'Selected workout plan not found.'
            ];
        }
    } else {
        $_SESSION['flash'] = [
            'type' => 'error',
            'message' => 'Invalid workout plan selection.'
        ];
    }
    
    header('Location: workout_plans.php');
    exit;
}

function wp_table_exists(PDO $pdo, string $table): bool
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

function wp_column_exists(PDO $pdo, string $table, string $column): bool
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
$planCount = 0;
$latestPlan = 'No workout plan yet';
$latestCategory = 'Not set';

// Get user's selected workout plans for stats
if (wp_table_exists($pdo, 'user_selected_plans')) {
    $hasUserId = wp_column_exists($pdo, 'user_selected_plans', 'user_id');
    $hasPlanTitle = wp_column_exists($pdo, 'user_selected_plans', 'plan_title');
    $hasPlanGoal = wp_column_exists($pdo, 'user_selected_plans', 'plan_goal');
    $hasPlanDifficulty = wp_column_exists($pdo, 'user_selected_plans', 'plan_difficulty');
    $hasPlanDuration = wp_column_exists($pdo, 'user_selected_plans', 'plan_duration_weeks');
    $hasPlanDays = wp_column_exists($pdo, 'user_selected_plans', 'plan_days_per_week');

    if ($hasUserId) {
        // Get count of selected plans
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_selected_plans WHERE user_id = ?");
        $stmt->execute([$userId]);
        $planCount = (int) $stmt->fetchColumn();

        // Get latest selected plan with all details
        $fields = ['id'];
        if ($hasPlanTitle) $fields[] = 'plan_title';
        if ($hasPlanGoal) $fields[] = 'plan_goal';
        if ($hasPlanDifficulty) $fields[] = 'plan_difficulty';
        if ($hasPlanDuration) $fields[] = 'plan_duration_weeks';
        if ($hasPlanDays) $fields[] = 'plan_days_per_week';

        $sql = "SELECT " . implode(', ', $fields) . " FROM user_selected_plans WHERE user_id = ? ORDER BY selected_at DESC LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
        $selectedPlan = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($selectedPlan) {
            if (!empty($selectedPlan['plan_title'])) {
                $latestPlan = (string) $selectedPlan['plan_title'];
            }
            if (!empty($selectedPlan['plan_goal'])) {
                $latestCategory = (string) $selectedPlan['plan_goal'];
            }
        }
    }
}

// Get admin-created workout plans (available to all users)
$adminWorkoutPlans = [];
if (wp_table_exists($pdo, 'workout_plans')) {
    $hasStatus = wp_column_exists($pdo, 'workout_plans', 'status');
    $hasTitle = wp_column_exists($pdo, 'workout_plans', 'title');
    $hasGoal = wp_column_exists($pdo, 'workout_plans', 'goal');
    $hasDifficulty = wp_column_exists($pdo, 'workout_plans', 'difficulty');
    $hasDuration = wp_column_exists($pdo, 'workout_plans', 'duration_weeks');
    $hasDaysPerWeek = wp_column_exists($pdo, 'workout_plans', 'days_per_week');
    $hasDescription = wp_column_exists($pdo, 'workout_plans', 'description');
    $hasCreatedBy = wp_column_exists($pdo, 'workout_plans', 'created_by');

    // Get admin plans (created_by is NULL, and status is active)
    $fields = ['id'];
    if ($hasTitle) $fields[] = 'title';
    if ($hasGoal) $fields[] = 'goal';
    if ($hasDifficulty) $fields[] = 'difficulty';
    if ($hasDuration) $fields[] = 'duration_weeks';
    if ($hasDaysPerWeek) $fields[] = 'days_per_week';
    if ($hasDescription) $fields[] = 'description';
    if ($hasStatus) $fields[] = 'status';

    $sql = "SELECT " . implode(', ', $fields) . " FROM workout_plans WHERE (created_by IS NULL OR created_by = 0)";
    if ($hasStatus) {
        $sql .= " AND LOWER(status) = 'active'";
    }
    $sql .= " ORDER BY id DESC";

    try {
        $stmt = $pdo->query($sql);
        $adminWorkoutPlans = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // If no plans found, try without the created_by restriction (for debugging)
        if (empty($adminWorkoutPlans)) {
            $sql = "SELECT " . implode(', ', $fields) . " FROM workout_plans";
            if ($hasStatus) {
                $sql .= " WHERE LOWER(status) = 'active'";
            }
            $sql .= " ORDER BY id DESC";
            
            $stmt = $pdo->query($sql);
            $adminWorkoutPlans = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Exception $e) {
        // If there's an error, try without status filter
        $sql = "SELECT " . implode(', ', $fields) . " FROM workout_plans ORDER BY id DESC";
        try {
            $stmt = $pdo->query($sql);
            $adminWorkoutPlans = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e2) {
            // If still error, get all plans
            $adminWorkoutPlans = [];
        }
    }
}

// Get user's workout notes
$workoutNotes = [];
if (wp_table_exists($pdo, 'workout_notes')) {
    try {
        $stmt = $pdo->prepare("SELECT id, note_content, created_at FROM workout_notes WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
        $stmt->execute([$userId]);
        $workoutNotes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        // If there's an error, just continue with empty notes
        $workoutNotes = [];
    }
}

$stylePath = __DIR__ . '/../assets/style.css';
$styleVersion = file_exists($stylePath) ? filemtime($stylePath) : time();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Workout Plans | <?= e(APP_NAME) ?></title>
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
            <?php 
            // Check for flash messages
            if (isset($_SESSION['flash']) && is_array($_SESSION['flash']) && isset($_SESSION['flash']['type']) && isset($_SESSION['flash']['message'])): 
                $flash = $_SESSION['flash'];
                unset($_SESSION['flash']);
            ?>
                <div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>

            <!-- Hero Section -->
            <section class="admin-hero-panel">
                <div>
                    <span class="eyebrow">Training</span>
                    <h1>Your Workout Plans</h1>
                    <p>View the workout plans connected to your account and track your latest training setup here.</p>
                </div>
            </section>

            <!-- Stats Grid -->
            <section class="admin-overview-section">
                <h2>Overview</h2>
                
                <div class="admin-stats-grid">
                    <div class="admin-stat-tile">
                        <h3>Workout Plans</h3>
                        <div>
                            <div>
                                <span>Total Plans</span>
                                <strong><?= e((string) $planCount) ?></strong>
                            </div>
                            <div>
                                <span>Latest Plan</span>
                                <strong><?= e($latestPlan) ?></strong>
                            </div>
                        </div>
                    </div>

                    <div class="admin-stat-tile">
                        <h3>Plan Details</h3>
                        <div>
                            <div>
                                <span>Category</span>
                                <strong><?= e($latestCategory) ?></strong>
                            </div>
                            <div>
                                <span>Status</span>
                                <strong>Active</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Workout Notes and Latest Plan -->
            <section class="admin-panels-grid">
                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Latest Workout Plan</h2>
                    </div>

                    <div class="overview-list">
                        <div class="overview-item">
                            <span>Plan Title</span>
                            <strong><?= e($latestPlan) ?></strong>
                        </div>

                        <div class="overview-item">
                            <span>Category</span>
                            <strong><?= e($latestCategory) ?></strong>
                        </div>

                        <?php if (isset($selectedPlan['plan_difficulty']) && !empty($selectedPlan['plan_difficulty'])): ?>
                        <div class="overview-item">
                            <span>Difficulty</span>
                            <strong><?= e($selectedPlan['plan_difficulty']) ?></strong>
                        </div>
                        <?php endif; ?>

                        <?php if (isset($selectedPlan['plan_duration_weeks']) && !empty($selectedPlan['plan_duration_weeks'])): ?>
                        <div class="overview-item">
                            <span>Duration</span>
                            <strong><?= e($selectedPlan['plan_duration_weeks']) ?> weeks</strong>
                        </div>
                        <?php endif; ?>

                        <?php if (isset($selectedPlan['plan_days_per_week']) && !empty($selectedPlan['plan_days_per_week'])): ?>
                        <div class="overview-item">
                            <span>Days per Week</span>
                            <strong><?= e($selectedPlan['plan_days_per_week']) ?> days</strong>
                        </div>
                        <?php endif; ?>

                        <div class="overview-item">
                            <span>Total Saved Plans</span>
                            <strong><?= e((string) $planCount) ?></strong>
                        </div>
                    </div>
                </div>

                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Workout Notes</h2>
                    </div>

                    <!-- Add new workout note form -->
                    <form method="POST" style="margin-bottom: 20px;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div style="margin-bottom: 15px;">
                            <textarea 
                                name="workout_note" 
                                placeholder="Add your workout notes here... (e.g., exercises completed, weights used, how you felt, etc.)"
                                style="width: 100%; min-height: 80px; padding: 12px; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 12px; background: rgba(255, 255, 255, 0.05); color: #ffffff; font-family: inherit; font-size: 14px; resize: vertical;"
                                required
                            ></textarea>
                        </div>
                        <button 
                            type="submit" 
                            name="save_workout_note" 
                            value="1"
                            class="btn btn-primary"
                            style="padding: 10px 20px;"
                        >
                            Save Note
                        </button>
                    </form>

                    <!-- Display existing workout notes -->
                    <?php if (!empty($workoutNotes)): ?>
                        <div style="border-top: 1px solid rgba(255, 255, 255, 0.1); padding-top: 20px;">
                            <h3 style="color: #ffffff; font-size: 16px; margin-bottom: 15px;">Your Recent Notes</h3>
                            <div style="display: grid; gap: 12px;">
                                <?php foreach ($workoutNotes as $note): ?>
                                    <div style="background: rgba(255, 255, 255, 0.03); padding: 15px; border-radius: 10px; border: 1px solid rgba(255, 255, 255, 0.1);">
                                        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px;">
                                            <span style="color: #9db0c3; font-size: 12px;">
                                                <?= e(date('M d, Y \a\t g:i A', strtotime($note['created_at']))) ?>
                                            </span>
                                            <form method="POST" style="display: inline; margin: 0;">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <button 
                                                    type="submit" 
                                                    name="delete_workout_note" 
                                                    value="<?= (int) $note['id'] ?>"
                                                    class="btn btn-secondary"
                                                    style="padding: 4px 8px; font-size: 11px;"
                                                    onclick="return confirm('Are you sure you want to delete this note?')"
                                                >
                                                    Delete
                                                </button>
                                            </form>
                                        </div>
                                        <p style="color: #ffffff; margin: 0; line-height: 1.5; font-size: 14px;">
                                            <?= nl2br(e($note['note_content'])) ?>
                                        </p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <p style="color: #9db0c3; line-height: 1.7; font-size: 15px; margin: 0;">
                            No workout notes yet. Start adding notes about your workouts, exercises, progress, and how you feel after each session.
                        </p>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Available Plans -->
            <?php if (!empty($adminWorkoutPlans)): ?>
            <section class="admin-panel" style="margin-top: 30px;">
                <div class="admin-panel-head">
                    <h2>Available Workout Plans</h2>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                    <?php foreach ($adminWorkoutPlans as $plan): ?>
                        <div class="admin-panel" style="background: rgba(34, 197, 94, 0.05); border: 1px solid rgba(34, 197, 94, 0.2);">
                            <h3 style="color: #22c55e; margin-bottom: 15px;">
                                <?= e($plan['title'] ?? 'Workout Plan') ?>
                            </h3>
                            
                            <div class="overview-list" style="margin-bottom: 15px;">
                                <?php if (isset($plan['goal']) && !empty($plan['goal'])): ?>
                                    <div class="overview-item">
                                        <span>Goal</span>
                                        <strong><?= e($plan['goal']) ?></strong>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (isset($plan['difficulty']) && !empty($plan['difficulty'])): ?>
                                    <div class="overview-item">
                                        <span>Difficulty</span>
                                        <strong><?= e($plan['difficulty']) ?></strong>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (isset($plan['duration_weeks']) && !empty($plan['duration_weeks'])): ?>
                                    <div class="overview-item">
                                        <span>Duration</span>
                                        <strong><?= e($plan['duration_weeks']) ?> weeks</strong>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (isset($plan['days_per_week']) && !empty($plan['days_per_week'])): ?>
                                    <div class="overview-item">
                                        <span>Days/Week</span>
                                        <strong><?= e($plan['days_per_week']) ?> days</strong>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (isset($plan['status']) && !empty($plan['status'])): ?>
                                    <div class="overview-item">
                                        <span>Status</span>
                                        <strong style="color: <?= strtolower($plan['status']) === 'active' ? '#22c55e' : '#f59e0b' ?>;">
                                            <?= e(ucfirst($plan['status'])) ?>
                                        </strong>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <?php if (isset($plan['description']) && !empty($plan['description'])): ?>
                                <p style="color: #9db0c3; font-size: 13px; margin-bottom: 15px; line-height: 1.5;">
                                    <?= e(substr($plan['description'], 0, 100)) ?><?= strlen($plan['description']) > 100 ? '...' : '' ?>
                                </p>
                            <?php endif; ?>
                            
                            <?php if (!isset($plan['status']) || empty($plan['status']) || strtolower($plan['status']) === 'active'): ?>
                                <form method="POST" style="margin: 0;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="select_workout_plan" value="<?= (int) ($plan['id'] ?? 0) ?>">
                                    <button type="submit" class="btn btn-primary" style="width: 100%; padding: 10px 20px;">
                                        Select This Plan
                                    </button>
                                </form>
                            <?php else: ?>
                                <div style="color: #f59e0b; font-size: 12px; font-weight: bold; text-transform: uppercase;">
                                    Plan Not Available (<?= e($plan['status'] ?? 'Unknown') ?>)
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php else: ?>
            <section class="admin-panel" style="margin-top: 30px;">
                <div class="admin-panel-head">
                    <h2>Available Workout Plans</h2>
                </div>
                <p style="color: #9db0c3; line-height: 1.7; font-size: 15px; margin: 0;">
                    No active workout plans available yet. Admin needs to create and activate workout plans.
                </p>
            </section>
            <?php endif; ?>
        </main>
    </div>

</body>

</html>





