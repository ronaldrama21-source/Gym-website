<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../functions.php';

require_admin();

/*
|--------------------------------------------------------------------------
| Database connection
|--------------------------------------------------------------------------
*/
try {
    $pdo = db();

    if (!($pdo instanceof PDO)) {
        exit('Database connection is not available.');
    }

    $pdo->query('SELECT 1');
} catch (Throwable $e) {
    exit('Database connection failed. Please check db.php / config.php.');
}

/*
|--------------------------------------------------------------------------
| URLs
|--------------------------------------------------------------------------
*/
$currentPage = basename($_SERVER['PHP_SELF']);

$styleCssUrl = url_for('assets/style.css');

$dashboardUrl = url_for('admin/admin_dashboard.php');
$manageUsersUrl = url_for('admin/manage_users.php');
$membershipPlansUrl = url_for('admin/membership_plans.php');
$workoutPlansUrl = url_for('admin/workout_plans.php');
$classScheduleUrl = url_for('admin/class_schedule.php');
$progressUrl = url_for('admin/progress.php');
$gymTipsUrl = url_for('admin/gym_tips.php');
$paymentsUrl = url_for('admin/payments.php');
$reportsUrl = url_for('admin/reports.php');
$logoutUrl = url_for('logout.php');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/
function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = ?
    ");
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}

function get_columns(PDO $pdo, string $table): array
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
    $columns = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $columns[] = $row['Field'];
    }

    return $columns;
}

function pick_column(array $columns, array $choices): ?string
{
    foreach ($choices as $choice) {
        if (in_array($choice, $columns, true)) {
            return $choice;
        }
    }
    return null;
}

function mask_email(?string $email): string
{
    $email = trim((string) $email);

    if ($email === '' || !str_contains($email, '@')) {
        return 'Hidden';
    }

    [$name, $domain] = explode('@', $email, 2);

    $nameMasked = strlen($name) <= 2
        ? substr($name, 0, 1) . str_repeat('*', max(1, strlen($name) - 1))
        : substr($name, 0, 2) . str_repeat('*', max(3, strlen($name) - 2));

    $domainParts = explode('.', $domain);
    $mainDomain = $domainParts[0] ?? '';
    $ext = count($domainParts) > 1 ? '.' . implode('.', array_slice($domainParts, 1)) : '';

    $domainMasked = $mainDomain !== ''
        ? substr($mainDomain, 0, 1) . str_repeat('*', max(2, strlen($mainDomain) - 1))
        : '***';

    return $nameMasked . '@' . $domainMasked . $ext;
}

function format_date(?string $date): string
{
    if (!$date) {
        return '—';
    }

    try {
        return (new DateTime($date))->format('M d, Y');
    } catch (Throwable $e) {
        return '—';
    }
}

function badge_class(string $status): string
{
    $status = strtolower(trim($status));

    return match ($status) {
        'active', 'approved', 'enabled' => 'badge green',
        'suspended', 'blocked', 'disabled' => 'badge red',
        'inactive' => 'badge gray',
        default => 'badge gray',
    };
}

function display_label(?string $value, string $fallback = '—'): string
{
    $value = trim((string) $value);

    if ($value === '') {
        return $fallback;
    }

    return ucwords(strtolower($value));
}

function bind_all(PDOStatement $stmt, array $params): void
{
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
}

function page_link(int $targetPage): string
{
    $query = $_GET;
    $query['page'] = $targetPage;
    return '?' . http_build_query($query);
}

/*
|--------------------------------------------------------------------------
| Validate users table and columns
|--------------------------------------------------------------------------
*/
if (!table_exists($pdo, 'users')) {
    exit('The users table does not exist in database: ' . e(DB_NAME));
}

$columns = get_columns($pdo, 'users');

$idCol = pick_column($columns, ['id', 'user_id']);
$usernameCol = pick_column($columns, ['username', 'user_name', 'full_name', 'name']);
$fullNameCol = pick_column($columns, ['full_name', 'fullname', 'name']);
$emailCol = pick_column($columns, ['email', 'user_email']);
$passwordCol = pick_column($columns, ['password_hash', 'password', 'user_password', 'pass_hash']);
$roleCol = pick_column($columns, ['role', 'user_role']);
$statusCol = pick_column($columns, ['status', 'account_status']);
$createdCol = pick_column($columns, ['created_at', 'registered_at', 'created_on']);

$hasSeparateFullName = $fullNameCol !== null && $fullNameCol !== $usernameCol;

if (!$idCol || !$usernameCol || !$emailCol || !$passwordCol) {
    exit('Required columns not found. Make sure users table has id, username/full_name, email, and password/password_hash.');
}

/*
|--------------------------------------------------------------------------
| CRUD Actions
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = trim((string) ($_POST['action'] ?? ''));

    try {
        if ($action === 'create_user') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $status = trim((string) ($_POST['status'] ?? 'active'));
            $password = (string) ($_POST['password'] ?? '');

            if ($username === '' || $email === '' || $password === '') {
                throw new RuntimeException('Username, email, and password are required.');
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Please enter a valid email address.');
            }

            if (strlen($password) < PASSWORD_MIN_LENGTH) {
                throw new RuntimeException('Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.');
            }

            if ($statusCol && !in_array(strtolower($status), ['active', 'inactive', 'suspended'], true)) {
                $status = 'active';
            }

            $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM `users` WHERE `$usernameCol` = ? OR `$emailCol` = ?");
            $checkStmt->execute([$username, $email]);

            if ((int) $checkStmt->fetchColumn() > 0) {
                throw new RuntimeException('Username or email already exists.');
            }

            $insertColumns = [];
            $insertValues = [];
            $insertParams = [];

            $insertColumns[] = "`$usernameCol`";
            $insertValues[] = '?';
            $insertParams[] = $username;

            if ($hasSeparateFullName) {
                $insertColumns[] = "`$fullNameCol`";
                $insertValues[] = '?';
                $insertParams[] = $fullName;
            }

            $insertColumns[] = "`$emailCol`";
            $insertValues[] = '?';
            $insertParams[] = $email;

            $insertColumns[] = "`$passwordCol`";
            $insertValues[] = '?';
            $insertParams[] = password_hash($password, PASSWORD_DEFAULT);

            if ($roleCol) {
                $insertColumns[] = "`$roleCol`";
                $insertValues[] = '?';
                $insertParams[] = 'user';
            }

            if ($statusCol) {
                $insertColumns[] = "`$statusCol`";
                $insertValues[] = '?';
                $insertParams[] = strtolower($status);
            }

            $sql = "INSERT INTO `users` (" . implode(', ', $insertColumns) . ") VALUES (" . implode(', ', $insertValues) . ")";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($insertParams);

            set_flash('success', 'User created successfully.');
            redirect($manageUsersUrl);
        }

        if ($action === 'update_user') {
            $userId = (int) ($_POST['user_id'] ?? 0);
            $username = trim((string) ($_POST['username'] ?? ''));
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $status = trim((string) ($_POST['status'] ?? 'active'));
            $password = (string) ($_POST['password'] ?? '');

            if ($userId <= 0) {
                throw new RuntimeException('Invalid user ID.');
            }

            if ($username === '' || $email === '') {
                throw new RuntimeException('Username and email are required.');
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Please enter a valid email address.');
            }

            if ($password !== '' && strlen($password) < PASSWORD_MIN_LENGTH) {
                throw new RuntimeException('New password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.');
            }

            $userCheckSql = "SELECT `$idCol` AS id";
            if ($roleCol) {
                $userCheckSql .= ", `$roleCol` AS role";
            }
            $userCheckSql .= " FROM `users` WHERE `$idCol` = ? LIMIT 1";

            $userStmt = $pdo->prepare($userCheckSql);
            $userStmt->execute([$userId]);
            $targetUser = $userStmt->fetch(PDO::FETCH_ASSOC);

            if (!$targetUser) {
                throw new RuntimeException('User not found.');
            }

            if ($roleCol && strtolower((string) ($targetUser['role'] ?? 'user')) === 'admin') {
                throw new RuntimeException('Admin account cannot be edited here.');
            }

            $dupStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM `users`
                WHERE (`$usernameCol` = ? OR `$emailCol` = ?)
                  AND `$idCol` <> ?
            ");
            $dupStmt->execute([$username, $email, $userId]);

            if ((int) $dupStmt->fetchColumn() > 0) {
                throw new RuntimeException('Username or email already exists.');
            }

            $setParts = [];
            $updateParams = [];

            $setParts[] = "`$usernameCol` = ?";
            $updateParams[] = $username;

            if ($hasSeparateFullName) {
                $setParts[] = "`$fullNameCol` = ?";
                $updateParams[] = $fullName;
            }

            $setParts[] = "`$emailCol` = ?";
            $updateParams[] = $email;

            if ($statusCol) {
                if (!in_array(strtolower($status), ['active', 'inactive', 'suspended'], true)) {
                    $status = 'active';
                }
                $setParts[] = "`$statusCol` = ?";
                $updateParams[] = strtolower($status);
            }

            if ($password !== '') {
                $setParts[] = "`$passwordCol` = ?";
                $updateParams[] = password_hash($password, PASSWORD_DEFAULT);
            }

            $updateParams[] = $userId;

            $sql = "
                UPDATE `users`
                SET " . implode(', ', $setParts) . "
                WHERE `$idCol` = ?
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($updateParams);

            set_flash('success', 'User updated successfully.');
            redirect($manageUsersUrl);
        }

        if ($action === 'delete_user') {
            $userId = (int) ($_POST['user_id'] ?? 0);

            if ($userId <= 0) {
                throw new RuntimeException('Invalid user ID.');
            }

            $checkSql = "SELECT `$idCol` AS id";
            if ($roleCol) {
                $checkSql .= ", `$roleCol` AS role";
            }
            $checkSql .= " FROM `users` WHERE `$idCol` = ? LIMIT 1";

            $stmt = $pdo->prepare($checkSql);
            $stmt->execute([$userId]);
            $targetUser = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$targetUser) {
                throw new RuntimeException('User not found.');
            }

            if ($roleCol && strtolower((string) ($targetUser['role'] ?? 'user')) === 'admin') {
                throw new RuntimeException('Admin account cannot be deleted here.');
            }

            $deleteStmt = $pdo->prepare("DELETE FROM `users` WHERE `$idCol` = ?");
            $deleteStmt->execute([$userId]);

            set_flash('success', 'User deleted successfully.');
            redirect($manageUsersUrl);
        }
    } catch (Throwable $e) {
        set_flash('error', $e->getMessage());
        redirect($manageUsersUrl);
    }
}

$success = get_flash('success');
$error = get_flash('error');

/*
|--------------------------------------------------------------------------
| Filters
|--------------------------------------------------------------------------
*/
$search = trim($_GET['search'] ?? '');
$roleFilter = trim($_GET['role'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 8;

$where = [];
$params = [];

if ($roleCol) {
    $where[] = "LOWER(`$roleCol`) <> 'admin'";
}

if ($search !== '') {
    $searchParts = [];
    $searchableColumns = array_filter([$usernameCol, $hasSeparateFullName ? $fullNameCol : null, $emailCol, $roleCol, $statusCol]);

    foreach (array_values($searchableColumns) as $index => $col) {
        $param = ':search' . $index;
        $searchParts[] = "`$col` LIKE $param";
        $params[$param] = '%' . $search . '%';
    }

    if ($searchParts) {
        $where[] = '(' . implode(' OR ', $searchParts) . ')';
    }
}

if ($roleFilter !== '' && $roleCol && strtolower($roleFilter) !== 'admin') {
    $where[] = "`$roleCol` = :role";
    $params[':role'] = $roleFilter;
}

if ($statusFilter !== '' && $statusCol) {
    $where[] = "`$statusCol` = :status";
    $params[':status'] = $statusFilter;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/*
|--------------------------------------------------------------------------
| Count
|--------------------------------------------------------------------------
*/
$countSql = "SELECT COUNT(*) FROM `users` $whereSql";
$countStmt = $pdo->prepare($countSql);
bind_all($countStmt, $params);
$countStmt->execute();
$totalUsersFiltered = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalUsersFiltered / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

/*
|--------------------------------------------------------------------------
| Data Query
|--------------------------------------------------------------------------
*/
$selectParts = [
    "`$idCol` AS id",
    "`$usernameCol` AS username",
    $hasSeparateFullName ? "`$fullNameCol` AS full_name" : "NULL AS full_name",
    "`$emailCol` AS email",
    $roleCol ? "`$roleCol` AS role" : "'user' AS role",
    $statusCol ? "`$statusCol` AS status" : "'active' AS status",
    $createdCol ? "`$createdCol` AS created_at" : "NULL AS created_at",
];

$dataSql = "
    SELECT " . implode(', ', $selectParts) . "
    FROM `users`
    $whereSql
    ORDER BY `$idCol` DESC
    LIMIT :limit OFFSET :offset
";

$dataStmt = $pdo->prepare($dataSql);
bind_all($dataStmt, $params);
$dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$dataStmt->execute();
$users = $dataStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Stats (admins excluded)
|--------------------------------------------------------------------------
*/
if ($roleCol) {
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM `users`
        WHERE LOWER(`$roleCol`) <> 'admin'
    ");
    $totalAll = (int) $stmt->fetchColumn();
} else {
    $totalAll = (int) $pdo->query("SELECT COUNT(*) FROM `users`")->fetchColumn();
}

if ($statusCol && $roleCol) {
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM `users`
        WHERE LOWER(`$roleCol`) <> 'admin'
          AND LOWER(`$statusCol`) = 'active'
    ");
    $totalActive = (int) $stmt->fetchColumn();

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM `users`
        WHERE LOWER(`$roleCol`) <> 'admin'
          AND LOWER(`$statusCol`) = 'inactive'
    ");
    $totalInactive = (int) $stmt->fetchColumn();

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM `users`
        WHERE LOWER(`$roleCol`) <> 'admin'
          AND LOWER(`$statusCol`) = 'suspended'
    ");
    $totalSuspended = (int) $stmt->fetchColumn();
} else {
    $totalActive = $totalAll;
    $totalInactive = 0;
    $totalSuspended = 0;
}

/*
|--------------------------------------------------------------------------
| Filter Options
|--------------------------------------------------------------------------
*/
$roles = [];
if ($roleCol) {
    $stmt = $pdo->query("
        SELECT DISTINCT `$roleCol` AS value
        FROM `users`
        WHERE `$roleCol` IS NOT NULL
          AND `$roleCol` <> ''
          AND LOWER(`$roleCol`) <> 'admin'
        ORDER BY `$roleCol` ASC
    ");
    $roles = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

$statuses = [];
if ($statusCol) {
    $stmt = $pdo->query("
        SELECT DISTINCT `$statusCol` AS value
        FROM `users`
        WHERE `$statusCol` IS NOT NULL
          AND `$statusCol` <> ''
        ORDER BY `$statusCol` ASC
    ");
    $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - <?= e(APP_NAME) ?></title>

    <link rel="stylesheet" href="<?= e($styleCssUrl) ?>?v=<?= time() ?>">
    <link rel="stylesheet" href="<?= e(url_for('assets/admin-white-theme.css')) ?>?v=<?= time() ?>">
    <script src="<?= e(url_for('assets/session-timeout.js')) ?>?v=<?= time() ?>"></script>
    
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
                        <a href="<?= e($dashboardUrl) ?>" class="admin-nav-item <?= $currentPage === 'admin_dashboard.php' ? 'active' : '' ?>">
                            📊 Dashboard
                        </a>
                        <a href="<?= e($reportsUrl) ?>" class="admin-nav-item <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
                            📈 Analytics
                        </a>
                    </div>
                </div>

                <div class="admin-nav-section">
                    <div class="admin-nav-label">MANAGEMENT</div>
                    <div class="admin-nav-menu">
                        <a href="<?= e($manageUsersUrl) ?>" class="admin-nav-item <?= $currentPage === 'manage_users.php' ? 'active' : '' ?>">
                            👥 Users
                        </a>
                        <a href="<?= e($membershipPlansUrl) ?>" class="admin-nav-item <?= $currentPage === 'membership_plans.php' ? 'active' : '' ?>">
                            💳 Membership Plans
                        </a>
                        <a href="<?= e($workoutPlansUrl) ?>" class="admin-nav-item <?= $currentPage === 'workout_plans.php' ? 'active' : '' ?>">
                            💪 Workout Plans
                        </a>
                        <a href="<?= e($classScheduleUrl) ?>" class="admin-nav-item <?= $currentPage === 'class_schedule.php' ? 'active' : '' ?>">
                            📅 Class Schedule
                        </a>
                    </div>
                </div>

                <div class="admin-nav-section">
                    <div class="admin-nav-label">OPERATIONS</div>
                    <div class="admin-nav-menu">
                        <a href="<?= e($progressUrl) ?>" class="admin-nav-item <?= $currentPage === 'progress.php' ? 'active' : '' ?>">
                            📊 Progress Tracking
                        </a>
                        <a href="<?= e($paymentsUrl) ?>" class="admin-nav-item <?= $currentPage === 'payments.php' ? 'active' : '' ?>">
                            💰 Payments
                        </a>
                        <a href="<?= e($gymTipsUrl) ?>" class="admin-nav-item <?= $currentPage === 'gym_tips.php' ? 'active' : '' ?>">
                            💡 Gym Tips
                        </a>
                    </div>
                </div>

                <div class="admin-nav-section">
                    <div class="admin-nav-label">ACCOUNT</div>
                    <div class="admin-nav-menu">
                        <a href="<?= e($logoutUrl) ?>" class="admin-nav-item">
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
                        <span class="eyebrow">User Management</span>
                        <h1>Manage Users</h1>
                        <p class="muted">
                            View limited user details while protecting private information.
                        </p>

                        <div class="inline-actions" style="margin-top:18px;">
                            <a href="<?= e($dashboardUrl) ?>" class="btn btn-secondary">Back to Dashboard</a>
                            <button type="button" class="btn btn-primary" id="openCreateModal">➕ Add User</button>
                        </div>
                    </div>

                    <div class="admin-hero-card">
                        <span>Admin Panel</span>
                        <strong>User Management</strong>
                        <small>Manage member accounts, roles, and access permissions</small>
                    </div>
                </section>

                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <?= e($success) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <div class="privacy-note" style="background: #fef3c7 !important; border: 1px solid #fbbf24 !important; color: #92400e !important; padding: 12px 16px !important; border-radius: 8px !important; margin-bottom: 20px !important; font-size: 12px !important;">
                    🔒 Only safe account details are shown here. Hidden fields include password hash, phone number,
                    address, OTP, reset token, and other sensitive user data.
                </div>

                <section class="admin-stats-grid">
                    <div class="admin-stat-tile">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #3b82f6, #2563eb); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                👥
                            </div>
                            <span>Total Users</span>
                        </div>
                        <strong><?= e($totalAll) ?></strong>
                        <small>All registered members</small>
                    </div>
                    <div class="admin-stat-tile">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #22c55e, #16a34a); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                ✅
                            </div>
                            <span>Active Accounts</span>
                        </div>
                        <strong><?= e($totalActive) ?></strong>
                        <small>Currently active users</small>
                    </div>
                    <div class="admin-stat-tile">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #6b7280, #4b5563); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                💤
                            </div>
                            <span>Inactive Accounts</span>
                        </div>
                        <strong><?= e($totalInactive) ?></strong>
                        <small>Dormant user accounts</small>
                    </div>
                    <div class="admin-stat-tile">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #ef4444, #dc2626); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                🚫
                            </div>
                            <span>Suspended Accounts</span>
                        </div>
                        <strong><?= e($totalSuspended) ?></strong>
                        <small>Blocked or restricted</small>
                    </div>
                </section>

                <section class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Search & Filter Users</h2>
                    </div>

                    <form method="GET" style="padding: 20px !important; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; align-items: end;">
                    <div class="field">
                        <label for="search">Search</label>
                        <input type="text" name="search" id="search" placeholder="Search user..."
                            value="<?= e($search) ?>">
                    </div>

                    <div class="field">
                        <label for="role">Role</label>
                        <select name="role" id="role">
                            <option value="">All Roles</option>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= e((string) $role) ?>" <?= $roleFilter === (string) $role ? 'selected' : '' ?>>
                                    <?= e(ucfirst((string) $role)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label for="status">Status</label>
                        <select name="status" id="status">
                            <option value="">All Status</option>
                            <?php foreach ($statuses as $status): ?>
                                <option value="<?= e((string) $status) ?>" <?= $statusFilter === (string) $status ? 'selected' : '' ?>>
                                    <?= e(ucfirst((string) $status)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="display: flex; gap: 8px;">
                        <button type="submit" class="btn btn-primary">Apply</button>
                        <a href="<?= e($manageUsersUrl) ?>" class="btn btn-secondary">Reset</a>
                    </div>
                </form>
                </section>

                <section class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>All Users</h2>
                        <div style="font-size: 12px; color: #6b7280;">
                            Showing <?= e(count($users)) ?> of <?= e($totalUsersFiltered) ?> users
                        </div>
                    </div>

                    <div class="payment-table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>User</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$users): ?>
                                <tr>
                                    <td colspan="7" class="empty">No users found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td>#<?= e($user['id']) ?></td>
                                        <td><?= e($user['username']) ?></td>
                                        <td><?= e(mask_email($user['email'] ?? null)) ?></td>
                                        <td><span class="role-pill"><?= e(display_label($user['role'] ?? 'user')) ?></span></td>
                                        <td>
                                            <span class="<?= e(badge_class((string) ($user['status'] ?? 'inactive'))) ?>">
                                                <?= e(display_label($user['status'] ?? 'inactive')) ?>
                                            </span>
                                        </td>
                                        <td><?= e(format_date($user['created_at'] ?? null)) ?></td>
                                        <td>
                                            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                                <button type="button" class="btn btn-secondary view-btn"
                                                    data-id="<?= e($user['id']) ?>" data-username="<?= e($user['username']) ?>"
                                                    data-email="<?= e(mask_email($user['email'] ?? null)) ?>"
                                                    data-role="<?= e(display_label($user['role'] ?? 'user')) ?>"
                                                    data-status="<?= e(display_label($user['status'] ?? 'inactive')) ?>"
                                                    data-created="<?= e(format_date($user['created_at'] ?? null)) ?>">
                                                    View
                                                </button>

                                                <button type="button" class="btn btn-secondary edit-btn"
                                                    data-id="<?= e($user['id']) ?>" data-username="<?= e($user['username']) ?>"
                                                    data-full-name="<?= e($user['full_name'] ?? '') ?>"
                                                    data-email="<?= e($user['email'] ?? '') ?>"
                                                    data-status="<?= e(strtolower((string) ($user['status'] ?? 'active'))) ?>">
                                                    Edit
                                                </button>

                                                <form method="POST" onsubmit="return confirm('Delete this user?');"
                                                    style="margin:0;">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="delete_user">
                                                    <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">
                                                    <button type="submit" class="btn btn-secondary">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="pagination">
                    <div>Showing <?= e(count($users)) ?> of <?= e($totalUsersFiltered) ?> filtered users</div>

                    <div class="page-links">
                        <?php if ($page > 1): ?>
                            <a href="<?= e(page_link($page - 1)) ?>" class="btn btn-secondary" style="font-size: 11px; padding: 6px 12px;">Previous</a>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <a href="<?= e(page_link($i)) ?>" class="btn <?= $i === $page ? 'btn-primary' : 'btn-secondary' ?>" style="font-size: 11px; padding: 6px 12px;">
                                <?= e($i) ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="<?= e(page_link($page + 1)) ?>" class="btn btn-secondary" style="font-size: 11px; padding: 6px 12px;">Next</a>
                        <?php endif; ?>
                        </div>
                    </div>
                </section>
            </div>
        </main>
    </div>

    <!-- View Modal -->
    <div class="modal" id="userModal">
        <div class="modal-card">
            <button type="button" class="close-btn" id="closeModal">×</button>
            <h2 class="modal-title">Limited User View</h2>
            <p class="modal-text">Sensitive information is hidden for user privacy.</p>

            <div class="detail-grid">
                <div class="detail-item">
                    <span>User ID</span>
                    <strong id="mId">—</strong>
                </div>
                <div class="detail-item">
                    <span>Username</span>
                    <strong id="mUsername">—</strong>
                </div>
                <div class="detail-item">
                    <span>Email</span>
                    <strong id="mEmail">—</strong>
                </div>
                <div class="detail-item">
                    <span>Role</span>
                    <strong id="mRole">—</strong>
                </div>
                <div class="detail-item">
                    <span>Status</span>
                    <strong id="mStatus">—</strong>
                </div>
                <div class="detail-item">
                    <span>Joined</span>
                    <strong id="mCreated">—</strong>
                </div>
            </div>

            <div class="hidden-box">
                Hidden fields: password hash, phone number, address, OTP, reset token, and other personal details.
            </div>
        </div>
    </div>

    <!-- Create / Edit Modal -->
    <div class="modal" id="userFormModal">
        <div class="modal-card">
            <button type="button" class="close-btn" id="closeUserFormModal">×</button>
            <h2 class="modal-title" id="userFormTitle">Add User</h2>
            <p class="modal-text" id="userFormSubtitle">Create a new regular user account.</p>

            <form method="POST" id="userCrudForm">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" id="formAction" value="create_user">
                <input type="hidden" name="user_id" id="formUserId" value="">

                <div class="detail-grid">
                    <div class="field">
                        <label for="formUsername">Username</label>
                        <input type="text" name="username" id="formUsername" required>
                    </div>

                    <div class="field">
                        <label for="formFullName">Full Name</label>
                        <input type="text" name="full_name" id="formFullName">
                    </div>

                    <div class="field">
                        <label for="formEmail">Email</label>
                        <input type="email" name="email" id="formEmail" required>
                    </div>

                    <div class="field">
                        <label for="formStatus">Status</label>
                        <select name="status" id="formStatus">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </div>

                    <div class="field" style="grid-column: 1 / -1;">
                        <label for="formPassword">Password</label>
                        <input type="password" name="password" id="formPassword"
                            placeholder="Required for create, optional for edit">
                    </div>
                </div>

                <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:18px; flex-wrap:wrap;">
                    <button type="button" class="btn btn-secondary" id="cancelUserFormBtn">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="saveUserBtn">Save User</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const modal = document.getElementById('userModal');
        const closeModal = document.getElementById('closeModal');
        const viewButtons = document.querySelectorAll('.view-btn');

        const mId = document.getElementById('mId');
        const mUsername = document.getElementById('mUsername');
        const mEmail = document.getElementById('mEmail');
        const mRole = document.getElementById('mRole');
        const mStatus = document.getElementById('mStatus');
        const mCreated = document.getElementById('mCreated');

        viewButtons.forEach(button => {
            button.addEventListener('click', () => {
                mId.textContent = '#' + (button.dataset.id || '—');
                mUsername.textContent = button.dataset.username || '—';
                mEmail.textContent = button.dataset.email || '—';
                mRole.textContent = button.dataset.role || '—';
                mStatus.textContent = button.dataset.status || '—';
                mCreated.textContent = button.dataset.created || '—';
                modal.classList.add('show');
            });
        });

        closeModal.addEventListener('click', () => {
            modal.classList.remove('show');
        });

        modal.addEventListener('click', (e) => {
            if (e.target === modal) {
                modal.classList.remove('show');
            }
        });

        const userFormModal = document.getElementById('userFormModal');
        const closeUserFormModal = document.getElementById('closeUserFormModal');
        const cancelUserFormBtn = document.getElementById('cancelUserFormBtn');
        const openCreateModal = document.getElementById('openCreateModal');
        const editButtons = document.querySelectorAll('.edit-btn');

        const userFormTitle = document.getElementById('userFormTitle');
        const userFormSubtitle = document.getElementById('userFormSubtitle');
        const formAction = document.getElementById('formAction');
        const formUserId = document.getElementById('formUserId');
        const formUsername = document.getElementById('formUsername');
        const formFullName = document.getElementById('formFullName');
        const formEmail = document.getElementById('formEmail');
        const formStatus = document.getElementById('formStatus');
        const formPassword = document.getElementById('formPassword');
        const saveUserBtn = document.getElementById('saveUserBtn');

        function openCreateUserModal() {
            userFormTitle.textContent = 'Add User';
            userFormSubtitle.textContent = 'Create a new regular user account.';
            formAction.value = 'create_user';
            formUserId.value = '';
            formUsername.value = '';
            formFullName.value = '';
            formEmail.value = '';
            formStatus.value = 'active';
            formPassword.value = '';
            formPassword.placeholder = 'Required for create';
            saveUserBtn.textContent = 'Create User';
            userFormModal.classList.add('show');
        }

        function openEditUserModal(button) {
            userFormTitle.textContent = 'Edit User';
            userFormSubtitle.textContent = 'Update user details. Leave password blank to keep the current password.';
            formAction.value = 'update_user';
            formUserId.value = button.dataset.id || '';
            formUsername.value = button.dataset.username || '';
            formFullName.value = button.dataset.fullName || '';
            formEmail.value = button.dataset.email || '';
            formStatus.value = button.dataset.status || 'active';
            formPassword.value = '';
            formPassword.placeholder = 'Leave blank to keep current password';
            saveUserBtn.textContent = 'Update User';
            userFormModal.classList.add('show');
        }

        openCreateModal.addEventListener('click', openCreateUserModal);

        editButtons.forEach(button => {
            button.addEventListener('click', () => openEditUserModal(button));
        });

        function closeCrudModal() {
            userFormModal.classList.remove('show');
        }

        closeUserFormModal.addEventListener('click', closeCrudModal);
        cancelUserFormBtn.addEventListener('click', closeCrudModal);

        userFormModal.addEventListener('click', (e) => {
            if (e.target === userFormModal) {
                closeCrudModal();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                modal.classList.remove('show');
                userFormModal.classList.remove('show');
            }
        });

        document.querySelectorAll('.logout-link').forEach(function (link) {
            link.addEventListener('click', function (e) {
                const confirmed = confirm('Are you sure you want to log out?');
                if (!confirmed) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>

</html>
