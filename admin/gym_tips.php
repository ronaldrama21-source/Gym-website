<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../functions.php';

require_admin();

$pdo = db();
$user = current_user();

function back_to_page(array $params = []): never
{
    $url = url_for('admin/gym_tips.php');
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

if (!table_exists($pdo, 'gym_tips')) {
    $pdo->exec("
        CREATE TABLE gym_tips (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(180) NOT NULL,
            category VARCHAR(100) DEFAULT NULL,
            target_goal VARCHAR(120) DEFAULT NULL,
            summary TEXT DEFAULT NULL,
            content LONGTEXT NOT NULL,
            status ENUM('published','draft','archived') NOT NULL DEFAULT 'draft',
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
}

$errors = [];
$form = [
    'id' => 0,
    'title' => '',
    'category' => '',
    'target_goal' => '',
    'summary' => '',
    'content' => '',
    'status' => 'draft',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $tipId = (int) ($_POST['tip_id'] ?? 0);

        $form = [
            'id' => $tipId,
            'title' => trim((string) ($_POST['title'] ?? '')),
            'category' => trim((string) ($_POST['category'] ?? '')),
            'target_goal' => trim((string) ($_POST['target_goal'] ?? '')),
            'summary' => trim((string) ($_POST['summary'] ?? '')),
            'content' => trim((string) ($_POST['content'] ?? '')),
            'status' => trim((string) ($_POST['status'] ?? 'draft')),
        ];

        $allowedStatus = ['published', 'draft', 'archived'];

        if ($form['title'] === '') {
            $errors[] = 'Tip title is required.';
        }

        if ($form['content'] === '') {
            $errors[] = 'Tip content is required.';
        }

        if (!in_array($form['status'], $allowedStatus, true)) {
            $errors[] = 'Invalid status selected.';
        }

        if (!$errors) {
            if ($tipId > 0) {
                $stmt = $pdo->prepare("
                    UPDATE gym_tips
                    SET title = :title,
                        category = :category,
                        target_goal = :target_goal,
                        summary = :summary,
                        content = :content,
                        status = :status
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':title' => $form['title'],
                    ':category' => $form['category'] !== '' ? $form['category'] : null,
                    ':target_goal' => $form['target_goal'] !== '' ? $form['target_goal'] : null,
                    ':summary' => $form['summary'] !== '' ? $form['summary'] : null,
                    ':content' => $form['content'],
                    ':status' => $form['status'],
                    ':id' => $tipId,
                ]);

                set_flash('success', 'Gym tip updated successfully.');
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO gym_tips
                    (title, category, target_goal, summary, content, status, created_by)
                    VALUES
                    (:title, :category, :target_goal, :summary, :content, :status, :created_by)
                ");
                $stmt->execute([
                    ':title' => $form['title'],
                    ':category' => $form['category'] !== '' ? $form['category'] : null,
                    ':target_goal' => $form['target_goal'] !== '' ? $form['target_goal'] : null,
                    ':summary' => $form['summary'] !== '' ? $form['summary'] : null,
                    ':content' => $form['content'],
                    ':status' => $form['status'],
                    ':created_by' => (int) ($user['id'] ?? 0),
                ]);

                set_flash('success', 'Gym tip created successfully.');
            }

            back_to_page();
        }
    }

    if ($action === 'delete') {
        $tipId = (int) ($_POST['tip_id'] ?? 0);

        if ($tipId > 0) {
            $stmt = $pdo->prepare("DELETE FROM gym_tips WHERE id = :id");
            $stmt->execute([':id' => $tipId]);
            set_flash('success', 'Gym tip deleted successfully.');
        }

        back_to_page();
    }

    if ($action === 'set_status') {
        $tipId = (int) ($_POST['tip_id'] ?? 0);
        $newStatus = trim((string) ($_POST['new_status'] ?? ''));

        if ($tipId > 0 && in_array($newStatus, ['published', 'draft', 'archived'], true)) {
            $stmt = $pdo->prepare("
                UPDATE gym_tips
                SET status = :status
                WHERE id = :id
            ");
            $stmt->execute([
                ':status' => $newStatus,
                ':id' => $tipId,
            ]);
            set_flash('success', 'Tip status updated.');
        }

        back_to_page();
    }
}

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];

    if ($editId > 0) {
        $stmt = $pdo->prepare("SELECT * FROM gym_tips WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $editId]);
        $editTip = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($editTip) {
            $form = [
                'id' => (int) $editTip['id'],
                'title' => (string) $editTip['title'],
                'category' => (string) ($editTip['category'] ?? ''),
                'target_goal' => (string) ($editTip['target_goal'] ?? ''),
                'summary' => (string) ($editTip['summary'] ?? ''),
                'content' => (string) ($editTip['content'] ?? ''),
                'status' => (string) $editTip['status'],
            ];
        }
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));

$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(gt.title LIKE :q OR gt.category LIKE :q OR gt.target_goal LIKE :q OR gt.summary LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

if ($filterStatus !== '' && in_array($filterStatus, ['published', 'draft', 'archived'], true)) {
    $where[] = "gt.status = :status";
    $params[':status'] = $filterStatus;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published_count,
        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_count,
        SUM(CASE WHEN status = 'archived' THEN 1 ELSE 0 END) AS archived_count
    FROM gym_tips
");
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [
    'total' => 0,
    'published_count' => 0,
    'draft_count' => 0,
    'archived_count' => 0,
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
    $sql = "
        SELECT gt.*, {$creatorField} AS creator_name
        FROM gym_tips gt
        LEFT JOIN users u ON u.id = gt.created_by
        {$whereSql}
        ORDER BY gt.created_at DESC, gt.id DESC
    ";
} else {
    $sql = "
        SELECT gt.*, CONCAT('Admin #', gt.created_by) AS creator_name
        FROM gym_tips gt
        {$whereSql}
        ORDER BY gt.created_at DESC, gt.id DESC
    ";
}

$tipsStmt = $pdo->prepare($sql);
$tipsStmt->execute($params);
$tips = $tipsStmt->fetchAll(PDO::FETCH_ASSOC);

$success = get_flash('success');
$adminName = trim((string) ($user['full_name'] ?? $user['name'] ?? 'Admin'));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gym Tips - GymFitness</title>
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
        
        .dashboard-main .form-grid .auth-field textarea {
            min-height: 80px !important;
            resize: vertical !important;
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
                        <a href="<?= e(url_for('admin/progress.php')) ?>" class="admin-nav-item">
                            📊 Progress Tracking
                        </a>
                        <a href="<?= e(url_for('admin/payments.php')) ?>" class="admin-nav-item">
                            💰 Payments
                        </a>
                        <a href="<?= e(url_for('admin/gym_tips.php')) ?>" class="admin-nav-item active">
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
                    <span class="eyebrow">Content Management</span>
                    <h1>Gym Tips</h1>
                    <p class="muted">
                        Create and manage helpful fitness tips, workout advice, and nutrition guidance for your members.
                    </p>

                    <div class="inline-actions" style="margin-top:18px;">
                        <button type="button" id="toggleFormBtn" class="btn" style="background: #3b82f6 !important;">
                            ➕ Create New Tip
                        </button>
                        <a href="<?= e(url_for('admin/admin_dashboard.php')) ?>" class="btn btn-secondary">Back to Dashboard</a>
                    </div>
                </div>

                <div class="admin-hero-card">
                    <span>Admin User</span>
                    <strong><?= e($adminName) ?></strong>
                    <small>Share fitness knowledge and help members achieve their goals with expert tips.</small>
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
                    <span>Total Tips</span>
                    <strong><?= (int) $stats['total'] ?></strong>
                    <small>All fitness tips in system</small>
                </div>
                <div class="admin-stat-tile">
                    <span>Published</span>
                    <strong><?= (int) $stats['published_count'] ?></strong>
                    <small>Available to members</small>
                </div>
                <div class="admin-stat-tile">
                    <span>Draft</span>
                    <strong><?= (int) $stats['draft_count'] ?></strong>
                    <small>Being prepared</small>
                </div>
                <div class="admin-stat-tile">
                    <span>Archived</span>
                    <strong><?= (int) $stats['archived_count'] ?></strong>
                    <small>Archived tips</small>
                </div>
            </section>

            <section class="admin-panels-grid" id="formSection" style="margin-bottom:20px; <?= $form['id'] > 0 ? '' : 'display: none;' ?>">
                <div class="admin-panel">
                    <div class="admin-panel-header" style="display: flex; justify-content: space-between; align-items: center;">
                        <h2 class="admin-panel-title"><?= $form['id'] > 0 ? 'Edit Gym Tip' : 'Create New Tip' ?></h2>
                        <?php if ($form['id'] === 0): ?>
                            <button type="button" id="closeFormBtn" class="btn btn-secondary" style="padding: 8px 16px !important; font-size: 13px !important;">
                                ✕ Close
                            </button>
                        <?php endif; ?>
                    </div>

                    <form method="POST" class="form-grid" style="padding: 24px;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="tip_id" value="<?= (int) $form['id'] ?>">

                        <div class="auth-field">
                            <label for="title">Tip Title</label>
                            <input type="text" id="title" name="title" value="<?= e($form['title']) ?>"
                                placeholder="e.g., Best Warm-Up Before Lifting" required>
                        </div>

                        <div class="auth-field">
                            <label for="category">Category</label>
                            <input type="text" id="category" name="category" value="<?= e($form['category']) ?>"
                                placeholder="Workout, Nutrition, Recovery">
                        </div>

                        <div class="auth-field">
                            <label for="target_goal">Target Goal</label>
                            <input type="text" id="target_goal" name="target_goal"
                                value="<?= e($form['target_goal']) ?>"
                                placeholder="Fat Loss, Strength, Muscle Gain">
                        </div>

                        <div class="auth-field">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="draft" <?= $form['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
                                <option value="published" <?= $form['status'] === 'published' ? 'selected' : '' ?>>Published</option>
                                <option value="archived" <?= $form['status'] === 'archived' ? 'selected' : '' ?>>Archived</option>
                            </select>
                        </div>

                        <div class="auth-field">
                            <label for="summary">Short Summary</label>
                            <textarea id="summary" name="summary"
                                placeholder="Brief preview of the tip for users..."><?= e($form['summary']) ?></textarea>
                        </div>

                        <div class="auth-field">
                            <label for="content">Full Tip Content</label>
                            <textarea id="content" name="content" placeholder="Write the complete gym tip here..."
                                required style="min-height: 120px;"><?= e($form['content']) ?></textarea>
                        </div>

                        <div class="inline-actions">
                            <button type="submit" class="btn btn-primary">
                                <?= $form['id'] > 0 ? 'Update Tip' : 'Create Tip' ?>
                            </button>
                            <?php if ($form['id'] > 0): ?>
                                <a href="<?= e(url_for('admin/gym_tips.php')) ?>" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="admin-panel">
                    <div class="admin-panel-header">
                        <h2 class="admin-panel-title">Filter Tips</h2>
                    </div>

                    <form method="GET" class="form-grid" style="padding: 24px;">
                        <div class="auth-field">
                            <label for="q">Search</label>
                            <input type="text" id="q" name="q" value="<?= e($q) ?>"
                                placeholder="Search tips...">
                        </div>

                        <div class="auth-field">
                            <label for="status_filter">Status</label>
                            <select id="status_filter" name="status">
                                <option value="">All Status</option>
                                <option value="published" <?= $filterStatus === 'published' ? 'selected' : '' ?>>Published</option>
                                <option value="draft" <?= $filterStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                                <option value="archived" <?= $filterStatus === 'archived' ? 'selected' : '' ?>>Archived</option>
                            </select>
                        </div>

                        <div class="inline-actions">
                            <button type="submit" class="btn btn-primary">Apply Filter</button>
                            <a href="<?= e(url_for('admin/gym_tips.php')) ?>" class="btn btn-secondary">Reset</a>
                        </div>
                    </form>
                </div>
            </section>

            <section class="admin-panel">
                <div class="admin-panel-header">
                    <h2 class="admin-panel-title">All Gym Tips</h2>
                    <span style="font-size: 13px; color: #6b7280; font-weight: 600;"><?= count($tips) ?> tips found</span>
                </div>

                <?php if (!$tips): ?>
                    <div class="empty-state">No gym tips found.</div>
                <?php else: ?>
                    <div class="admin-panel-content" style="padding: 16px !important;">
                        <div style="display: grid; gap: 16px;">
                            <?php foreach ($tips as $tip): ?>
                                <div style="background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15), 0 2px 6px rgba(0, 0, 0, 0.1); transition: all 0.3s ease; position: relative; overflow: hidden;">
                                    <!-- Status Badge in Top Right -->
                                    <div style="position: absolute; top: 16px; right: 16px;">
                                        <span class="badge <?= e($tip['status']) ?>" style="font-size: 11px; padding: 6px 12px; box-shadow: 0 2px 6px rgba(0, 0, 0, 0.12);">
                                            <?= e(ucfirst((string) $tip['status'])) ?>
                                        </span>
                                    </div>

                                    <!-- Title and Category -->
                                    <div style="margin-bottom: 12px; padding-right: 100px;">
                                        <h3 style="font-size: 18px; font-weight: 700; color: #111827; margin: 0 0 6px 0; line-height: 1.3;">
                                            <?= e($tip['title']) ?>
                                        </h3>
                                        <?php if ($tip['category']): ?>
                                            <div style="display: inline-flex; align-items: center; gap: 6px; background: #f3f4f6; padding: 4px 10px; border-radius: 6px; font-size: 12px; color: #374151; font-weight: 600; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);">
                                                🏷️ <?= e($tip['category']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Target Goal -->
                                    <?php if ($tip['target_goal']): ?>
                                        <div style="margin-bottom: 12px;">
                                            <span style="font-size: 12px; color: #6b7280; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">Target Goal:</span>
                                            <span style="font-size: 14px; color: #111827; font-weight: 600; margin-left: 8px;"><?= e($tip['target_goal']) ?></span>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Summary -->
                                    <div style="margin-bottom: 16px; padding: 12px; background: #f9fafb; border-left: 3px solid #3b82f6; border-radius: 6px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);">
                                        <p style="font-size: 14px; color: #374151; line-height: 1.6; margin: 0;">
                                            <?= e(mb_strimwidth((string) ($tip['summary'] ?? $tip['content'] ?? ''), 0, 200, '...')) ?>
                                        </p>
                                    </div>

                                    <!-- Footer: Created Info and Actions -->
                                    <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 16px; border-top: 1px solid #e5e7eb;">
                                        <div style="font-size: 12px; color: #6b7280;">
                                            <div style="margin-bottom: 2px;">
                                                📅 <?= e(date('M d, Y', strtotime((string) $tip['created_at']))) ?>
                                            </div>
                                            <div>
                                                👤 <?= e((string) ($tip['creator_name'] ?? ('Admin #' . (int) $tip['created_by']))) ?>
                                            </div>
                                        </div>

                                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                            <a href="<?= e(url_for('admin/gym_tips.php')) . '?edit=' . (int) $tip['id'] ?>"
                                                class="btn btn-secondary" style="padding: 8px 16px !important; font-size: 13px !important;">Edit</a>

                                            <?php if ($tip['status'] !== 'published'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="set_status">
                                                    <input type="hidden" name="tip_id" value="<?= (int) $tip['id'] ?>">
                                                    <input type="hidden" name="new_status" value="published">
                                                    <button type="submit" class="btn btn-secondary" style="padding: 8px 16px !important; font-size: 13px !important;">Publish</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($tip['status'] !== 'draft'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="set_status">
                                                    <input type="hidden" name="tip_id" value="<?= (int) $tip['id'] ?>">
                                                    <input type="hidden" name="new_status" value="draft">
                                                    <button type="submit" class="btn btn-secondary" style="padding: 8px 16px !important; font-size: 13px !important;">Draft</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($tip['status'] !== 'archived'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="set_status">
                                                    <input type="hidden" name="tip_id" value="<?= (int) $tip['id'] ?>">
                                                    <input type="hidden" name="new_status" value="archived">
                                                    <button type="submit" class="btn btn-secondary" style="padding: 8px 16px !important; font-size: 13px !important;">Archive</button>
                                                </form>
                                            <?php endif; ?>

                                            <form method="POST" onsubmit="return confirm('Delete this gym tip?');" style="display: inline;">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="tip_id" value="<?= (int) $tip['id'] ?>">
                                                <button type="submit" class="btn btn-secondary" style="padding: 8px 16px !important; font-size: 13px !important; background: #fee2e2 !important; color: #991b1b !important;">Delete</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
            </div><!-- /.admin-content -->
        </main>
    </div>

    <script>
        // Toggle form visibility
        const toggleFormBtn = document.getElementById('toggleFormBtn');
        const closeFormBtn = document.getElementById('closeFormBtn');
        const formSection = document.getElementById('formSection');

        if (toggleFormBtn) {
            toggleFormBtn.addEventListener('click', function() {
                if (formSection.style.display === 'none' || formSection.style.display === '') {
                    formSection.style.display = 'grid';
                    toggleFormBtn.innerHTML = '➖ Hide Form';
                    toggleFormBtn.style.background = '#6b7280 !important';
                    // Smooth scroll to form
                    formSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                } else {
                    formSection.style.display = 'none';
                    toggleFormBtn.innerHTML = '➕ Create New Tip';
                    toggleFormBtn.style.background = '#3b82f6 !important';
                }
            });
        }

        if (closeFormBtn) {
            closeFormBtn.addEventListener('click', function() {
                formSection.style.display = 'none';
                toggleFormBtn.innerHTML = '➕ Create New Tip';
                toggleFormBtn.style.background = '#3b82f6 !important';
                // Scroll back to top
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        }
    </script>
</body>

</html>
