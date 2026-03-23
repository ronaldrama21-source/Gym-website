<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../functions.php';

require_admin();

$pdo = db();
$cssVersion = time(); // Force fresh CSS load

if (!function_exists('mp_set_flash')) {
    function mp_set_flash(string $type, string $message): void
    {
        $_SESSION['mp_flash'] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

$flash = $_SESSION['mp_flash'] ?? null;
unset($_SESSION['mp_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'create' || $action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $duration_months = (int) ($_POST['duration_months'] ?? 0);
        $price = (float) ($_POST['price'] ?? 0);
        $sessions_per_week = ($_POST['sessions_per_week'] ?? '') !== '' ? (int) $_POST['sessions_per_week'] : null;
        $status = trim((string) ($_POST['status'] ?? 'active'));

        if (!in_array($status, ['active', 'inactive'], true)) {
            $status = 'active';
        }

        if ($name === '') {
            mp_set_flash('error', 'Plan name is required.');
            header('Location: ' . url_for('admin/membership_plans.php') . ($id > 0 ? '?edit=' . $id : ''));
            exit;
        }

        if ($duration_months <= 0) {
            mp_set_flash('error', 'Duration must be greater than 0.');
            header('Location: ' . url_for('admin/membership_plans.php') . ($id > 0 ? '?edit=' . $id : ''));
            exit;
        }

        if ($price < 0) {
            mp_set_flash('error', 'Price cannot be negative.');
            header('Location: ' . url_for('admin/membership_plans.php') . ($id > 0 ? '?edit=' . $id : ''));
            exit;
        }

        if ($action === 'create') {
            $stmt = $pdo->prepare("
                INSERT INTO membership_plans
                (name, description, duration_months, price, sessions_per_week, status)
                VALUES
                (:name, :description, :duration_months, :price, :sessions_per_week, :status)
            ");
            $stmt->execute([
                ':name' => $name,
                ':description' => $description,
                ':duration_months' => $duration_months,
                ':price' => $price,
                ':sessions_per_week' => $sessions_per_week,
                ':status' => $status,
            ]);

            mp_set_flash('success', 'Membership plan added successfully.');
            header('Location: ' . url_for('admin/membership_plans.php'));
            exit;
        }

        if ($action === 'update' && $id > 0) {
            $stmt = $pdo->prepare("
                UPDATE membership_plans
                SET name = :name,
                    description = :description,
                    duration_months = :duration_months,
                    price = :price,
                    sessions_per_week = :sessions_per_week,
                    status = :status
                WHERE id = :id
            ");
            $stmt->execute([
                ':name' => $name,
                ':description' => $description,
                ':duration_months' => $duration_months,
                ':price' => $price,
                ':sessions_per_week' => $sessions_per_week,
                ':status' => $status,
                ':id' => $id,
            ]);

            mp_set_flash('success', 'Membership plan updated successfully.');
            header('Location: ' . url_for('admin/membership_plans.php'));
            exit;
        }
    }

    if ($action === 'toggle_status') {
        $id = (int) ($_POST['id'] ?? 0);

        $stmt = $pdo->prepare("SELECT status FROM membership_plans WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $plan = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($plan) {
            $newStatus = $plan['status'] === 'active' ? 'inactive' : 'active';

            $update = $pdo->prepare("UPDATE membership_plans SET status = :status WHERE id = :id");
            $update->execute([
                ':status' => $newStatus,
                ':id' => $id,
            ]);

            mp_set_flash('success', 'Plan status updated.');
        }

        header('Location: ' . url_for('admin/membership_plans.php'));
        exit;
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);

        $stmt = $pdo->prepare("DELETE FROM membership_plans WHERE id = :id");
        $stmt->execute([':id' => $id]);

        mp_set_flash('success', 'Membership plan deleted.');
        header('Location: ' . url_for('admin/membership_plans.php'));
        exit;
    }
}

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$editPlan = null;

if ($editId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM membership_plans WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $editId]);
    $editPlan = $stmt->fetch(PDO::FETCH_ASSOC);
}

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total_plans,
        SUM(status = 'active') AS active_plans,
        SUM(status = 'inactive') AS inactive_plans,
        COALESCE(AVG(price), 0) AS average_price
    FROM membership_plans
")->fetch(PDO::FETCH_ASSOC);

$plans = $pdo->query("
    SELECT *
    FROM membership_plans
    ORDER BY
        CASE WHEN status = 'active' THEN 0 ELSE 1 END,
        price ASC,
        created_at DESC,
        id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = $editPlan ? 'Edit Membership Plan' : 'Membership Plans';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - GymFitness</title>
    <link rel="stylesheet" href="<?= e(url_for('assets/style.css')) ?>?v=<?= e((string) $cssVersion) ?>">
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
        
        /* Horizontal layout for membership plans form */
        .dashboard-main .admin-panels-grid:has(form.form-grid) {
            grid-template-columns: 1fr !important;
            gap: 30px !important;
        }
        
        .dashboard-main .form-grid {
            display: grid !important;
            grid-template-columns: 1fr 1fr 1fr !important;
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
        @media (max-width: 1024px) {
            .dashboard-main .form-grid {
                grid-template-columns: 1fr 1fr !important;
            }
        }
        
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
                        <a href="<?= e(url_for('admin/membership_plans.php')) ?>" class="admin-nav-item active">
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

        <!-- Modern Admin Main Content -->
        <main class="dashboard-main">
            <!-- Admin Content Area -->
            <div class="admin-content">
            <section class="admin-hero-panel">
                <div>
                    <span class="eyebrow">Membership Management</span>
                    <h1>Membership Plans</h1>
                    <p class="muted">
                        Create and manage membership plans, pricing, and duration options for your gym members.
                    </p>

                    <div class="inline-actions" style="margin-top:18px;">
                        <a href="<?= e(url_for('admin/admin_dashboard.php')) ?>" class="btn btn-secondary">Back to Dashboard</a>
                    </div>
                </div>

                <div class="admin-hero-card">
                    <span>Admin Panel</span>
                    <strong>Membership Plans</strong>
                    <small>Manage subscription tiers and pricing options</small>
                </div>
            </section>
            </div>

            <?php if ($flash): ?>
                <div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>">
                    <?= e($flash['message']) ?>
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
                    <strong><?= (int) ($stats['total_plans'] ?? 0) ?></strong>
                    <small>All membership plans</small>
                </div>

                <div class="admin-stat-tile">
                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                        <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #22c55e, #16a34a); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                            ✅
                        </div>
                        <span>Active Plans</span>
                    </div>
                    <strong><?= (int) ($stats['active_plans'] ?? 0) ?></strong>
                    <small>Available for members</small>
                </div>

                <div class="admin-stat-tile">
                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                        <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #6b7280, #4b5563); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                            💤
                        </div>
                        <span>Inactive Plans</span>
                    </div>
                    <strong><?= (int) ($stats['inactive_plans'] ?? 0) ?></strong>
                    <small>Hidden from members</small>
                </div>

                <div class="admin-stat-tile highlight-tile">
                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                        <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #f59e0b, #d97706); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                            💰
                        </div>
                        <span>Average Price</span>
                    </div>
                    <strong>₱<?= number_format((float) ($stats['average_price'] ?? 0), 2) ?></strong>
                    <small>Average plan cost</small>
                </div>
            </section>

            <section class="admin-panels-grid">
                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2><?= $editPlan ? 'Edit Plan' : 'Add New Plan' ?></h2>
                    </div>

                    <form method="POST" class="form-grid">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="<?= $editPlan ? 'update' : 'create' ?>">
                        <input type="hidden" name="id" value="<?= (int) ($editPlan['id'] ?? 0) ?>">

                        <div class="auth-field">
                            <label for="name">Plan Name</label>
                            <input type="text" id="name" name="name" placeholder="Example: Monthly Premium" required
                                value="<?= e($editPlan['name'] ?? '') ?>">
                        </div>

                        <div class="auth-field">
                            <label for="duration_months">Duration (Months)</label>
                            <input type="number" id="duration_months" name="duration_months" min="1" required
                                value="<?= e($editPlan['duration_months'] ?? '1') ?>">
                        </div>

                        <div class="auth-field">
                            <label for="price">Price</label>
                            <input type="number" id="price" name="price" min="0" step="0.01" required
                                value="<?= e($editPlan['price'] ?? '0.00') ?>">
                        </div>

                        <div class="auth-field">
                            <label for="sessions_per_week">Sessions Per Week</label>
                            <input type="number" id="sessions_per_week" name="sessions_per_week" min="1"
                                placeholder="Optional" value="<?= e($editPlan['sessions_per_week'] ?? '') ?>">
                        </div>

                        <div class="auth-field">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="active" <?= (($editPlan['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= (($editPlan['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>

                        <div class="auth-field">
                            <label for="description">Features / Description</label>
                            <textarea id="description" name="description"
                                placeholder="Gym access, locker use, trainer session"><?= e($editPlan['description'] ?? '') ?></textarea>
                        </div>

                        <div class="inline-actions">
                            <button type="submit" class="btn btn-primary">
                                <?= $editPlan ? 'Update Plan' : 'Add Plan' ?>
                            </button>

                            <?php if ($editPlan): ?>
                                <a href="<?= e(url_for('admin/membership_plans.php')) ?>"
                                    class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Existing Membership Plans</h2>
                    </div>

                    <?php if (!$plans): ?>
                        <div class="empty-state">
                            No membership plans yet. Add your first plan.
                        </div>
                    <?php else: ?>
                        <div class="payment-table-wrap">
                            <table class="payment-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Plan</th>
                                        <th>Duration</th>
                                        <th>Price</th>
                                        <th>Sessions</th>
                                        <th>Status</th>
                                        <th>Features</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($plans as $plan): ?>
                                        <tr>
                                            <td>#<?= (int) $plan['id'] ?></td>
                                            <td><strong><?= e($plan['name']) ?></strong></td>
                                            <td><?= (int) $plan['duration_months'] ?> month(s)</td>
                                            <td>₱<?= number_format((float) $plan['price'], 2) ?></td>
                                            <td><?= $plan['sessions_per_week'] ? (int) $plan['sessions_per_week'] . '/week' : '—' ?>
                                            </td>
                                            <td>
                                                <span class="badge <?= e($plan['status']) ?>">
                                                    <?= ucfirst(e($plan['status'])) ?>
                                                </span>
                                            </td>
                                            <td><?= e($plan['description'] ?: 'No description') ?></td>
                                            <td>
                                                <div class="inline-actions">
                                                    <a class="btn btn-secondary"
                                                        href="<?= e(url_for('admin/membership_plans.php')) . '?edit=' . (int) $plan['id'] ?>">Edit</a>

                                                    <form method="POST">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="id" value="<?= (int) $plan['id'] ?>">
                                                        <button type="submit" class="btn btn-secondary">
                                                            <?= $plan['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                                        </button>
                                                    </form>

                                                    <form method="POST"
                                                        onsubmit="return confirm('Delete this membership plan?');">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int) $plan['id'] ?>">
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
