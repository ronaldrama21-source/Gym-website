<?php
require_once __DIR__ . '/../functions.php';
require_user_role();

$user = current_user();
$pdo = db();
$currentPage = 'membership';

$success = get_flash('success');
$error = get_flash('error');

function ms_table_exists(PDO $pdo, string $table): bool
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

function ms_column_exists(PDO $pdo, string $table, string $column): bool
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

function ms_first_existing_column(PDO $pdo, string $table, array $columns): ?string
{
    foreach ($columns as $column) {
        if (ms_column_exists($pdo, $table, $column)) {
            return $column;
        }
    }
    return null;
}

function ms_parse_months($value): int
{
    if ($value === null || $value === '') {
        return 0;
    }

    if (is_numeric($value)) {
        return max(0, (int) $value);
    }

    if (preg_match('/\d+/', (string) $value, $matches)) {
        return max(0, (int) $matches[0]);
    }

    return 0;
}

$userId = (int) ($user['id'] ?? 0);

$membershipPlan = 'No plan selected yet';
$membershipStatus = 'Inactive';
$planPrice = '—';
$startDate = 'Not set';
$endDate = 'Not set';
$latestPayment = 'No payment yet';
$totalPlans = 0;
$activePlans = 0;
$availablePlans = [];
$currentPlanId = 0;

/* -------------------------------------------------------
   detect admin membership plan source table
------------------------------------------------------- */
$planTable = null;
if (ms_table_exists($pdo, 'membership_plans')) {
    $planTable = 'membership_plans';
} elseif (ms_table_exists($pdo, 'plans')) {
    $planTable = 'plans';
}

$planIdCol = null;
$planNameCol = null;
$planDurationCol = null;
$planPriceCol = null;
$planSessionsCol = null;
$planStatusCol = null;
$planFeaturesCol = null;

if ($planTable) {
    $planIdCol = 'id';
    $planNameCol = ms_first_existing_column($pdo, $planTable, ['plan_name', 'name', 'title']);
    $planDurationCol = ms_first_existing_column($pdo, $planTable, ['duration_months', 'duration', 'months']);
    $planPriceCol = ms_first_existing_column($pdo, $planTable, ['price', 'amount']);
    $planSessionsCol = ms_first_existing_column($pdo, $planTable, ['sessions_per_week', 'sessions']);
    $planStatusCol = ms_first_existing_column($pdo, $planTable, ['status']);
    $planFeaturesCol = ms_first_existing_column($pdo, $planTable, ['features', 'description', 'details']);

    $stmt = $pdo->query("SELECT COUNT(*) FROM {$planTable}");
    $totalPlans = (int) $stmt->fetchColumn();

    if ($planStatusCol) {
        $stmt = $pdo->query("SELECT COUNT(*) FROM {$planTable} WHERE LOWER({$planStatusCol}) = 'active'");
        $activePlans = (int) $stmt->fetchColumn();
    } else {
        $activePlans = $totalPlans;
    }
}

/* -------------------------------------------------------
   user avails a plan created by admin
------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['avail_plan_id'])) {
    if (function_exists('verify_csrf')) {
        verify_csrf();
    }

    $selectedPlanId = (int) ($_POST['avail_plan_id'] ?? 0);

    if (!$planTable || $selectedPlanId <= 0) {
        set_flash('error', 'Unable to avail the selected plan.');
        header('Location: membership.php');
        exit;
    }

    if (!ms_table_exists($pdo, 'memberships') || !ms_column_exists($pdo, 'memberships', 'user_id')) {
        set_flash('error', 'Membership table is not ready yet.');
        header('Location: membership.php');
        exit;
    }

    $selectFields = ["{$planIdCol} AS plan_id"];
    if ($planNameCol) {
        $selectFields[] = "{$planNameCol} AS plan_name";
    }
    if ($planDurationCol) {
        $selectFields[] = "{$planDurationCol} AS duration_value";
    }
    if ($planPriceCol) {
        $selectFields[] = "{$planPriceCol} AS price_value";
    }
    if ($planSessionsCol) {
        $selectFields[] = "{$planSessionsCol} AS sessions_value";
    }
    if ($planStatusCol) {
        $selectFields[] = "{$planStatusCol} AS status_value";
    }
    if ($planFeaturesCol) {
        $selectFields[] = "{$planFeaturesCol} AS features_value";
    }

    $stmt = $pdo->prepare("
        SELECT " . implode(', ', $selectFields) . "
        FROM {$planTable}
        WHERE {$planIdCol} = ?
        LIMIT 1
    ");
    $stmt->execute([$selectedPlanId]);
    $selectedPlan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$selectedPlan) {
        set_flash('error', 'Selected plan was not found.');
        header('Location: membership.php');
        exit;
    }

    $selectedStatus = strtolower((string) ($selectedPlan['status_value'] ?? 'active'));
    if ($planStatusCol && $selectedStatus !== 'active') {
        set_flash('error', 'This plan is currently unavailable.');
        header('Location: membership.php');
        exit;
    }

    $today = date('Y-m-d');
    $months = ms_parse_months($selectedPlan['duration_value'] ?? 0);
    $computedEndDate = $today;

    if ($months > 0) {
        $date = new DateTime($today);
        $date->modify('+' . $months . ' month');
        $computedEndDate = $date->format('Y-m-d');
    }

    $membershipData = [];

    if (ms_column_exists($pdo, 'memberships', 'user_id')) {
        $membershipData['user_id'] = $userId;
    }

    if (ms_column_exists($pdo, 'memberships', 'plan_id')) {
        $membershipData['plan_id'] = (int) ($selectedPlan['plan_id'] ?? 0);
    }

    if (ms_column_exists($pdo, 'memberships', 'membership_plan_id')) {
        $membershipData['membership_plan_id'] = (int) ($selectedPlan['plan_id'] ?? 0);
    }

    if (ms_column_exists($pdo, 'memberships', 'plan_name')) {
        $membershipData['plan_name'] = (string) ($selectedPlan['plan_name'] ?? 'Selected Plan');
    }

    if (ms_column_exists($pdo, 'memberships', 'status')) {
        $membershipData['status'] = 'Active';
    }

    if (ms_column_exists($pdo, 'memberships', 'price')) {
        $membershipData['price'] = (float) ($selectedPlan['price_value'] ?? 0);
    }

    if (ms_column_exists($pdo, 'memberships', 'duration_months')) {
        $membershipData['duration_months'] = $months;
    }

    if (ms_column_exists($pdo, 'memberships', 'duration')) {
        $membershipData['duration'] = (string) ($selectedPlan['duration_value'] ?? $months);
    }

    if (ms_column_exists($pdo, 'memberships', 'sessions_per_week')) {
        $membershipData['sessions_per_week'] = (string) ($selectedPlan['sessions_value'] ?? '');
    }

    if (ms_column_exists($pdo, 'memberships', 'sessions')) {
        $membershipData['sessions'] = (string) ($selectedPlan['sessions_value'] ?? '');
    }

    if (ms_column_exists($pdo, 'memberships', 'features')) {
        $membershipData['features'] = (string) ($selectedPlan['features_value'] ?? '');
    }

    if (ms_column_exists($pdo, 'memberships', 'description')) {
        $membershipData['description'] = (string) ($selectedPlan['features_value'] ?? '');
    }

    if (ms_column_exists($pdo, 'memberships', 'start_date')) {
        $membershipData['start_date'] = $today;
    }

    if (ms_column_exists($pdo, 'memberships', 'end_date')) {
        $membershipData['end_date'] = $computedEndDate;
    }

    if (ms_column_exists($pdo, 'memberships', 'updated_at')) {
        $membershipData['updated_at'] = date('Y-m-d H:i:s');
    }

    $stmt = $pdo->prepare("SELECT id FROM memberships WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $existingMembershipId = (int) ($stmt->fetchColumn() ?: 0);

    if ($existingMembershipId > 0) {
        $setParts = [];
        $values = [];

        foreach ($membershipData as $column => $value) {
            if ($column === 'user_id') {
                continue;
            }
            $setParts[] = "{$column} = ?";
            $values[] = $value;
        }

        if ($setParts) {
            $values[] = $existingMembershipId;
            $sql = "UPDATE memberships SET " . implode(', ', $setParts) . " WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($values);
        }
    } else {
        if (ms_column_exists($pdo, 'memberships', 'created_at')) {
            $membershipData['created_at'] = date('Y-m-d H:i:s');
        }

        $columns = array_keys($membershipData);
        $placeholders = array_fill(0, count($columns), '?');
        $values = array_values($membershipData);

        $sql = "INSERT INTO memberships (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($values);
    }

    set_flash('success', 'You have successfully availed the selected membership plan.');
    header('Location: membership.php');
    exit;
}

/* -------------------------------------------------------
   current user membership
------------------------------------------------------- */
if (ms_table_exists($pdo, 'memberships')) {
    $hasUserId = ms_column_exists($pdo, 'memberships', 'user_id');
    $hasPlanName = ms_column_exists($pdo, 'memberships', 'plan_name');
    $hasStatus = ms_column_exists($pdo, 'memberships', 'status');
    $hasPrice = ms_column_exists($pdo, 'memberships', 'price');
    $hasStartDate = ms_column_exists($pdo, 'memberships', 'start_date');
    $hasEndDate = ms_column_exists($pdo, 'memberships', 'end_date');
    $hasPlanId = ms_first_existing_column($pdo, 'memberships', ['plan_id', 'membership_plan_id']);

    if ($hasUserId) {
        $fields = ['id'];
        if ($hasPlanName)
            $fields[] = 'plan_name';
        if ($hasStatus)
            $fields[] = 'status';
        if ($hasPrice)
            $fields[] = 'price';
        if ($hasStartDate)
            $fields[] = 'start_date';
        if ($hasEndDate)
            $fields[] = 'end_date';
        if ($hasPlanId)
            $fields[] = $hasPlanId;

        $sql = "SELECT " . implode(', ', $fields) . " FROM memberships WHERE user_id = ? ORDER BY id DESC LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
        $membership = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($membership) {
            if (!empty($membership['plan_name'])) {
                $membershipPlan = (string) $membership['plan_name'];
            }
            if (!empty($membership['status'])) {
                $membershipStatus = ucfirst((string) $membership['status']);
            }
            if (isset($membership['price']) && $membership['price'] !== null) {
                $planPrice = '₱' . number_format((float) $membership['price'], 2);
            }
            if (!empty($membership['start_date'])) {
                $startDate = date('F d, Y', strtotime((string) $membership['start_date']));
            }
            if (!empty($membership['end_date'])) {
                $endDate = date('F d, Y', strtotime((string) $membership['end_date']));
            }
            if ($hasPlanId && !empty($membership[$hasPlanId])) {
                $currentPlanId = (int) $membership[$hasPlanId];
            }
        }
    }
}

/* -------------------------------------------------------
   latest payment
------------------------------------------------------- */
if (ms_table_exists($pdo, 'payments')) {
    $hasUserId = ms_column_exists($pdo, 'payments', 'user_id');
    $hasAmount = ms_column_exists($pdo, 'payments', 'amount');
    $hasStatus = ms_column_exists($pdo, 'payments', 'status');
    $hasCreatedAt = ms_column_exists($pdo, 'payments', 'created_at');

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
            if (!empty($payment['status'])) {
                $parts[] = ucfirst((string) $payment['status']);
            }
            if (isset($payment['amount'])) {
                $parts[] = '₱' . number_format((float) $payment['amount'], 2);
            }
            if (!empty($payment['created_at'])) {
                $parts[] = date('M d, Y', strtotime((string) $payment['created_at']));
            }
            if ($parts) {
                $latestPayment = implode(' • ', $parts);
            }
        }
    }
}

/* -------------------------------------------------------
   fetch admin plans for user view
------------------------------------------------------- */
if ($planTable && $planNameCol) {
    $selectFields = [
        "{$planIdCol} AS id",
        "{$planNameCol} AS plan_name"
    ];

    if ($planDurationCol) {
        $selectFields[] = "{$planDurationCol} AS duration_value";
    }
    if ($planPriceCol) {
        $selectFields[] = "{$planPriceCol} AS price_value";
    }
    if ($planSessionsCol) {
        $selectFields[] = "{$planSessionsCol} AS sessions_value";
    }
    if ($planStatusCol) {
        $selectFields[] = "{$planStatusCol} AS status_value";
    }
    if ($planFeaturesCol) {
        $selectFields[] = "{$planFeaturesCol} AS features_value";
    }

    $sql = "SELECT " . implode(', ', $selectFields) . " FROM {$planTable}";
    if ($planStatusCol) {
        $sql .= " WHERE LOWER({$planStatusCol}) = 'active'";
        $sql .= " ORDER BY {$planIdCol} ASC";
    } else {
        $sql .= " ORDER BY {$planIdCol} ASC";
    }

    $stmt = $pdo->query($sql);
    $availablePlans = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$stylePath = __DIR__ . '/../assets/style.css';
$styleVersion = file_exists($stylePath) ? filemtime($stylePath) : time();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Membership | <?= e(APP_NAME) ?></title>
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
        <?php require __DIR__ . '/partials/sidebar.php'; ?>

        <main class="dashboard-main">
            <!-- Hero Section -->
            <section class="admin-hero-panel" style="margin-bottom: 40px;">
                <div>
                    <span class="eyebrow">MEMBERSHIP MANAGEMENT</span>
                    <h1>Your Membership</h1>
                    <p class="muted">Manage your gym membership, track your subscription status, and explore available membership plans.</p>
                </div>
            </section>

            <!-- What is Membership Section -->
            <section class="admin-panel" style="margin-bottom: 32px; background: linear-gradient(135deg, rgba(59, 130, 246, 0.05), rgba(139, 92, 246, 0.05)) !important;">
                <div class="admin-panel-content" style="padding: 24px;">
                    <div style="display: flex; gap: 20px; align-items: start;">
                        <div style="font-size: 48px; flex-shrink: 0;">💪</div>
                        <div>
                            <h3 style="color: #000000 !important; font-size: 18px !important; font-weight: 700 !important; margin: 0 0 12px 0;">What is Membership?</h3>
                            <p style="color: #374151 !important; font-size: 13px !important; line-height: 1.6; margin: 0 0 16px 0;">
                                A gym membership gives you access to our facilities, classes, and services. Choose from various plans designed to fit your fitness goals and schedule.
                            </p>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                                <div style="display: flex; gap: 8px; align-items: start;">
                                    <span style="color: #10b981 !important; font-size: 18px;">✓</span>
                                    <div>
                                        <strong style="color: #000000 !important; font-size: 13px !important; display: block; margin-bottom: 2px;">Access to Classes</strong>
                                        <span style="color: #6b7280 !important; font-size: 12px !important;">Book and attend fitness classes</span>
                                    </div>
                                </div>
                                <div style="display: flex; gap: 8px; align-items: start;">
                                    <span style="color: #10b981 !important; font-size: 18px;">✓</span>
                                    <div>
                                        <strong style="color: #000000 !important; font-size: 13px !important; display: block; margin-bottom: 2px;">Workout Plans</strong>
                                        <span style="color: #6b7280 !important; font-size: 12px !important;">Get personalized training programs</span>
                                    </div>
                                </div>
                                <div style="display: flex; gap: 8px; align-items: start;">
                                    <span style="color: #10b981 !important; font-size: 18px;">✓</span>
                                    <div>
                                        <strong style="color: #000000 !important; font-size: 13px !important; display: block; margin-bottom: 2px;">Progress Tracking</strong>
                                        <span style="color: #6b7280 !important; font-size: 12px !important;">Monitor your fitness journey</span>
                                    </div>
                                </div>
                                <div style="display: flex; gap: 8px; align-items: start;">
                                    <span style="color: #10b981 !important; font-size: 18px;">✓</span>
                                    <div>
                                        <strong style="color: #000000 !important; font-size: 13px !important; display: block; margin-bottom: 2px;">Gym Facilities</strong>
                                        <span style="color: #6b7280 !important; font-size: 12px !important;">Full access to equipment & amenities</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <?php if ($success): ?>
                <div class="alert alert-success"><?= e($success) ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <!-- Stats Section -->
            <section style="margin-bottom: 32px;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px;">
                    <div class="admin-stat-card stat-gradient-blue">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Total Plans</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-bottom: 4px;"><?= e((string) $totalPlans) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;">Available membership plans</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">📋</span>
                        </div>
                    </div>

                    <div class="admin-stat-card stat-gradient-green">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Active Plans</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-bottom: 4px;"><?= e((string) $activePlans) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;">Currently available</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">✅</span>
                        </div>
                    </div>

                    <div class="admin-stat-card <?= strtolower($membershipStatus) === 'active' ? 'stat-gradient-purple' : 'stat-gradient-orange' ?>">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Your Status</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-bottom: 4px;"><?= e($membershipStatus) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;">Membership status</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;"><?= strtolower($membershipStatus) === 'active' ? '🎯' : '⏸️' ?></span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Membership Details -->
            <section class="admin-panels-grid">
                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Membership Details</h2>
                        <span class="badge"><?= e($membershipStatus) ?></span>
                    </div>

                    <div class="overview-list">
                        <div class="overview-item">
                            <span class="overview-label">Current Plan</span>
                            <strong><?= e($membershipPlan) ?></strong>
                        </div>

                        <div class="overview-item">
                            <span class="overview-label">Plan Price</span>
                            <strong><?= e($planPrice) ?></strong>
                        </div>

                        <div class="overview-item">
                            <span class="overview-label">Start Date</span>
                            <strong><?= e($startDate) ?></strong>
                        </div>

                        <div class="overview-item">
                            <span class="overview-label">End Date</span>
                            <strong><?= e($endDate) ?></strong>
                        </div>
                    </div>
                </div>

                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Payment Details</h2>
                        <span class="badge">Latest Payment</span>
                    </div>

                    <div class="overview-list">
                        <div class="overview-item">
                            <span class="overview-label">Latest Payment</span>
                            <strong><?= e($latestPayment) ?></strong>
                        </div>

                        <div class="overview-item">
                            <span class="overview-label">Membership Status</span>
                            <strong><?= e($membershipStatus) ?></strong>
                        </div>

                        <div class="overview-item">
                            <span class="overview-label">Available Plans</span>
                            <strong><?= e((string) $totalPlans) ?></strong>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Available Plans -->
            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>Available Membership Plans</h2>
                    <span class="badge"><?= e((string) count($availablePlans)) ?> Plan(s)</span>
                </div>

                <?php if (!$availablePlans): ?>
                    <div class="empty-state">
                        <p>No membership plans created by admin yet.</p>
                    </div>
                <?php else: ?>
                    <div class="quick-link-grid">
                        <?php foreach ($availablePlans as $plan): ?>
                            <?php
                            $planId = (int) ($plan['id'] ?? 0);
                            $planName = (string) ($plan['plan_name'] ?? 'Unnamed Plan');
                            $planDuration = (string) ($plan['duration_value'] ?? 'Not set');
                            $planPriceValue = isset($plan['price_value']) && $plan['price_value'] !== ''
                                ? '₱' . number_format((float) $plan['price_value'], 2)
                                : '—';
                            $planSessions = !empty($plan['sessions_value']) ? (string) $plan['sessions_value'] : 'Not set';
                            $planFeatures = !empty($plan['features_value']) ? (string) $plan['features_value'] : 'No features provided.';
                            $planStatusValue = !empty($plan['status_value']) ? ucfirst((string) $plan['status_value']) : 'Active';
                            $isActivePlan = strtolower((string) ($plan['status_value'] ?? 'active')) === 'active';
                            $isCurrentPlan = $currentPlanId > 0 && $currentPlanId === $planId;
                            ?>
                            <div class="quick-link-card">
                                <strong><?= e($planName) ?></strong>
                                <p style="color: #6b7280; font-size: 14px; margin: 8px 0 12px;"><?= e($planFeatures) ?></p>

                                <div class="overview-list" style="margin-bottom: 12px;">
                                    <div class="overview-item">
                                        <span class="overview-label">Duration</span>
                                        <strong><?= e($planDuration) ?></strong>
                                    </div>

                                    <div class="overview-item">
                                        <span class="overview-label">Price</span>
                                        <strong><?= e($planPriceValue) ?></strong>
                                    </div>

                                    <div class="overview-item">
                                        <span class="overview-label">Sessions Per Week</span>
                                        <strong><?= e($planSessions) ?></strong>
                                    </div>

                                    <div class="overview-item">
                                        <span class="overview-label">Status</span>
                                        <strong><?= e($planStatusValue) ?></strong>
                                    </div>
                                </div>

                                <div style="margin-top: 14px;">
                                    <?php if ($isCurrentPlan): ?>
                                        <span class="badge approved">Current Plan</span>
                                    <?php elseif (!$isActivePlan): ?>
                                        <span class="badge gray">Unavailable</span>
                                    <?php else: ?>
                                        <form method="POST" style="display: inline;">
                                            <?php if (function_exists('csrf_token')): ?>
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <?php endif; ?>
                                            <input type="hidden" name="avail_plan_id" value="<?= e((string) $planId) ?>">
                                            <button type="submit" class="btn btn-primary" style="width: 100%;">Avail This Plan</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Quick Navigation -->
            <section class="admin-quick-actions">
                <h2>Quick Navigation</h2>
                
                <div class="quick-link-grid">
                    <a href="<?= e(url_for('user/user_dashboard.php')) ?>" class="quick-link-card">
                        <span>Dashboard</span>
                        <strong>Back to Dashboard</strong>
                    </a>

                    <a href="<?= e(url_for('user/overview.php')) ?>" class="quick-link-card">
                        <span>Overview</span>
                        <strong>View Overview</strong>
                    </a>
                </div>
            </section>
    </div>

</body>

</html>





