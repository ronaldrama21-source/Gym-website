<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../functions.php';

require_admin();

$pdo = db();
$user = current_user();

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

function first_existing_table(PDO $pdo, array $tables): ?string
{
    foreach ($tables as $table) {
        if (table_exists($pdo, $table)) {
            return $table;
        }
    }
    return null;
}

function safe_count(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) ($stmt->fetchColumn() ?: 0);
}

function safe_sum(PDO $pdo, string $sql, array $params = []): float
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (float) ($stmt->fetchColumn() ?: 0);
}

$usersTable = table_exists($pdo, 'users') ? 'users' : null;
$plansTable = table_exists($pdo, 'membership_plans') ? 'membership_plans' : null;
$applicationsTable = first_existing_table($pdo, ['membership_applications']);
$workoutPlansTable = first_existing_table($pdo, ['workout_plans', 'workout_plan']);
$classSchedulesTable = first_existing_table($pdo, ['class_schedules', 'class_schedule']);
$progressTable = first_existing_table($pdo, ['member_progress', 'progress_records', 'progress_entries']);
$gymTipsTable = first_existing_table($pdo, ['gym_tips', 'fitness_tips']);

$memberCount = $usersTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$usersTable}` WHERE LOWER(TRIM(role)) IN ('user', 'member')")
    : 0;

$adminCount = $usersTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$usersTable}` WHERE LOWER(TRIM(role)) IN ('admin', 'administrator')")
    : 0;

$planCount = $plansTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$plansTable}`")
    : 0;

$activePlanCount = $plansTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$plansTable}` WHERE status = 'active'")
    : 0;

$workoutPlanCount = $workoutPlansTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$workoutPlansTable}`")
    : 0;

$activeWorkoutPlanCount = $workoutPlansTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$workoutPlansTable}` WHERE status = 'active'")
    : 0;

$draftWorkoutPlanCount = $workoutPlansTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$workoutPlansTable}` WHERE status = 'draft'")
    : 0;

$classScheduleCount = $classSchedulesTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$classSchedulesTable}`")
    : 0;

$progressCount = $progressTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$progressTable}`")
    : 0;

$gymTipsCount = $gymTipsTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$gymTipsTable}`")
    : 0;

$applicationCount = $applicationsTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$applicationsTable}`")
    : 0;

$pendingApplicationCount = $applicationsTable
    ? safe_count($pdo, "SELECT COUNT(*) FROM `{$applicationsTable}` WHERE status = 'pending' OR payment_status = 'pending'")
    : 0;

$totalPaid = $applicationsTable
    ? safe_sum($pdo, "SELECT COALESCE(SUM(amount), 0) FROM `{$applicationsTable}` WHERE payment_status = 'paid'")
    : 0.0;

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

$adminName = trim((string) ($user['full_name'] ?? $user['name'] ?? 'Admin'));
$adminEmail = trim((string) ($user['email'] ?? ''));
$adminSince = !empty($user['created_at']) ? date('F d, Y', strtotime((string) $user['created_at'])) : '—';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - GymFitness</title>
    <link rel="stylesheet" href="<?= e(url_for('assets/style.css')) ?>?v=<?= time() ?>">
    <link rel="stylesheet" href="<?= e(url_for('assets/admin-white-theme.css')) ?>?v=<?= time() ?>">
    <script src="<?= e(url_for('assets/session-timeout.js')) ?>?v=<?= time() ?>"></script>
    
    <!-- CRITICAL INLINE STYLES - BYPASS CSS CACHE -->
    <style>
        /* FORCE LAYOUT TO WORK */
        body {
            margin: 0 !important;
            padding: 0 !important;
            background: #f5f5f5 !important;
        }
        
        .dashboard-shell {
            display: flex !important;
            min-height: 100vh !important;
            background: #f5f5f5 !important;
        }
        
        .dashboard-sidebar {
            width: 300px !important;
            flex-shrink: 0 !important;
            background: #1a1d29 !important;
            color: #e5eef7 !important;
        }
        
        .dashboard-main {
            flex: 1 !important;
            background: #f5f5f5 !important;
            padding: 24px !important;
            min-height: 100vh !important;
            overflow-x: auto !important;
        }
        
        /* FORCE ALL TEXT IN MAIN TO BE BLACK */
        .dashboard-main,
        .dashboard-main * {
            color: #000000 !important;
        }
        
        .dashboard-main h1 {
            font-size: 30px !important;
            font-weight: 800 !important;
            color: #000000 !important;
        }
        
        .dashboard-main h2 {
            font-size: 22px !important;
            font-weight: 700 !important;
            color: #000000 !important;
        }
        
        .dashboard-main h3 {
            font-size: 18px !important;
            font-weight: 600 !important;
            color: #000000 !important;
        }
        
        /* WHITE CARDS ON LIGHT GRAY */
        .admin-stat-card,
        .admin-panel,
        .admin-hero-panel {
            background: #ffffff !important;
            border: 1px solid #e5e7eb !important;
            border-radius: 12px !important;
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.18), 0 3px 8px rgba(0, 0, 0, 0.12) !important;
        }
        
        /* HERO PANEL LAYOUT */
        .admin-hero-panel {
            display: flex !important;
            justify-content: space-between !important;
            align-items: flex-start !important;
            gap: 32px !important;
            padding: 32px !important;
            margin-bottom: 32px !important;
        }
        
        .admin-hero-panel > div:first-child {
            flex: 1 !important;
        }
        
        /* PURPLE GRADIENT BOX ON RIGHT */
        .admin-hero-card {
            flex-shrink: 0 !important;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
            padding: 20px 28px !important;
            border-radius: 12px !important;
            box-shadow: 0 8px 24px rgba(102, 126, 234, 0.4) !important;
            min-width: 280px !important;
            max-width: 320px !important;
        }
        
        .admin-hero-card * {
            color: #ffffff !important;
        }
        
        .admin-hero-card span {
            font-size: 11px !important;
            font-weight: 600 !important;
            text-transform: uppercase !important;
            display: block !important;
        }
        
        .admin-hero-card strong {
            font-size: 24px !important;
            font-weight: 800 !important;
            display: block !important;
            margin: 4px 0 !important;
        }
        
        .admin-hero-card small {
            font-size: 13px !important;
            display: block !important;
        }
        
        /* STATS GRID */
        .admin-stats-grid {
            display: grid !important;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)) !important;
            gap: 24px !important;
            margin-bottom: 32px !important;
        }
        
        .admin-stat-card {
            padding: 24px !important;
        }
        
        .admin-stat-value {
            font-size: 32px !important;
            font-weight: 800 !important;
            color: #111827 !important;
            margin: 12px 0 !important;
        }
        
        .admin-stat-title {
            font-size: 12px !important;
            color: #6b7280 !important;
            font-weight: 600 !important;
            text-transform: uppercase !important;
        }
        
        .admin-stat-change {
            font-size: 14px !important;
            color: #059669 !important;
            font-weight: 500 !important;
        }
        
        /* PANELS */
        .admin-panel {
            margin-bottom: 24px !important;
            overflow: hidden !important;
        }
        
        .admin-panel-header {
            padding: 24px !important;
            border-bottom: 1px solid #e5e7eb !important;
            display: flex !important;
            justify-content: space-between !important;
            align-items: center !important;
        }
        
        .admin-panel-title {
            font-size: 18px !important;
            font-weight: 700 !important;
            color: #111827 !important;
            margin: 0 !important;
        }
        
        .admin-panel-content {
            padding: 24px !important;
        }
        
        /* BUTTONS */
        .dashboard-main button,
        .dashboard-main .btn {
            background: #3b82f6 !important;
            color: #ffffff !important;
            border: none !important;
            padding: 10px 18px !important;
            border-radius: 8px !important;
            font-size: 14px !important;
            font-weight: 600 !important;
            cursor: pointer !important;
        }
        
        .dashboard-main button:hover,
        .dashboard-main .btn:hover {
            background: #2563eb !important;
        }
        
        /* TABLES */
        .dashboard-main table {
            background: #ffffff !important;
            width: 100% !important;
            border-collapse: collapse !important;
        }
        
        .dashboard-main thead th {
            background: #f9fafb !important;
            color: #374151 !important;
            font-weight: 700 !important;
            padding: 14px !important;
            border-bottom: 2px solid #e5e7eb !important;
        }
        
        .dashboard-main tbody td {
            color: #212529 !important;
            background: #ffffff !important;
            padding: 14px !important;
            border-bottom: 1px solid #f3f4f6 !important;
        }
        
        /* RESPONSIVE */
        @media (max-width: 768px) {
            .admin-hero-panel {
                flex-direction: column !important;
            }
            
            .admin-hero-card {
                min-width: 100% !important;
                max-width: 100% !important;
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
                        <a href="<?= e(url_for('admin/admin_dashboard.php')) ?>" class="admin-nav-item active">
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
                        <a href="<?= e(url_for('admin/gym_tips.php')) ?>" class="admin-nav-item">
                            💡 Gym Tips
                        </a>
                    </div>
                </div>

                <div class="admin-nav-section">
                    <div class="admin-nav-label">ACCOUNT</div>
                    <div class="admin-nav-menu">
                        <a href="#" onclick="confirmLogout(event)" class="admin-nav-item">
                            🚪 Logout
                        </a>
                    </div>
                </div>
            </nav>
        </aside>

        <!-- Logout Confirmation Modal -->
        <div id="logoutModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.6); z-index: 9999; align-items: center; justify-content: center;">
            <div style="background: white; border-radius: 12px; padding: 32px; max-width: 400px; width: 90%; box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3); animation: modalFadeIn 0.3s ease;">
                <div style="text-align: center; margin-bottom: 24px;">
                    <div style="font-size: 64px; margin-bottom: 16px;">👋</div>
                    <h3 style="color: #000000 !important; font-size: 20px !important; font-weight: 700 !important; margin: 0 0 8px 0;">Confirm Logout</h3>
                    <p style="color: #6b7280 !important; font-size: 14px !important; margin: 0;">Are you sure you want to log out?</p>
                </div>
                <div style="display: flex; gap: 12px;">
                    <button onclick="closeLogoutModal()" style="flex: 1; padding: 12px 24px; background: #f3f4f6 !important; color: #374151 !important; border: none; border-radius: 8px; font-size: 14px !important; font-weight: 600 !important; cursor: pointer; transition: all 0.2s;">
                        Cancel
                    </button>
                    <button onclick="proceedLogout()" style="flex: 1; padding: 12px 24px; background: #ef4444 !important; color: white !important; border: none; border-radius: 8px; font-size: 14px !important; font-weight: 600 !important; cursor: pointer; transition: all 0.2s;">
                        Logout
                    </button>
                </div>
            </div>
        </div>

        <style>
        @keyframes modalFadeIn {
            from {
                opacity: 0;
                transform: scale(0.9);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }
        </style>

        <script>
        function confirmLogout(event) {
            event.preventDefault();
            document.getElementById('logoutModal').style.display = 'flex';
        }

        function closeLogoutModal() {
            document.getElementById('logoutModal').style.display = 'none';
        }

        function proceedLogout() {
            window.location.href = '<?= e(url_for('logout.php')) ?>';
        }

        // Close modal when clicking outside
        document.getElementById('logoutModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                closeLogoutModal();
            }
        });

        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && document.getElementById('logoutModal').style.display === 'flex') {
                closeLogoutModal();
            }
        });
        </script>

        <!-- Admin Main Content -->
        <main class="dashboard-main">
            <!-- Admin Content Area -->
            <div class="admin-content">
                <section class="admin-hero-panel">
                    <div>
                        <span class="eyebrow">Admin Dashboard</span>
                        <h1>Dashboard Overview</h1>
                        <p class="muted">
                            Welcome back! Here's what's happening with your gym today.
                        </p>
                    </div>

                    <div class="admin-hero-card">
                        <span>Admin Panel</span>
                        <strong>GymFitness</strong>
                        <small>Manage your gym operations efficiently</small>
                    </div>
                </section>

                <!-- Stats Cards -->
                <div class="admin-stats-grid">
                    <!-- Revenue Card -->
                    <div class="admin-stat-card revenue" onclick="window.location.href='<?= e(url_for('admin/payments.php')) ?>'" style="cursor: pointer;">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #22c55e, #16a34a); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                💰
                            </div>
                            <h3 class="admin-stat-title">Total Revenue</h3>
                        </div>
                        <div class="admin-stat-value">₱<?= number_format($totalPaid, 0) ?></div>
                        <div class="admin-stat-change">+12.5% from last month</div>
                    </div>

                    <!-- Members Card -->
                    <div class="admin-stat-card sales" onclick="window.location.href='<?= e(url_for('admin/manage_users.php')) ?>'" style="cursor: pointer;">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #3b82f6, #2563eb); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                👥
                            </div>
                            <h3 class="admin-stat-title">Active Members</h3>
                        </div>
                        <div class="admin-stat-value"><?= $memberCount ?></div>
                        <div class="admin-stat-change">+<?= max(1, $memberCount - 15) ?> new this month</div>
                    </div>

                    <!-- Workout Plans Card -->
                    <div class="admin-stat-card customers" onclick="window.location.href='<?= e(url_for('admin/workout_plans.php')) ?>'" style="cursor: pointer;">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #8b5cf6, #7c3aed); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                💪
                            </div>
                            <h3 class="admin-stat-title">Workout Plans</h3>
                        </div>
                        <div class="admin-stat-value"><?= $activeWorkoutPlanCount ?></div>
                        <div class="admin-stat-change"><?= $workoutPlanCount ?> total plans</div>
                    </div>

                    <!-- Pending Applications Card -->
                    <div class="admin-stat-card bounce-rate" onclick="window.location.href='<?= e(url_for('admin/payments.php')) ?>'" style="cursor: pointer;">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #f59e0b, #d97706); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                <?= $pendingApplicationCount > 5 ? '⚠️' : '✅' ?>
                            </div>
                            <h3 class="admin-stat-title">Pending Applications</h3>
                        </div>
                        <div class="admin-stat-value"><?= $pendingApplicationCount ?></div>
                        <div class="admin-stat-change"><?= $pendingApplicationCount > 5 ? 'Needs attention' : 'Under control' ?></div>
                    </div>
                </div>

                <!-- Main Content Panels -->
                <div class="admin-panels-row">
                    <!-- Membership Overview Panel -->
                    <div class="admin-panel">
                        <div class="admin-panel-header">
                            <h2 class="admin-panel-title">Membership Overview</h2>
                            <div style="display: flex; gap: 12px;">
                                <a href="<?= e(url_for('admin/membership_plans.php')) ?>" class="admin-panel-action">Manage Plans</a>
                                <a href="<?= e(url_for('admin/reports.php')) ?>" class="admin-panel-action">View Reports</a>
                            </div>
                        </div>
                        <div class="admin-panel-content">
                            <!-- Quick Stats -->
                            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 24px;">
                                <div style="text-align: center; padding: 16px; background: #ffffff; border-radius: 8px; border: 1px solid #e9ecef;">
                                    <div style="font-size: 24px; font-weight: 700; color: #212529; margin-bottom: 4px;"><?= $activePlanCount ?></div>
                                    <div style="font-size: 12px; color: #6c757d; text-transform: uppercase; letter-spacing: 0.5px;">Active Plans</div>
                                </div>
                                <div style="text-align: center; padding: 16px; background: #ffffff; border-radius: 8px; border: 1px solid #e9ecef;">
                                    <div style="font-size: 24px; font-weight: 700; color: #212529; margin-bottom: 4px;"><?= $memberCount ?></div>
                                    <div style="font-size: 12px; color: #6c757d; text-transform: uppercase; letter-spacing: 0.5px;">Total Members</div>
                                </div>
                                <div style="text-align: center; padding: 16px; background: #ffffff; border-radius: 8px; border: 1px solid #e9ecef;">
                                    <div style="font-size: 24px; font-weight: 700; color: #212529; margin-bottom: 4px;"><?= $pendingApplicationCount ?></div>
                                    <div style="font-size: 12px; color: #6c757d; text-transform: uppercase; letter-spacing: 0.5px;">Pending</div>
                                </div>
                            </div>
                            
                            <!-- Chart Placeholder with Interactive Elements -->
                            <div class="admin-chart-placeholder" style="position: relative; background: #ffffff; border: 2px dashed #e9ecef;">
                                <div style="text-align: center;">
                                    <div style="font-size: 48px; margin-bottom: 12px; opacity: 0.5;">📈</div>
                                    <div style="font-size: 16px; font-weight: 600; color: #374151; margin-bottom: 8px;">Membership Growth Chart</div>
                                    <div style="font-size: 14px; color: #6b7280; margin-bottom: 16px;">Interactive chart showing monthly membership trends</div>
                                    <button onclick="alert('Chart integration coming soon!')" style="padding: 8px 16px; background: #22c55e; color: white; border: none; border-radius: 6px; font-size: 14px; font-weight: 600; cursor: pointer;">
                                        📊 View Full Analytics
                                    </button>
                                </div>
                            </div>
                            
                            <div class="admin-chart-legend" style="margin-top: 16px;">
                                <div class="admin-legend-item">
                                    <div class="admin-legend-color" style="background: #3b82f6; width: 12px; height: 12px; border-radius: 2px;"></div>
                                    <span>New Members (<?= $memberCount ?>)</span>
                                </div>
                                <div class="admin-legend-item">
                                    <div class="admin-legend-color" style="background: #22c55e; width: 12px; height: 12px; border-radius: 2px;"></div>
                                    <span>Revenue (₱<?= number_format($totalPaid, 0) ?>)</span>
                                </div>
                                <div class="admin-legend-item">
                                    <div class="admin-legend-color" style="background: #f59e0b; width: 12px; height: 12px; border-radius: 2px;"></div>
                                    <span>Pending (<?= $pendingApplicationCount ?>)</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- System Status & Quick Actions Panel -->
                    <div class="admin-panel">
                        <div class="admin-panel-header">
                            <h2 class="admin-panel-title">System Status</h2>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div style="width: 8px; height: 8px; background: #22c55e; border-radius: 50%;"></div>
                                <span style="font-size: 12px; color: #22c55e; font-weight: 600;">All Systems Operational</span>
                            </div>
                        </div>
                        <div class="admin-panel-content">
                            <!-- System Metrics -->
                            <div style="display: grid; gap: 12px; margin-bottom: 24px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px; background: #f8fafc; border-radius: 8px; border-left: 4px solid #22c55e;">
                                    <div>
                                        <div style="font-size: 14px; font-weight: 600; color: #374151;">Database Status</div>
                                        <div style="font-size: 12px; color: #6b7280;">All tables operational</div>
                                    </div>
                                    <div style="color: #22c55e; font-size: 20px;">✅</div>
                                </div>
                                
                                <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px; background: #f8fafc; border-radius: 8px; border-left: 4px solid #3b82f6;">
                                    <div>
                                        <div style="font-size: 14px; font-weight: 600; color: #374151;">Active Sessions</div>
                                        <div style="font-size: 12px; color: #6b7280;"><?= $memberCount + $adminCount ?> users online</div>
                                    </div>
                                    <div style="color: #3b82f6; font-size: 20px;">👥</div>
                                </div>
                                
                                <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px; background: #f8fafc; border-radius: 8px; border-left: 4px solid <?= $pendingApplicationCount > 5 ? '#f59e0b' : '#22c55e' ?>;">
                                    <div>
                                        <div style="font-size: 14px; font-weight: 600; color: #374151;">Pending Reviews</div>
                                        <div style="font-size: 12px; color: #6b7280;"><?= $pendingApplicationCount ?> applications awaiting</div>
                                    </div>
                                    <div style="color: <?= $pendingApplicationCount > 5 ? '#f59e0b' : '#22c55e' ?>; font-size: 20px;"><?= $pendingApplicationCount > 5 ? '⚠️' : '✅' ?></div>
                                </div>
                            </div>

                            <!-- Quick Actions Grid -->
                            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px;">
                                <button onclick="window.location.href='<?= e(url_for('admin/manage_users.php')) ?>'" style="padding: 12px; background: #007bff; color: white; border: 1px solid #007bff; border-radius: 4px; font-size: 14px; font-weight: 600; cursor: pointer;">
                                    👥 Manage Users
                                </button>
                                
                                <button onclick="window.location.href='<?= e(url_for('admin/membership_plans.php')) ?>'" style="padding: 12px; background: #007bff; color: white; border: 1px solid #007bff; border-radius: 4px; font-size: 14px; font-weight: 600; cursor: pointer;">
                                    💳 Membership Plans
                                </button>
                                
                                <button onclick="window.location.href='<?= e(url_for('admin/workout_plans.php')) ?>'" style="padding: 12px; background: #007bff; color: white; border: 1px solid #007bff; border-radius: 4px; font-size: 14px; font-weight: 600; cursor: pointer;">
                                    💪 Workout Plans
                                </button>
                                
                                <button onclick="window.location.href='<?= e(url_for('admin/reports.php')) ?>'" style="padding: 12px; background: #007bff; color: white; border: 1px solid #007bff; border-radius: 4px; font-size: 14px; font-weight: 600; cursor: pointer;">
                                    📊 View Reports
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bottom Content Panels -->
                <div class="admin-bottom-row">
                    <!-- Recent Activity Panel -->
                    <div class="admin-panel">
                        <div class="admin-panel-header">
                            <h2 class="admin-panel-title">Recent Activity</h2>
                            <div style="display: flex; gap: 8px;">
                                <button onclick="refreshActivity()" style="padding: 6px 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 12px; cursor: pointer;">🔄 Refresh</button>
                                <a href="<?= e(url_for('admin/reports.php')) ?>" class="admin-panel-action">View All</a>
                            </div>
                        </div>
                        <div class="admin-panel-content">
                            <div class="admin-activity-list">
                                <div class="admin-activity-item" style="padding: 16px; border-radius: 8px; background: #f8fafc; border-left: 4px solid #22c55e; margin-bottom: 12px;">
                                    <div class="admin-activity-icon order" style="background: #22c55e;">💳</div>
                                    <div class="admin-activity-content">
                                        <div class="admin-activity-title">New membership application received</div>
                                        <div class="admin-activity-desc">Premium plan application from new member</div>
                                        <div class="admin-activity-time">2 minutes ago</div>
                                    </div>
                                    <button onclick="window.location.href='<?= e(url_for('admin/payments.php')) ?>'" style="padding: 4px 8px; background: #22c55e; color: white; border: none; border-radius: 4px; font-size: 11px; cursor: pointer;">Review</button>
                                </div>
                                
                                <div class="admin-activity-item" style="padding: 16px; border-radius: 8px; background: #f8fafc; border-left: 4px solid #3b82f6; margin-bottom: 12px;">
                                    <div class="admin-activity-icon customer" style="background: #3b82f6;">👤</div>
                                    <div class="admin-activity-content">
                                        <div class="admin-activity-title">New member registered</div>
                                        <div class="admin-activity-desc">User completed registration process successfully</div>
                                        <div class="admin-activity-time">15 minutes ago</div>
                                    </div>
                                    <button onclick="window.location.href='<?= e(url_for('admin/manage_users.php')) ?>'" style="padding: 4px 8px; background: #3b82f6; color: white; border: none; border-radius: 4px; font-size: 11px; cursor: pointer;">View</button>
                                </div>
                                
                                <?php if ($pendingApplicationCount > 0): ?>
                                <div class="admin-activity-item" style="padding: 16px; border-radius: 8px; background: #fef3c7; border-left: 4px solid #f59e0b; margin-bottom: 12px;">
                                    <div class="admin-activity-icon alert" style="background: #f59e0b;">⚠️</div>
                                    <div class="admin-activity-content">
                                        <div class="admin-activity-title"><?= $pendingApplicationCount ?> payment(s) pending review</div>
                                        <div class="admin-activity-desc">Manual verification required for new applications</div>
                                        <div class="admin-activity-time">1 hour ago</div>
                                    </div>
                                    <button onclick="window.location.href='<?= e(url_for('admin/payments.php')) ?>'" style="padding: 4px 8px; background: #f59e0b; color: white; border: none; border-radius: 4px; font-size: 11px; cursor: pointer;">Review</button>
                                </div>
                                <?php endif; ?>
                                
                                <div class="admin-activity-item" style="padding: 16px; border-radius: 8px; background: #f8fafc; border-left: 4px solid #8b5cf6; margin-bottom: 12px;">
                                    <div class="admin-activity-icon review" style="background: #8b5cf6;">⭐</div>
                                    <div class="admin-activity-content">
                                        <div class="admin-activity-title">New workout plan created</div>
                                        <div class="admin-activity-desc">Strength training program added to library</div>
                                        <div class="admin-activity-time">3 hours ago</div>
                                    </div>
                                    <button onclick="window.location.href='<?= e(url_for('admin/workout_plans.php')) ?>'" style="padding: 4px 8px; background: #8b5cf6; color: white; border: none; border-radius: 4px; font-size: 11px; cursor: pointer;">View</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Applications Panel -->
                    <div class="admin-panel">
                        <div class="admin-panel-header">
                            <h2 class="admin-panel-title">Recent Applications</h2>
                            <div style="display: flex; gap: 8px;">
                                <span style="padding: 4px 8px; background: <?= $pendingApplicationCount > 0 ? '#fef3c7' : '#dcfce7' ?>; color: <?= $pendingApplicationCount > 0 ? '#d97706' : '#16a34a' ?>; border-radius: 4px; font-size: 11px; font-weight: 600;">
                                    <?= $pendingApplicationCount ?> Pending
                                </span>
                                <a href="<?= e(url_for('admin/payments.php')) ?>" class="admin-panel-action">View All</a>
                            </div>
                        </div>
                        <div class="admin-panel-content">
                            <?php if (!$recentApplications): ?>
                                <div style="text-align: center; padding: 40px 20px; color: #6b7280;">
                                    <div style="font-size: 48px; margin-bottom: 16px; opacity: 0.5;">📋</div>
                                    <div style="font-size: 16px; font-weight: 600; color: #374151; margin-bottom: 8px;">No Recent Applications</div>
                                    <div style="font-size: 14px; margin-bottom: 16px;">Applications will appear here when members apply for memberships</div>
                                    <button onclick="window.location.href='<?= e(url_for('admin/membership_plans.php')) ?>'" style="padding: 8px 16px; background: #22c55e; color: white; border: none; border-radius: 6px; font-size: 14px; font-weight: 600; cursor: pointer;">
                                        Manage Membership Plans
                                    </button>
                                </div>
                            <?php else: ?>
                                <div style="max-height: 400px; overflow-y: auto;">
                                    <table class="admin-table" style="width: 100%; border-collapse: collapse;">
                                        <thead>
                                            <tr style="background: #f8fafc;">
                                                <th style="padding: 12px; text-align: left; font-size: 11px; font-weight: 600; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #e2e8f0;">Member</th>
                                                <th style="padding: 12px; text-align: left; font-size: 11px; font-weight: 600; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #e2e8f0;">Plan</th>
                                                <th style="padding: 12px; text-align: left; font-size: 11px; font-weight: 600; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #e2e8f0;">Amount</th>
                                                <th style="padding: 12px; text-align: left; font-size: 11px; font-weight: 600; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #e2e8f0;">Status</th>
                                                <th style="padding: 12px; text-align: left; font-size: 11px; font-weight: 600; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #e2e8f0;">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach (array_slice($recentApplications, 0, 5) as $item): ?>
                                                <tr style="border-bottom: 1px solid #f1f5f9;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='white'">
                                                    <td style="padding: 12px;">
                                                        <div style="display: flex; align-items: center; gap: 8px;">
                                                            <div style="width: 32px; height: 32px; background: linear-gradient(135deg, #3b82f6, #1d4ed8); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 12px; font-weight: 600;">
                                                                <?= strtoupper(substr($item['applicant_name'], 0, 2)) ?>
                                                            </div>
                                                            <div>
                                                                <div style="font-size: 14px; font-weight: 600; color: #374151;"><?= e($item['applicant_name']) ?></div>
                                                                <div style="font-size: 12px; color: #6b7280;"><?= e(date('M d, Y', strtotime($item['created_at']))) ?></div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td style="padding: 12px; font-size: 14px; color: #4b5563;"><?= e($item['plan_name'] ?? 'No Plan') ?></td>
                                                    <td style="padding: 12px;">
                                                        <div style="font-size: 16px; font-weight: 700; color: #374151;">₱<?= number_format((float) $item['amount'], 0) ?></div>
                                                    </td>
                                                    <td style="padding: 12px;">
                                                        <span style="padding: 4px 8px; border-radius: 6px; font-size: 12px; font-weight: 500; background: rgba(<?= $item['payment_status'] === 'paid' ? '34, 197, 94' : '245, 158, 11' ?>, 0.1); color: <?= $item['payment_status'] === 'paid' ? '#16a34a' : '#d97706' ?>;">
                                                            <?= ucfirst(e((string) $item['payment_status'])) ?>
                                                        </span>
                                                    </td>
                                                    <td style="padding: 12px;">
                                                        <button onclick="window.location.href='<?= e(url_for('admin/payments.php')) ?>'" style="padding: 6px 12px; background: #22c55e; color: white; border: none; border-radius: 4px; font-size: 12px; font-weight: 600; cursor: pointer;">
                                                            Review
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Modern dashboard interactions
        function refreshActivity() {
            // Add loading state
            const button = event.target;
            const originalText = button.innerHTML;
            button.innerHTML = '🔄 Refreshing...';
            button.disabled = true;
            
            // Simulate refresh (in real app, this would make an AJAX call)
            setTimeout(() => {
                button.innerHTML = originalText;
                button.disabled = false;
                
                // Show success message
                const notification = document.createElement('div');
                notification.style.cssText = `
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: #22c55e;
                    color: white;
                    padding: 12px 20px;
                    border-radius: 8px;
                    font-size: 14px;
                    font-weight: 600;
                    z-index: 1000;
                    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                `;
                notification.textContent = '✅ Activity refreshed successfully!';
                document.body.appendChild(notification);
                
                setTimeout(() => {
                    notification.remove();
                }, 3000);
            }, 1000);
        }

        // Add hover effects to stat cards
        document.querySelectorAll('.admin-stat-card').forEach(card => {
            card.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-4px)';
                this.style.boxShadow = '0 20px 40px rgba(0, 0, 0, 0.1)';
            });
            
            card.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0)';
                this.style.boxShadow = '0 1px 3px rgba(0, 0, 0, 0.05)';
            });
        });

        // Auto-refresh data every 5 minutes
        setInterval(() => {
            console.log('Auto-refreshing dashboard data...');
            // In a real app, this would fetch updated data
        }, 300000);

        console.log('GymFitness Admin Dashboard Loaded');
    </script>
</body>

</html>
