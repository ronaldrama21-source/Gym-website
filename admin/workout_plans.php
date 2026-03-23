<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../functions.php';

require_admin();

$pdo = db();
$user = current_user();

function back_to_page(): never
{
    header('Location: ' . url_for('admin/workout_plans.php'));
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

if (!table_exists($pdo, 'workout_plans')) {
    $pdo->exec("
        CREATE TABLE workout_plans (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            goal VARCHAR(100) NOT NULL,
            difficulty ENUM('Beginner','Intermediate','Advanced') NOT NULL DEFAULT 'Beginner',
            duration_weeks INT NOT NULL DEFAULT 4,
            days_per_week INT NOT NULL DEFAULT 3,
            description TEXT NULL,
            status ENUM('active','draft','inactive') NOT NULL DEFAULT 'draft',
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
}

$errors = [];
$form = [
    'id' => 0,
    'title' => '',
    'goal' => '',
    'difficulty' => 'Beginner',
    'duration_weeks' => 4,
    'days_per_week' => 3,
    'description' => '',
    'status' => 'draft',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $planId = (int) ($_POST['plan_id'] ?? 0);

        $form = [
            'id' => $planId,
            'title' => trim((string) ($_POST['title'] ?? '')),
            'goal' => trim((string) ($_POST['goal'] ?? '')),
            'difficulty' => trim((string) ($_POST['difficulty'] ?? 'Beginner')),
            'duration_weeks' => (int) ($_POST['duration_weeks'] ?? 0),
            'days_per_week' => (int) ($_POST['days_per_week'] ?? 0),
            'description' => trim((string) ($_POST['description'] ?? '')),
            'status' => trim((string) ($_POST['status'] ?? 'draft')),
        ];

        $allowedDifficulty = ['Beginner', 'Intermediate', 'Advanced'];
        $allowedStatus = ['active', 'draft', 'inactive'];

        if ($form['title'] === '') {
            $errors[] = 'Workout plan title is required.';
        }

        if ($form['goal'] === '') {
            $errors[] = 'Goal is required.';
        }

        if (!in_array($form['difficulty'], $allowedDifficulty, true)) {
            $errors[] = 'Invalid difficulty selected.';
        }

        if ($form['duration_weeks'] < 1 || $form['duration_weeks'] > 52) {
            $errors[] = 'Duration must be between 1 and 52 weeks.';
        }

        if ($form['days_per_week'] < 1 || $form['days_per_week'] > 7) {
            $errors[] = 'Days per week must be between 1 and 7.';
        }

        if (!in_array($form['status'], $allowedStatus, true)) {
            $errors[] = 'Invalid status selected.';
        }

        if (!$errors) {
            if ($planId > 0) {
                $stmt = $pdo->prepare("
                    UPDATE workout_plans
                    SET title = :title,
                        goal = :goal,
                        difficulty = :difficulty,
                        duration_weeks = :duration_weeks,
                        days_per_week = :days_per_week,
                        description = :description,
                        status = :status
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':title' => $form['title'],
                    ':goal' => $form['goal'],
                    ':difficulty' => $form['difficulty'],
                    ':duration_weeks' => $form['duration_weeks'],
                    ':days_per_week' => $form['days_per_week'],
                    ':description' => $form['description'],
                    ':status' => $form['status'],
                    ':id' => $planId,
                ]);

                set_flash('success', 'Workout plan updated successfully.');
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO workout_plans
                    (title, goal, difficulty, duration_weeks, days_per_week, description, status, created_by)
                    VALUES
                    (:title, :goal, :difficulty, :duration_weeks, :days_per_week, :description, :status, :created_by)
                ");
                $stmt->execute([
                    ':title' => $form['title'],
                    ':goal' => $form['goal'],
                    ':difficulty' => $form['difficulty'],
                    ':duration_weeks' => $form['duration_weeks'],
                    ':days_per_week' => $form['days_per_week'],
                    ':description' => $form['description'],
                    ':status' => $form['status'],
                    ':created_by' => (int) ($user['id'] ?? 0),
                ]);

                set_flash('success', 'Workout plan added successfully.');
            }

            back_to_page();
        }
    }

    if ($action === 'delete') {
        $planId = (int) ($_POST['plan_id'] ?? 0);

        if ($planId > 0) {
            $stmt = $pdo->prepare("DELETE FROM workout_plans WHERE id = :id");
            $stmt->execute([':id' => $planId]);
            set_flash('success', 'Workout plan deleted successfully.');
        }

        back_to_page();
    }

    if ($action === 'toggle_status') {
        $planId = (int) ($_POST['plan_id'] ?? 0);

        if ($planId > 0) {
            // Get current status
            $stmt = $pdo->prepare("SELECT status FROM workout_plans WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $planId]);
            $currentStatus = $stmt->fetchColumn();

            if ($currentStatus) {
                // Toggle between active and draft
                $newStatus = ($currentStatus === 'active') ? 'draft' : 'active';

                $stmt = $pdo->prepare("UPDATE workout_plans SET status = :status WHERE id = :id");
                $stmt->execute([
                    ':status' => $newStatus,
                    ':id' => $planId
                ]);

                $statusText = ucfirst($newStatus);
                set_flash('success', "Workout plan status changed to {$statusText}.");
            }
        }

        back_to_page();
    }
}

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];

    if ($editId > 0) {
        $stmt = $pdo->prepare("SELECT * FROM workout_plans WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $editId]);
        $editPlan = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($editPlan) {
            $form = [
                'id' => (int) $editPlan['id'],
                'title' => (string) $editPlan['title'],
                'goal' => (string) $editPlan['goal'],
                'difficulty' => (string) $editPlan['difficulty'],
                'duration_weeks' => (int) $editPlan['duration_weeks'],
                'days_per_week' => (int) $editPlan['days_per_week'],
                'description' => (string) ($editPlan['description'] ?? ''),
                'status' => (string) $editPlan['status'],
            ];
        }
    }
}

$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_count,
        SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) AS inactive_count
    FROM workout_plans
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

if ($creatorField !== null) {
    $plansSql = "
        SELECT wp.*, {$creatorField} AS creator_name
        FROM workout_plans wp
        LEFT JOIN users u ON u.id = wp.created_by
        ORDER BY wp.created_at DESC, wp.id DESC
    ";
} else {
    $plansSql = "
        SELECT wp.*, CONCAT('Admin #', wp.created_by) AS creator_name
        FROM workout_plans wp
        ORDER BY wp.created_at DESC, wp.id DESC
    ";
}

$plansStmt = $pdo->query($plansSql);
$plans = $plansStmt->fetchAll(PDO::FETCH_ASSOC);

$success = get_flash('success');
$adminName = trim((string) ($user['full_name'] ?? $user['name'] ?? 'Admin'));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Workout Plans - GymFitness</title>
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
        
        /* Horizontal layout for workout plans form */
        .dashboard-main .admin-panels-grid:has(form.form-grid) {
            grid-template-columns: 1fr !important;
            gap: 30px !important;
        }
        
        .dashboard-main .form-grid {
            display: grid !important;
            grid-template-columns: 1fr 1fr !important;
            gap: 20px 16px !important;
        }
        
        .dashboard-main .form-grid .auth-field {
            margin-bottom: 0 !important;
        }
        
        .dashboard-main .form-grid .auth-field label {
            font-size: 12px !important;
            font-weight: 600 !important;
            margin-bottom: 6px !important;
            display: block !important;
        }
        
        .dashboard-main .form-grid .auth-field input,
        .dashboard-main .form-grid .auth-field select,
        .dashboard-main .form-grid .auth-field textarea {
            padding: 12px 16px !important;
            font-size: 14px !important;
            border-radius: 8px !important;
            min-height: 44px !important;
            width: 100% !important;
        }
        
        .dashboard-main .form-grid .auth-field textarea {
            min-height: 90px !important;
        }
        
        /* Make textarea span full width */
        .dashboard-main .form-grid .auth-field:has(textarea) {
            grid-column: 1 / -1 !important;
        }
        
        .dashboard-main .form-grid .inline-actions {
            grid-column: 1 / -1 !important;
            margin-top: 20px !important;
            padding-top: 20px !important;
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
            .dashboard-main .form-grid {
                grid-template-columns: 1fr !important;
            }
            
            .dashboard-main .admin-stats-grid {
                grid-template-columns: repeat(2, 1fr) !important;
            }
        }
        
        @media (max-width: 480px) {
            .dashboard-main .admin-stats-grid {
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
                        <a href="<?= e(url_for('admin/workout_plans.php')) ?>" class="admin-nav-item active">
                            💪 Workout Plans
                        </a>
                        <a href="<?= e(url_for('admin/class_schedule.php')) ?>" class="admin-nav-item">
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

        <!-- Admin Main Content -->
        <main class="dashboard-main">
            <!-- Admin Content Area -->
            <div class="admin-content">
            <section class="admin-hero-panel">
                <div>
                    <span class="eyebrow">Workout Plan Management</span>
                    <h1>Manage Workout Plans</h1>
                    <p class="muted">
                        Create, update, organize, and remove training programs for your gym members while keeping the
                        same admin dashboard layout.
                    </p>

                    <div class="inline-actions" style="margin-top:18px;">
                        <a href="<?= e(url_for('admin/admin_dashboard.php')) ?>" class="btn btn-secondary">Back to
                            Dashboard</a>
                    </div>
                </div>

                <div class="admin-hero-card">
                    <span>Admin User</span>
                    <strong>
                        <?= e($adminName) ?>
                    </strong>
                    <small>Build workout programs for weight loss, muscle gain, strength, and endurance.</small>
                </div>
            </section>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <?= e($success) ?>
                </div>
            <?php endif; ?>

            <?php if ($errors): ?>
                <div class="alert alert-error">
                    <ul style="margin:0; padding-left:18px;">
                        <?php foreach ($errors as $error): ?>
                            <li>
                                <?= e($error) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <section class="admin-stats-grid">
                <div class="admin-stat-tile">
                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                        <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #3b82f6, #2563eb); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                            📋
                        </div>
                        <span>Total Plans</span>
                    </div>
                    <strong>
                        <?= (int) $stats['total'] ?>
                    </strong>
                    <small>All workout plans in the system</small>
                </div>

                <div class="admin-stat-tile">
                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                        <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #22c55e, #16a34a); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                            ✅
                        </div>
                        <span>Active Plans</span>
                    </div>
                    <strong>
                        <?= (int) $stats['active_count'] ?>
                    </strong>
                    <small>Plans available for use</small>
                </div>

                <div class="admin-stat-tile">
                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                        <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #f59e0b, #d97706); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                            📝
                        </div>
                        <span>Draft Plans</span>
                    </div>
                    <strong>
                        <?= (int) $stats['draft_count'] ?>
                    </strong>
                    <small>Plans still being prepared</small>
                </div>

                <div class="admin-stat-tile">
                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                        <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #6b7280, #4b5563); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                            📦
                        </div>
                        <span>Inactive Plans</span>
                    </div>
                    <strong>
                        <?= (int) $stats['inactive_count'] ?>
                    </strong>
                    <small>Archived or paused plans</small>
                </div>
            </section>

            <section class="admin-panels-grid">
                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>
                            <?= $form['id'] > 0 ? 'Edit Workout Plan' : 'Add Workout Plan' ?>
                        </h2>
                    </div>

                    <form method="POST" class="form-grid">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="plan_id" value="<?= (int) $form['id'] ?>">

                        <div class="auth-field">
                            <label for="title">Plan Title</label>
                            <input type="text" id="title" name="title" value="<?= e($form['title']) ?>" required>
                        </div>

                        <div class="auth-field">
                            <label for="goal">Goal</label>
                            <input type="text" id="goal" name="goal" value="<?= e($form['goal']) ?>"
                                placeholder="Weight Loss / Muscle Gain / Strength" required>
                        </div>

                        <div class="auth-row">
                            <div class="auth-field">
                                <label for="difficulty">Difficulty</label>
                                <select id="difficulty" name="difficulty">
                                    <option value="Beginner" <?= $form['difficulty'] === 'Beginner' ? 'selected' : '' ?>
                                        >Beginner</option>
                                    <option value="Intermediate" <?= $form['difficulty'] === 'Intermediate' ? 'selected' : '' ?>>Intermediate</option>
                                    <option value="Advanced" <?= $form['difficulty'] === 'Advanced' ? 'selected' : '' ?>
                                        >Advanced</option>
                                </select>
                            </div>

                            <div class="auth-field">
                                <label for="status">Status</label>
                                <select id="status" name="status">
                                    <option value="draft" <?= $form['status'] === 'draft' ? 'selected' : '' ?>>Draft
                                    </option>
                                    <option value="active" <?= $form['status'] === 'active' ? 'selected' : '' ?>>Active
                                    </option>
                                    <option value="inactive" <?= $form['status'] === 'inactive' ? 'selected' : '' ?>
                                        >Inactive</option>
                                </select>
                            </div>
                        </div>

                        <div class="auth-row">
                            <div class="auth-field">
                                <label for="duration_weeks">Duration (Weeks)</label>
                                <input type="number" id="duration_weeks" name="duration_weeks" min="1" max="52"
                                    value="<?= (int) $form['duration_weeks'] ?>" required>
                            </div>

                            <div class="auth-field">
                                <label for="days_per_week">Days Per Week</label>
                                <input type="number" id="days_per_week" name="days_per_week" min="1" max="7"
                                    value="<?= (int) $form['days_per_week'] ?>" required>
                            </div>
                        </div>

                        <div class="auth-field">
                            <label for="description">Description</label>
                            <textarea id="description" name="description"><?= e($form['description']) ?></textarea>
                        </div>

                        <div class="inline-actions">
                            <button type="submit" class="btn btn-primary">
                                <?= $form['id'] > 0 ? 'Update Plan' : 'Save Plan' ?>
                            </button>

                            <?php if ($form['id'] > 0): ?>
                                <a href="<?= e(url_for('admin/workout_plans.php')) ?>" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>All Workout Plans</h2>
                    </div>

                    <?php if (!$plans): ?>
                        <div class="empty-state">No workout plans yet.</div>
                    <?php else: ?>
                        <div class="payment-table-wrap">
                            <table class="payment-table">
                                <thead>
                                    <tr>
                                        <th>Plan</th>
                                        <th>Goal</th>
                                        <th>Difficulty</th>
                                        <th>Schedule</th>
                                        <th>Status</th>
                                        <th>Created By</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($plans as $plan): ?>
                                        <tr>
                                            <td>
                                                <strong>
                                                    <?= e($plan['title']) ?>
                                                </strong><br>
                                                <span class="muted">
                                                    <?= e(mb_strimwidth((string) ($plan['description'] ?? ''), 0, 80, '...')) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?= e($plan['goal']) ?>
                                            </td>
                                            <td>
                                                <?= e($plan['difficulty']) ?>
                                            </td>
                                            <td>
                                                <?= (int) $plan['duration_weeks'] ?> weeks<br>
                                                <span class="muted">
                                                    <?= (int) $plan['days_per_week'] ?> days/week
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge <?= e((string) $plan['status']) ?>">
                                                    <?= ucfirst(e((string) $plan['status'])) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?= e($plan['creator_name'] ?? ('Admin #' . (int) $plan['created_by'])) ?>
                                            </td>
                                            <td>
                                                <div class="inline-actions">
                                                    <a href="<?= e(url_for('admin/workout_plans.php')) . '?edit=' . (int) $plan['id'] ?>"
                                                        class="btn btn-secondary">Edit</a>

                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="plan_id" value="<?= (int) $plan['id'] ?>">
                                                        <button type="submit" class="btn btn-secondary">
                                                            <?= $plan['status'] === 'active' ? 'Set Draft' : 'Set Active' ?>
                                                        </button>
                                                    </form>

                                                    <form method="POST" onsubmit="return confirm('Delete this workout plan?');">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="plan_id" value="<?= (int) $plan['id'] ?>">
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
                </div>
            </section>
        </main>
    </div>
</body>

</html>
