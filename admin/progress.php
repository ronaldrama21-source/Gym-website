<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../functions.php';

require_admin();

$pdo = db();
$user = current_user();

function back_to_page(array $params = []): never
{
    $url = url_for('admin/progress.php');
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

function badge_class_for_result(string $status): string
{
    return match ($status) {
        'improving' => 'green',
        'stable' => 'pending',
        'needs_attention' => 'red',
        'completed' => 'approved',
        default => 'gray',
    };
}

if (!table_exists($pdo, 'member_progress')) {
    $pdo->exec("
        CREATE TABLE member_progress (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            current_weight DECIMAL(6,2) DEFAULT NULL,
            target_weight DECIMAL(6,2) DEFAULT NULL,
            body_fat DECIMAL(5,2) DEFAULT NULL,
            bmi DECIMAL(5,2) DEFAULT NULL,
            goal VARCHAR(150) DEFAULT NULL,
            result_status ENUM('improving','stable','needs_attention','completed') NOT NULL DEFAULT 'stable',
            progress_notes TEXT DEFAULT NULL,
            recorded_at DATE NOT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
}

$usersTable = table_exists($pdo, 'users') ? 'users' : null;
$userDisplayExpr = "'Unknown Member'";

if ($usersTable !== null) {
    if (column_exists($pdo, 'users', 'full_name')) {
        $userDisplayExpr = "u.full_name";
    } elseif (column_exists($pdo, 'users', 'name')) {
        $userDisplayExpr = "u.name";
    } elseif (column_exists($pdo, 'users', 'username')) {
        $userDisplayExpr = "u.username";
    } elseif (column_exists($pdo, 'users', 'email')) {
        $userDisplayExpr = "u.email";
    }
}

$memberOptions = [];
if ($usersTable !== null) {
    try {
        if (column_exists($pdo, 'users', 'role')) {
            $stmt = $pdo->query("
                SELECT
                    u.id,
                    {$userDisplayExpr} AS display_name
                FROM users u
                WHERE LOWER(TRIM(COALESCE(u.role, 'user'))) IN ('user', 'member')
                ORDER BY display_name ASC
            ");
        } else {
            $stmt = $pdo->query("
                SELECT
                    u.id,
                    {$userDisplayExpr} AS display_name
                FROM users u
                ORDER BY display_name ASC
            ");
        }
        $memberOptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $memberOptions = [];
    }
}

$errors = [];
$form = [
    'id' => 0,
    'user_id' => '',
    'current_weight' => '',
    'target_weight' => '',
    'body_fat' => '',
    'bmi' => '',
    'goal' => '',
    'result_status' => 'stable',
    'progress_notes' => '',
    'recorded_at' => date('Y-m-d'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $progressId = (int) ($_POST['progress_id'] ?? 0);

        $form = [
            'id' => $progressId,
            'user_id' => trim((string) ($_POST['user_id'] ?? '')),
            'current_weight' => trim((string) ($_POST['current_weight'] ?? '')),
            'target_weight' => trim((string) ($_POST['target_weight'] ?? '')),
            'body_fat' => trim((string) ($_POST['body_fat'] ?? '')),
            'bmi' => trim((string) ($_POST['bmi'] ?? '')),
            'goal' => trim((string) ($_POST['goal'] ?? '')),
            'result_status' => trim((string) ($_POST['result_status'] ?? 'stable')),
            'progress_notes' => trim((string) ($_POST['progress_notes'] ?? '')),
            'recorded_at' => trim((string) ($_POST['recorded_at'] ?? date('Y-m-d'))),
        ];

        $allowedStatuses = ['improving', 'stable', 'needs_attention', 'completed'];

        if ($form['user_id'] === '' || !ctype_digit($form['user_id'])) {
            $errors[] = 'Please select a member.';
        }

        if ($form['recorded_at'] === '') {
            $errors[] = 'Recorded date is required.';
        }

        if (!in_array($form['result_status'], $allowedStatuses, true)) {
            $errors[] = 'Invalid result status selected.';
        }

        foreach (['current_weight', 'target_weight', 'body_fat', 'bmi'] as $numericField) {
            if ($form[$numericField] !== '' && !is_numeric($form[$numericField])) {
                $errors[] = ucfirst(str_replace('_', ' ', $numericField)) . ' must be a valid number.';
            }
        }

        if (!$errors) {
            $data = [
                ':user_id' => (int) $form['user_id'],
                ':current_weight' => $form['current_weight'] !== '' ? (float) $form['current_weight'] : null,
                ':target_weight' => $form['target_weight'] !== '' ? (float) $form['target_weight'] : null,
                ':body_fat' => $form['body_fat'] !== '' ? (float) $form['body_fat'] : null,
                ':bmi' => $form['bmi'] !== '' ? (float) $form['bmi'] : null,
                ':goal' => $form['goal'] !== '' ? $form['goal'] : null,
                ':result_status' => $form['result_status'],
                ':progress_notes' => $form['progress_notes'] !== '' ? $form['progress_notes'] : null,
                ':recorded_at' => $form['recorded_at'],
            ];

            if ($progressId > 0) {
                $stmt = $pdo->prepare("
                    UPDATE member_progress
                    SET user_id = :user_id,
                        current_weight = :current_weight,
                        target_weight = :target_weight,
                        body_fat = :body_fat,
                        bmi = :bmi,
                        goal = :goal,
                        result_status = :result_status,
                        progress_notes = :progress_notes,
                        recorded_at = :recorded_at
                    WHERE id = :id
                ");
                $stmt->execute($data + [':id' => $progressId]);
                set_flash('success', 'Progress record updated successfully.');
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO member_progress
                    (user_id, current_weight, target_weight, body_fat, bmi, goal, result_status, progress_notes, recorded_at, created_by)
                    VALUES
                    (:user_id, :current_weight, :target_weight, :body_fat, :bmi, :goal, :result_status, :progress_notes, :recorded_at, :created_by)
                ");
                $stmt->execute($data + [':created_by' => (int) ($user['id'] ?? 0)]);
                set_flash('success', 'Progress record added successfully.');
            }

            back_to_page();
        }
    }

    if ($action === 'delete') {
        $progressId = (int) ($_POST['progress_id'] ?? 0);

        if ($progressId > 0) {
            $stmt = $pdo->prepare("DELETE FROM member_progress WHERE id = :id");
            $stmt->execute([':id' => $progressId]);
            set_flash('success', 'Progress record deleted successfully.');
        }

        back_to_page();
    }

    if ($action === 'set_status') {
        $progressId = (int) ($_POST['progress_id'] ?? 0);
        $newStatus = trim((string) ($_POST['new_status'] ?? ''));

        if ($progressId > 0 && in_array($newStatus, ['improving', 'stable', 'needs_attention', 'completed'], true)) {
            $stmt = $pdo->prepare("
                UPDATE member_progress
                SET result_status = :status
                WHERE id = :id
            ");
            $stmt->execute([
                ':status' => $newStatus,
                ':id' => $progressId,
            ]);
            set_flash('success', 'Result status updated.');
        }

        back_to_page();
    }
}

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];

    if ($editId > 0) {
        $stmt = $pdo->prepare("SELECT * FROM member_progress WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $editId]);
        $editItem = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($editItem) {
            $form = [
                'id' => (int) $editItem['id'],
                'user_id' => (string) $editItem['user_id'],
                'current_weight' => $editItem['current_weight'] !== null ? (string) $editItem['current_weight'] : '',
                'target_weight' => $editItem['target_weight'] !== null ? (string) $editItem['target_weight'] : '',
                'body_fat' => $editItem['body_fat'] !== null ? (string) $editItem['body_fat'] : '',
                'bmi' => $editItem['bmi'] !== null ? (string) $editItem['bmi'] : '',
                'goal' => (string) ($editItem['goal'] ?? ''),
                'result_status' => (string) $editItem['result_status'],
                'progress_notes' => (string) ($editItem['progress_notes'] ?? ''),
                'recorded_at' => (string) $editItem['recorded_at'],
            ];
        }
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));
$filterUserId = (int) ($_GET['user_id'] ?? 0);

$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(COALESCE(member_name, '') LIKE :q OR COALESCE(mp.goal, '') LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

if ($filterStatus !== '' && in_array($filterStatus, ['improving', 'stable', 'needs_attention', 'completed'], true)) {
    $where[] = "mp.result_status = :status";
    $params[':status'] = $filterStatus;
}

if ($filterUserId > 0) {
    $where[] = "mp.user_id = :user_id";
    $params[':user_id'] = $filterUserId;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN result_status = 'improving' THEN 1 ELSE 0 END) AS improving_count,
        SUM(CASE WHEN result_status = 'stable' THEN 1 ELSE 0 END) AS stable_count,
        SUM(CASE WHEN result_status = 'needs_attention' THEN 1 ELSE 0 END) AS attention_count,
        SUM(CASE WHEN result_status = 'completed' THEN 1 ELSE 0 END) AS completed_count
    FROM member_progress
");
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [
    'total' => 0,
    'improving_count' => 0,
    'stable_count' => 0,
    'attention_count' => 0,
    'completed_count' => 0,
];

$creatorField = null;
if ($usersTable !== null) {
    if (column_exists($pdo, 'users', 'full_name')) {
        $creatorField = 'creator.full_name';
    } elseif (column_exists($pdo, 'users', 'name')) {
        $creatorField = 'creator.name';
    } elseif (column_exists($pdo, 'users', 'username')) {
        $creatorField = 'creator.username';
    } elseif (column_exists($pdo, 'users', 'email')) {
        $creatorField = 'creator.email';
    }
}

if ($usersTable !== null) {
    $sql = "
        SELECT
            mp.*,
            {$userDisplayExpr} AS member_name,
            " . ($creatorField !== null ? "{$creatorField}" : "CONCAT('Admin #', mp.created_by)") . " AS creator_name
        FROM member_progress mp
        LEFT JOIN users u ON u.id = mp.user_id
        LEFT JOIN users creator ON creator.id = mp.created_by
        {$whereSql}
        ORDER BY mp.recorded_at DESC, mp.id DESC
    ";
} else {
    $sql = "
        SELECT
            mp.*,
            CONCAT('Member #', mp.user_id) AS member_name,
            CONCAT('Admin #', mp.created_by) AS creator_name
        FROM member_progress mp
        {$whereSql}
        ORDER BY mp.recorded_at DESC, mp.id DESC
    ";
}

$progressStmt = $pdo->prepare($sql);
$progressStmt->execute($params);
$progressRows = $progressStmt->fetchAll(PDO::FETCH_ASSOC);

$success = get_flash('success');
$adminName = trim((string) ($user['full_name'] ?? $user['name'] ?? 'Admin'));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Progress - GymFitness</title>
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
        
        /* Clean horizontal layout for progress form - FIXED */
        .dashboard-main .admin-panels-grid:has(form.form-grid) {
            grid-template-columns: 1fr !important;
            gap: 30px !important;
        }
        
        .dashboard-main .form-grid {
            display: grid !important;
            grid-template-columns: 1fr 1fr !important;
            gap: 20px 16px !important;
            align-items: start !important;
        }
        
        .dashboard-main .form-grid .auth-field {
            margin-bottom: 0 !important;
            display: flex !important;
            flex-direction: column !important;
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
            box-sizing: border-box !important;
        }
        
        .dashboard-main .form-grid .auth-field textarea {
            min-height: 90px !important;
            resize: vertical !important;
        }
        
        /* Force specific field positioning */
        .dashboard-main .form-grid .auth-field:nth-of-type(1) { /* Member */
            grid-column: 1 / -1 !important;
            grid-row: 1 !important;
        }
        
        .dashboard-main .form-grid .auth-field:nth-of-type(2) { /* Current Weight */
            grid-column: 1 !important;
            grid-row: 2 !important;
        }
        
        .dashboard-main .form-grid .auth-field:nth-of-type(3) { /* Target Weight */
            grid-column: 2 !important;
            grid-row: 2 !important;
        }
        
        .dashboard-main .form-grid .auth-field:nth-of-type(4) { /* Body Fat % */
            grid-column: 1 !important;
            grid-row: 3 !important;
        }
        
        .dashboard-main .form-grid .auth-field:nth-of-type(5) { /* BMI */
            grid-column: 2 !important;
            grid-row: 3 !important;
        }
        
        .dashboard-main .form-grid .auth-field:nth-of-type(6) { /* Result Status */
            grid-column: 1 !important;
            grid-row: 4 !important;
        }
        
        .dashboard-main .form-grid .auth-field:nth-of-type(7) { /* Recorded Date */
            grid-column: 2 !important;
            grid-row: 4 !important;
        }
        
        .dashboard-main .form-grid .auth-field:nth-of-type(8) { /* Goal */
            grid-column: 1 / -1 !important;
            grid-row: 5 !important;
        }
        
        .dashboard-main .form-grid .auth-field:nth-of-type(9) { /* Progress Notes */
            grid-column: 1 / -1 !important;
            grid-row: 6 !important;
        }
        
        .dashboard-main .form-grid .inline-actions {
            grid-column: 1 / -1 !important;
            grid-row: 7 !important;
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
            table-layout: fixed !important;
            width: 100% !important;
        }
        
        .dashboard-main .payment-table th {
            padding: 15px 12px !important;
            font-size: 12px !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
        }
        
        .dashboard-main .payment-table td {
            padding: 15px 12px !important;
            font-size: 14px !important;
            word-wrap: break-word !important;
            overflow-wrap: break-word !important;
        }
        
        .dashboard-main .admin-stats-grid {
            display: grid !important;
            grid-template-columns: repeat(5, 1fr) !important;
            gap: 20px !important;
            margin-bottom: 30px !important;
        }
        
        /* Responsive - stack on smaller screens */
        @media (max-width: 1200px) {
            .dashboard-main .admin-stats-grid {
                grid-template-columns: repeat(3, 1fr) !important;
            }
        }
        
        @media (max-width: 768px) {
            .dashboard-main .form-grid {
                grid-template-columns: 1fr !important;
            }
            
            .dashboard-main .form-grid .auth-field:nth-of-type(1),
            .dashboard-main .form-grid .auth-field:nth-of-type(2),
            .dashboard-main .form-grid .auth-field:nth-of-type(3),
            .dashboard-main .form-grid .auth-field:nth-of-type(4),
            .dashboard-main .form-grid .auth-field:nth-of-type(5),
            .dashboard-main .form-grid .auth-field:nth-of-type(6),
            .dashboard-main .form-grid .auth-field:nth-of-type(7),
            .dashboard-main .form-grid .auth-field:nth-of-type(8),
            .dashboard-main .form-grid .auth-field:nth-of-type(9) {
                grid-column: 1 !important;
                grid-row: auto !important;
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
                        <a href="<?= e(url_for('admin/workout_plans.php')) ?>" class="admin-nav-item">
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
                        <a href="<?= e(url_for('admin/progress.php')) ?>" class="admin-nav-item active">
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

        <!-- Modern Admin Main -->
        <main class="dashboard-main">
            <div class="admin-content">
            <section class="admin-hero-panel">

                <div>
                    <span class="eyebrow">Progress Management</span>
                    <h1>Member Progress Tracking</h1>
                    <p class="muted">
                        Monitor member fitness progress, track goals, weight changes, body metrics, and coaching notes. 
                        View detailed progress history and manage member achievements.
                    </p>

                    <div class="inline-actions" style="margin-top:18px;">
                        <a href="<?= e(url_for('admin/admin_dashboard.php')) ?>" class="btn btn-secondary">Back to Dashboard</a>
                        <button onclick="showProgressChart()" class="btn btn-primary">📊 View Analytics</button>
                    </div>
                </div>

                <div class="admin-hero-card">
                    <span>Admin User</span>
                    <strong><?= e($adminName) ?></strong>
                    <small>Track member fitness journeys, set goals, and monitor progress over time.</small>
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
                    <span>Total Records</span>
                    <strong><?= (int) $stats['total'] ?></strong>
                    <small>All progress entries</small>
                    <div class="stat-trend">📈 Active tracking</div>
                </div>
                <div class="admin-stat-tile" style="border-left: 4px solid #22c55e;">
                    <span>Improving</span>
                    <strong style="color: #22c55e;"><?= (int) $stats['improving_count'] ?></strong>
                    <small>Positive member results</small>
                    <div class="stat-trend">✅ Making progress</div>
                </div>
                <div class="admin-stat-tile" style="border-left: 4px solid #06b6d4;">
                    <span>Stable</span>
                    <strong style="color: #06b6d4;"><?= (int) $stats['stable_count'] ?></strong>
                    <small>Maintaining current status</small>
                    <div class="stat-trend">⚖️ Consistent</div>
                </div>
                <div class="admin-stat-tile" style="border-left: 4px solid #f59e0b;">
                    <span>Needs Attention</span>
                    <strong style="color: #f59e0b;"><?= (int) $stats['attention_count'] ?></strong>
                    <small>Members needing follow-up</small>
                    <div class="stat-trend">⚠️ Requires support</div>
                </div>
                <div class="admin-stat-tile" style="border-left: 4px solid #8b5cf6;">
                    <span>Completed</span>
                    <strong style="color: #8b5cf6;"><?= (int) $stats['completed_count'] ?></strong>
                    <small>Goals achieved</small>
                    <div class="stat-trend">🎉 Success stories</div>
                </div>
            </section>

            <section class="admin-panels-grid" style="margin-bottom:20px;">
                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Member Progress Overview</h2>
                        <div class="inline-actions">
                            <button onclick="refreshProgressData()" class="btn btn-secondary">🔄 Refresh</button>
                            <button onclick="showProgressChart()" class="btn btn-primary">📊 Analytics</button>
                        </div>
                    </div>

                    <!-- Quick Member Progress Summary -->
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 25px;">
                        <?php
                        // Get recent member progress summary
                        $recentProgressStmt = $pdo->prepare("
                            SELECT 
                                mp.user_id,
                                u.full_name as member_name,
                                COUNT(*) as total_records,
                                MAX(mp.recorded_at) as last_update,
                                mp.result_status as latest_status,
                                mp.current_weight,
                                mp.target_weight,
                                mp.goal
                            FROM member_progress mp
                            LEFT JOIN users u ON u.id = mp.user_id
                            WHERE mp.recorded_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                            GROUP BY mp.user_id
                            ORDER BY mp.recorded_at DESC
                            LIMIT 6
                        ");
                        $recentProgressStmt->execute();
                        $recentProgress = $recentProgressStmt->fetchAll(PDO::FETCH_ASSOC);
                        ?>
                        
                        <?php if (empty($recentProgress)): ?>
                            <div style="grid-column: 1 / -1; text-align: center; padding: 40px; color: #6b7280;">
                                <div style="font-size: 48px; margin-bottom: 16px;">📊</div>
                                <h3 style="color: #374151; margin: 0 0 8px 0;">No Recent Progress Data</h3>
                                <p style="margin: 0; font-size: 14px;">Member progress records will appear here once they start tracking their fitness journey.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($recentProgress as $member): ?>
                                <div style="background: #ffffff; border: 1px solid rgba(0,0,0,0.08); border-radius: 15px; padding: 20px; transition: all 0.2s ease; box-shadow: 0 2px 8px rgba(0,0,0,0.05);"
                                     onmouseover="this.style.boxShadow='0 6px 20px rgba(0,0,0,0.1)'; this.style.transform='translateY(-2px)'"
                                     onmouseout="this.style.boxShadow='0 2px 8px rgba(0,0,0,0.05)'; this.style.transform='translateY(0)'">
                                    
                                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 15px;">
                                        <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #22c55e, #16a34a); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 14px;">
                                            <?= e(strtoupper(substr((string) $member['member_name'], 0, 2))) ?>
                                        </div>
                                        <div>
                                            <h4 style="color: #111827; margin: 0; font-size: 16px;"><?= e((string) $member['member_name']) ?></h4>
                                            <div style="color: #6b7280; font-size: 12px;">Member ID: #<?= (int) $member['user_id'] ?></div>
                                        </div>
                                    </div>
                                    
                                    <div style="margin-bottom: 15px;">
                                        <div style="color: #6b7280; font-size: 12px; margin-bottom: 4px;">Current Goal:</div>
                                        <div style="color: #111827; font-weight: 600; font-size: 14px;">
                                            <?= e((string) ($member['goal'] ?: 'No goal set')) ?>
                                        </div>
                                    </div>
                                    
                                    <?php if ($member['current_weight'] && $member['target_weight']): ?>
                                        <div style="margin-bottom: 15px;">
                                            <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                                <span style="color: #6b7280; font-size: 12px;">Progress to Goal</span>
                                                <span style="color: #111827; font-size: 12px; font-weight: 600;">
                                                    <?= e((string) $member['current_weight']) ?>kg / <?= e((string) $member['target_weight']) ?>kg
                                                </span>
                                            </div>
                                            <?php 
                                            $current = (float) $member['current_weight'];
                                            $target = (float) $member['target_weight'];
                                            $progress = 0;
                                            if ($target < $current) {
                                                // Weight loss goal
                                                $progress = min(100, max(0, (($current - $target) / $current) * 100));
                                            } else {
                                                // Weight gain goal  
                                                $progress = min(100, max(0, (($current / $target) * 100)));
                                            }
                                            ?>
                                            <div style="background: rgba(0, 0, 0, 0.08); height: 8px; border-radius: 4px; overflow: hidden;">
                                                <div style="background: linear-gradient(90deg, #22c55e, #16a34a); height: 100%; width: <?= (int) $progress ?>%; transition: width 0.3s ease;"></div>
                                            </div>
                                            <div style="color: #22c55e; font-size: 11px; font-weight: 600; margin-top: 4px;"><?= (int) $progress ?>% to goal</div>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                                        <span class="badge <?= e(badge_class_for_result((string) $member['latest_status'])) ?>" style="font-size: 10px;">
                                            <?= e(ucwords(str_replace('_', ' ', (string) $member['latest_status']))) ?>
                                        </span>
                                        <div style="color: #9db0c3; font-size: 11px;">
                                            <?= (int) $member['total_records'] ?> record(s)
                                        </div>
                                    </div>
                                    
                                    <div style="display: flex; gap: 8px;">
                                        <button onclick="viewMemberHistory(<?= (int) $member['user_id'] ?>)" 
                                                style="flex: 1; background: rgba(6, 182, 212, 0.2); color: #06b6d4; border: none; padding: 8px 12px; border-radius: 6px; font-size: 12px; cursor: pointer; font-weight: 600;">
                                            📈 View History
                                        </button>
                                        <button onclick="addProgressRecord(<?= (int) $member['user_id'] ?>)" 
                                                style="background: rgba(34, 197, 94, 0.2); color: #22c55e; border: none; padding: 8px 12px; border-radius: 6px; font-size: 12px; cursor: pointer; font-weight: 600;">
                                            ➕
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Search & Filter Progress</h2>
                    </div>

                    <form method="GET" style="display: flex; gap: 20px; align-items: end; flex-wrap: wrap;">
                        <div class="auth-field" style="flex: 1; min-width: 200px; margin-bottom: 0;">
                            <label for="user_id_filter" style="display: block; margin-bottom: 8px; color: #374151; font-weight: 600; font-size: 12px;">Select Member</label>
                            <select id="user_id_filter" name="user_id" style="width: 100%; padding: 12px; background: #f8fafc; border: 1px solid rgba(0,0,0,0.12); border-radius: 8px; color: #111827; font-size: 14px;">
                                <option value="">All Members</option>
                                <?php foreach ($memberOptions as $member): ?>
                                    <option value="<?= (int) $member['id'] ?>" <?= $filterUserId === (int) $member['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $member['display_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="auth-field" style="flex: 1; min-width: 200px; margin-bottom: 0;">
                            <label for="q" style="display: block; margin-bottom: 8px; color: #374151; font-weight: 600; font-size: 12px;">Search Text</label>
                            <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Search by name or goal" style="width: 100%; padding: 12px; background: #f8fafc; border: 1px solid rgba(0,0,0,0.12); border-radius: 8px; color: #111827; font-size: 14px;">
                        </div>

                        <div class="auth-field" style="flex: 1; min-width: 180px; margin-bottom: 0;">
                            <label for="status_filter" style="display: block; margin-bottom: 8px; color: #374151; font-weight: 600; font-size: 12px;">Status Filter</label>
                            <select id="status_filter" name="status" style="width: 100%; padding: 12px; background: #f8fafc; border: 1px solid rgba(0,0,0,0.12); border-radius: 8px; color: #111827; font-size: 14px;">
                                <option value="">All Status</option>
                                <option value="improving" <?= $filterStatus === 'improving' ? 'selected' : '' ?>>Improving</option>
                                <option value="stable" <?= $filterStatus === 'stable' ? 'selected' : '' ?>>Stable</option>
                                <option value="needs_attention" <?= $filterStatus === 'needs_attention' ? 'selected' : '' ?>>Needs Attention</option>
                                <option value="completed" <?= $filterStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
                            </select>
                        </div>

                        <div style="display: flex; gap: 12px; flex-shrink: 0;">
                            <button type="submit" style="background: linear-gradient(135deg, #22c55e, #16a34a); color: white; border: none; padding: 12px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 14px; white-space: nowrap;">Apply Filters</button>
                            <a href="<?= e(url_for('admin/progress.php')) ?>" style="background: rgba(107, 114, 128, 0.2); color: #9ca3af; border: none; padding: 12px 20px; border-radius: 8px; font-weight: 600; text-decoration: none; font-size: 14px; display: inline-flex; align-items: center; white-space: nowrap;">Reset All</a>
                        </div>
                    </form>
                </div>
            </section>

            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>Member Progress Records</h2>
                    <div class="inline-actions">
                        <button onclick="exportProgressData()" class="btn btn-secondary">📊 Export Data</button>
                        <button onclick="showBulkActions()" class="btn btn-secondary">⚡ Bulk Actions</button>
                    </div>
                </div>

                <?php if (!$progressRows): ?>
                    <div class="empty-state">
                        <div style="font-size: 48px; margin-bottom: 16px;">📊</div>
                        <h3>No Progress Records Found</h3>
                        <p>Start tracking member progress by adding their first progress record above.</p>
                    </div>
                <?php else: ?>
                    <div class="payment-table-wrap">
                        <table class="payment-table">
                            <thead>
                                <tr>
                                    <th style="width: 200px;">Member Details</th>
                                    <th style="width: 180px;">Current Progress</th>
                                    <th style="width: 120px;">Body Metrics</th>
                                    <th style="width: 200px;">Goal & Status</th>
                                    <th style="width: 140px;">Progress Timeline</th>
                                    <th style="width: 160px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($progressRows as $row): ?>
                                    <tr>
                                        <td style="vertical-align: top;">
                                            <div style="display: flex; align-items: center; gap: 12px;">
                                                <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #22c55e, #16a34a); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 14px; flex-shrink: 0;">
                                                    <?= e(strtoupper(substr((string) $row['member_name'], 0, 2))) ?>
                                                </div>
                                                <div style="min-width: 0;">
                                                    <strong style="color: #111827; font-size: 15px; display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e((string) $row['member_name']) ?></strong>
                                                    <div style="color: #6b7280; font-size: 12px; margin-top: 2px;">
                                                        Member ID: #<?= (int) $row['user_id'] ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td style="vertical-align: top;">
                                            <div style="display: grid; gap: 8px;">
                                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                                    <span style="color: #6b7280; font-size: 12px;">Current:</span>
                                                    <strong style="color: #111827;"><?= $row['current_weight'] !== null ? e((string) $row['current_weight']) . ' kg' : '—' ?></strong>
                                                </div>
                                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                                    <span style="color: #6b7280; font-size: 12px;">Target:</span>
                                                    <strong style="color: #6b7280;"><?= $row['target_weight'] !== null ? e((string) $row['target_weight']) . ' kg' : '—' ?></strong>
                                                </div>
                                                <?php if ($row['current_weight'] && $row['target_weight']): ?>
                                                    <?php 
                                                    $progress = 0;
                                                    $current = (float) $row['current_weight'];
                                                    $target = (float) $row['target_weight'];
                                                    if ($target < $current) {
                                                        // Weight loss goal
                                                        $progress = min(100, max(0, (($current - $target) / $current) * 100));
                                                    } else {
                                                        // Weight gain goal  
                                                        $progress = min(100, max(0, (($current / $target) * 100)));
                                                    }
                                                    ?>
                                                    <div style="margin-top: 8px;">
                                                        <div style="background: #f3f4f6; height: 6px; border-radius: 3px; overflow: hidden;">
                                                            <div style="background: linear-gradient(90deg, #22c55e, #16a34a); height: 100%; width: <?= (int) $progress ?>%; transition: width 0.3s ease;"></div>
                                                        </div>
                                                        <div style="color: #22c55e; font-size: 11px; font-weight: 600; margin-top: 4px; text-align: center;"><?= (int) $progress ?>% to goal</div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td style="vertical-align: top;">
                                            <div style="display: grid; gap: 6px;">
                                                <div style="display: flex; justify-content: space-between;">
                                                    <span style="color: #6b7280; font-size: 12px;">BMI:</span>
                                                    <span style="color: #111827; font-weight: 600;"><?= $row['bmi'] !== null ? e((string) $row['bmi']) : '—' ?></span>
                                                </div>
                                                <div style="display: flex; justify-content: space-between;">
                                                    <span style="color: #6b7280; font-size: 12px;">Body Fat:</span>
                                                    <span style="color: #111827; font-weight: 600;"><?= $row['body_fat'] !== null ? e((string) $row['body_fat']) . '%' : '—' ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td style="vertical-align: top;">
                                            <div style="margin-bottom: 8px;">
                                                <div style="color: #111827; font-weight: 600; font-size: 13px; margin-bottom: 8px; line-height: 1.3;">
                                                    <?= e(mb_strimwidth((string) ($row['goal'] ?: 'No goal set'), 0, 40, '...')) ?>
                                                </div>
                                                <span class="badge <?= e(badge_class_for_result((string) $row['result_status'])) ?>" style="display: inline-block;">
                                                    <?= e(ucwords(str_replace('_', ' ', (string) $row['result_status']))) ?>
                                                </span>
                                            </div>
                                            <?php if ($row['progress_notes']): ?>
                                                <div style="margin-top: 8px; padding: 8px; background: #f8fafc; border-radius: 6px; border-left: 3px solid #22c55e;">
                                                    <div style="color: #6b7280; font-size: 10px; font-weight: 600; margin-bottom: 2px;">COACH NOTES:</div>
                                                    <div style="color: #374151; font-size: 11px; line-height: 1.4;">
                                                        <?= e(mb_strimwidth((string) $row['progress_notes'], 0, 60, '...')) ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                            <div style="color: #111827; font-weight: 600; font-size: 14px;">
                                                <?= e(date('M d', strtotime((string) $row['recorded_at']))) ?>
                                            </div>
                                            <div style="color: #6b7280; font-size: 11px;">
                                                <?= e(date('Y', strtotime((string) $row['recorded_at']))) ?>
                                            </div>
                                            <div style="margin-top: 8px; color: #6b7280; font-size: 11px;">
                                                by <?= e(mb_strimwidth((string) ($row['creator_name'] ?? 'Admin'), 0, 15, '...')) ?>
                                            </div>
                                            <button onclick="viewMemberHistory(<?= (int) $row['user_id'] ?>)" 
                                                    style="margin-top: 8px; background: rgba(6, 182, 212, 0.1); color: #06b6d4; border: none; padding: 4px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">
                                                📈 History
                                            </button>
                                        </td>
                                        <td style="vertical-align: top;">
                                            <div style="display: flex; flex-direction: column; gap: 6px; align-items: stretch;">
                                                <a href="<?= e(url_for('admin/progress.php')) . '?edit=' . (int) $row['id'] ?>" 
                                                   class="btn btn-secondary" style="font-size: 12px; padding: 6px 12px; text-align: center; text-decoration: none;">✏️ Edit</a>
                                                
                                                <div style="display: flex; gap: 4px; flex-wrap: wrap; justify-content: center;">
                                                    <?php foreach (['improving', 'stable', 'needs_attention', 'completed'] as $statusOption): ?>
                                                        <?php if ($row['result_status'] !== $statusOption): ?>
                                                            <form method="POST" style="display: inline;">
                                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                                <input type="hidden" name="action" value="set_status">
                                                                <input type="hidden" name="progress_id" value="<?= (int) $row['id'] ?>">
                                                                <input type="hidden" name="new_status" value="<?= e($statusOption) ?>">
                                                                <button type="submit" class="btn btn-secondary" 
                                                                        style="font-size: 10px; padding: 4px 6px; <?= $statusOption === 'improving' ? 'background: rgba(34, 197, 94, 0.1); color: #22c55e;' : ($statusOption === 'needs_attention' ? 'background: rgba(245, 158, 11, 0.1); color: #f59e0b;' : '') ?>"
                                                                        title="Set status to <?= e(ucwords(str_replace('_', ' ', $statusOption))) ?>">
                                                                    <?php
                                                                    $statusIcons = [
                                                                        'improving' => '📈',
                                                                        'stable' => '⚖️', 
                                                                        'needs_attention' => '⚠️',
                                                                        'completed' => '✅'
                                                                    ];
                                                                    echo $statusIcons[$statusOption] ?? '';
                                                                    ?>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </div>
                                                
                                                <form method="POST" onsubmit="return confirm('Delete this progress record? This action cannot be undone.');" style="margin-top: 4px;">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="progress_id" value="<?= (int) $row['id'] ?>">
                                                    <button type="submit" class="btn btn-secondary" style="font-size: 12px; padding: 6px 12px; background: rgba(239, 68, 68, 0.1); color: #ef4444; width: 100%;">🗑️ Delete</button>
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

    <!-- Member Progress History Modal -->
    <div id="progressHistoryModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.8); z-index: 1000; backdrop-filter: blur(5px);">
        <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: #ffffff; border-radius: 15px; max-width: 800px; width: 90%; max-height: 90%; overflow-y: auto; box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);">
            <div style="padding: 30px; border-bottom: 1px solid #e5e5e5;">
                <h2 style="margin: 0; color: #1a1a1a; font-size: 24px;">Member Progress History</h2>
                <p style="margin: 8px 0 0 0; color: #6b7280;">Track progress over time</p>
            </div>
            <div id="progressHistoryContent" style="padding: 30px; color: #1a1a1a;">
                <!-- Progress history will be loaded here -->
            </div>
            <div style="padding: 20px 30px; border-top: 1px solid #e5e5e5; background: #f8f9fa; border-radius: 0 0 15px 15px; display: flex; gap: 10px; justify-content: flex-end;">
                <button onclick="closeProgressHistoryModal()" style="background: #6b7280; color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer;">
                    Close
                </button>
            </div>
        </div>
    </div>

    <!-- Progress Analytics Modal -->
    <div id="analyticsModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.8); z-index: 1000; backdrop-filter: blur(5px);">
        <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: #ffffff; border-radius: 15px; max-width: 900px; width: 95%; max-height: 90%; overflow-y: auto; box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);">
            <div style="padding: 30px; border-bottom: 1px solid #e5e5e5;">
                <h2 style="margin: 0; color: #1a1a1a; font-size: 24px;">📊 Progress Analytics</h2>
                <p style="margin: 8px 0 0 0; color: #6b7280;">Overview of member progress trends</p>
            </div>
            <div id="analyticsContent" style="padding: 30px; color: #1a1a1a;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px;">
                    <div style="text-align: center; padding: 20px; background: #f8f9fa; border-radius: 12px;">
                        <div style="font-size: 32px; color: #22c55e; font-weight: bold;"><?= (int) $stats['improving_count'] ?></div>
                        <div style="color: #6b7280; font-size: 14px;">Members Improving</div>
                    </div>
                    <div style="text-align: center; padding: 20px; background: #f8f9fa; border-radius: 12px;">
                        <div style="font-size: 32px; color: #f59e0b; font-weight: bold;"><?= (int) $stats['attention_count'] ?></div>
                        <div style="color: #6b7280; font-size: 14px;">Need Attention</div>
                    </div>
                    <div style="text-align: center; padding: 20px; background: #f8f9fa; border-radius: 12px;">
                        <div style="font-size: 32px; color: #8b5cf6; font-weight: bold;"><?= (int) $stats['completed_count'] ?></div>
                        <div style="color: #6b7280; font-size: 14px;">Goals Completed</div>
                    </div>
                </div>
                
                <div style="background: #f8f9fa; padding: 20px; border-radius: 12px; margin-bottom: 20px;">
                    <h3 style="margin: 0 0 15px 0; color: #1a1a1a;">Success Rate</h3>
                    <?php 
                    $totalActive = (int) $stats['improving_count'] + (int) $stats['stable_count'] + (int) $stats['attention_count'];
                    $successRate = $totalActive > 0 ? round(((int) $stats['improving_count'] / $totalActive) * 100) : 0;
                    ?>
                    <div style="background: #e5e7eb; height: 12px; border-radius: 6px; overflow: hidden; margin-bottom: 10px;">
                        <div style="background: linear-gradient(90deg, #22c55e, #16a34a); height: 100%; width: <?= $successRate ?>%; transition: width 0.3s ease;"></div>
                    </div>
                    <div style="color: #6b7280; font-size: 14px;"><?= $successRate ?>% of active members are improving</div>
                </div>
                
                <div style="background: #f8f9fa; padding: 20px; border-radius: 12px;">
                    <h3 style="margin: 0 0 15px 0; color: #1a1a1a;">Quick Insights</h3>
                    <ul style="margin: 0; padding-left: 20px; color: #6b7280; line-height: 1.6;">
                        <li>Total members being tracked: <strong><?= (int) $stats['total'] ?></strong></li>
                        <li>Members showing improvement: <strong style="color: #22c55e;"><?= (int) $stats['improving_count'] ?></strong></li>
                        <li>Members maintaining stability: <strong style="color: #06b6d4;"><?= (int) $stats['stable_count'] ?></strong></li>
                        <li>Members needing support: <strong style="color: #f59e0b;"><?= (int) $stats['attention_count'] ?></strong></li>
                        <li>Completed goals: <strong style="color: #8b5cf6;"><?= (int) $stats['completed_count'] ?></strong></li>
                    </ul>
                </div>
            </div>
            <div style="padding: 20px 30px; border-top: 1px solid #e5e5e5; background: #f8f9fa; border-radius: 0 0 15px 15px; display: flex; gap: 10px; justify-content: flex-end;">
                <button onclick="closeAnalyticsModal()" style="background: #6b7280; color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer;">
                    Close
                </button>
            </div>
        </div>
    </div>

    <style>
        /* Enhanced styling for progress management */
        .stat-trend {
            margin-top: 8px;
            font-size: 11px;
            color: #6b7280;
            font-weight: 500;
        }
        
        .admin-stat-tile {
            position: relative;
            transition: all 0.2s ease;
        }
        
        .admin-stat-tile:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }
        
        .payment-table tbody tr {
            transition: all 0.2s ease;
        }
        
        .payment-table tbody tr:hover {
            background: rgba(34, 197, 94, 0.02);
            transform: translateX(2px);
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6b7280;
        }
        
        .empty-state h3 {
            color: #374151;
            margin: 0 0 8px 0;
            font-size: 18px;
        }
        
        .empty-state p {
            margin: 0;
            font-size: 14px;
        }
        
        /* Progress bar animations */
        @keyframes progressFill {
            from { width: 0%; }
            to { width: var(--progress-width); }
        }
        
        .progress-bar {
            animation: progressFill 1s ease-out;
        }
        
        /* Responsive improvements */
        @media (max-width: 768px) {
            .payment-table th,
            .payment-table td {
                padding: 12px 8px !important;
                font-size: 12px !important;
            }
            
            .inline-actions {
                flex-direction: column !important;
                gap: 4px !important;
            }
            
            .btn {
                font-size: 11px !important;
                padding: 6px 10px !important;
            }
        }
    </style>

    <script>
        function viewMemberHistory(userId) {
            // This would typically fetch data via AJAX
            document.getElementById('progressHistoryContent').innerHTML = `
                <div style="text-align: center; padding: 40px;">
                    <div style="font-size: 48px; margin-bottom: 16px;">📊</div>
                    <h3>Member Progress History</h3>
                    <p style="color: #6b7280;">Detailed progress tracking for Member #${userId}</p>
                    <p style="color: #6b7280; font-size: 14px; margin-top: 20px;">
                        This feature would show a timeline of all progress records, weight changes, 
                        goal achievements, and coaching notes for this member.
                    </p>
                </div>
            `;
            document.getElementById('progressHistoryModal').style.display = 'block';
        }
        
        function closeProgressHistoryModal() {
            document.getElementById('progressHistoryModal').style.display = 'none';
        }
        
        function showProgressChart() {
            document.getElementById('analyticsModal').style.display = 'block';
        }
        
        function closeAnalyticsModal() {
            document.getElementById('analyticsModal').style.display = 'none';
        }
        
        function addProgressRecord(userId) {
            // Show a simple alert since the form has been removed
            alert(`To add progress for Member #${userId}, please use the Edit button in the progress table or contact the system administrator.`);
        }
        
        function refreshProgressData() {
            // Refresh the page to get latest data
            window.location.reload();
        }
        
        // Close modals when clicking outside
        document.getElementById('progressHistoryModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeProgressHistoryModal();
            }
        });
        
        document.getElementById('analyticsModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeAnalyticsModal();
            }
        });
        
        // Auto-calculate BMI when weight is entered (using average height of 170cm)
        document.addEventListener('DOMContentLoaded', function() {
            const weightInput = document.getElementById('current_weight');
            const bmiInput = document.getElementById('bmi');
            
            if (weightInput && bmiInput) {
                function calculateBMI() {
                    const weight = parseFloat(weightInput.value);
                    
                    if (weight > 0) {
                        // Using average height of 170cm (1.7m) for BMI calculation
                        const heightInMeters = 1.7;
                        const bmi = (weight / (heightInMeters * heightInMeters)).toFixed(1);
                        bmiInput.value = bmi;
                    }
                }
                
                weightInput.addEventListener('input', calculateBMI);
                
                // Calculate BMI on page load if value exists
                calculateBMI();
            }
        });
    </script>
</body>

</html>
