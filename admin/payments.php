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

// Ensure payments table exists
if (!table_exists($pdo, 'payments')) {
    $pdo->exec("
        CREATE TABLE payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            booking_id INT DEFAULT NULL,
            amount DECIMAL(10,2) NOT NULL,
            payment_method VARCHAR(50) DEFAULT 'cash',
            status ENUM('pending','paid','failed','refunded') DEFAULT 'pending',
            payment_date TIMESTAMP NULL,
            description TEXT DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
}

// Handle payment status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $action = (string) ($_POST['action'] ?? '');
    
    if ($action === 'update_status') {
        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        $newStatus = trim((string) ($_POST['new_status'] ?? ''));
        
        $allowedStatuses = ['pending', 'paid', 'failed', 'refunded'];
        
        if ($paymentId > 0 && in_array($newStatus, $allowedStatuses)) {
            $stmt = $pdo->prepare("
                UPDATE payments 
                SET status = ?, payment_date = CASE WHEN ? = 'paid' THEN NOW() ELSE payment_date END
                WHERE id = ?
            ");
            $stmt->execute([$newStatus, $newStatus, $paymentId]);
            
            // Update booking payment status if linked
            if ($newStatus === 'paid') {
                $stmt = $pdo->prepare("
                    UPDATE class_bookings 
                    SET payment_status = 'paid' 
                    WHERE id = (SELECT booking_id FROM payments WHERE id = ?)
                ");
                $stmt->execute([$paymentId]);
            }
            
            set_flash('success', 'Payment status updated successfully.');
        }
        
        header('Location: ' . url_for('admin/payments.php'));
        exit;
    }
}

// Get filter parameters
$filterStatus = trim((string) ($_GET['status'] ?? ''));
$filterMethod = trim((string) ($_GET['method'] ?? ''));
$filterDateFrom = trim((string) ($_GET['date_from'] ?? ''));
$filterDateTo = trim((string) ($_GET['date_to'] ?? ''));
$searchQuery = trim((string) ($_GET['q'] ?? ''));

// Build WHERE clause
$where = [];
$params = [];

if ($filterStatus !== '' && in_array($filterStatus, ['pending', 'paid', 'failed', 'refunded'])) {
    $where[] = "p.status = :status";
    $params[':status'] = $filterStatus;
}

if ($filterMethod !== '') {
    $where[] = "p.payment_method = :method";
    $params[':method'] = $filterMethod;
}

if ($filterDateFrom !== '') {
    $where[] = "DATE(p.created_at) >= :date_from";
    $params[':date_from'] = $filterDateFrom;
}

if ($filterDateTo !== '') {
    $where[] = "DATE(p.created_at) <= :date_to";
    $params[':date_to'] = $filterDateTo;
}

if ($searchQuery !== '') {
    $where[] = "(u.full_name LIKE :search OR u.email LIKE :search OR p.description LIKE :search OR cs.class_name LIKE :search)";
    $params[':search'] = '%' . $searchQuery . '%';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Get payment statistics
$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total_payments,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) AS paid_count,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_count,
        SUM(CASE WHEN status = 'refunded' THEN 1 ELSE 0 END) AS refunded_count,
        SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) AS total_revenue,
        SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END) AS pending_amount,
        AVG(CASE WHEN status = 'paid' THEN amount ELSE NULL END) AS avg_payment
    FROM payments
");
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [
    'total_payments' => 0,
    'pending_count' => 0,
    'paid_count' => 0,
    'failed_count' => 0,
    'refunded_count' => 0,
    'total_revenue' => 0,
    'pending_amount' => 0,
    'avg_payment' => 0
];

// Get all payments with user and class information
$paymentsStmt = $pdo->prepare("
    SELECT 
        p.*,
        u.full_name AS user_name,
        u.email AS user_email,
        cb.schedule_id,
        cs.class_name,
        cs.trainer_name,
        cs.class_date,
        cs.start_time,
        cs.end_time
    FROM payments p
    LEFT JOIN users u ON u.id = p.user_id
    LEFT JOIN class_bookings cb ON cb.id = p.booking_id
    LEFT JOIN class_schedules cs ON cs.id = cb.schedule_id
    {$whereSql}
    ORDER BY p.created_at DESC
    LIMIT 100
");
$paymentsStmt->execute($params);
$payments = $paymentsStmt->fetchAll(PDO::FETCH_ASSOC);

// Get payment methods for filter
$methodsStmt = $pdo->query("SELECT DISTINCT payment_method FROM payments ORDER BY payment_method");
$paymentMethods = $methodsStmt->fetchAll(PDO::FETCH_COLUMN);

$success = get_flash('success');
$adminName = trim((string) ($user['full_name'] ?? $user['name'] ?? 'Admin'));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- This is the Payments page, not the general Reports page -->
    <title>Payments - GymFitness</title>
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
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) !important;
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
        .dashboard-main .form-grid .auth-field select {
            padding: 12px 16px !important;
            font-size: 14px !important;
            border-radius: 8px !important;
            min-height: 44px !important;
            width: 100% !important;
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
        
        .status-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .status-pending {
            background: rgba(245, 158, 11, 0.2);
            color: #f59e0b;
        }
        
        .status-paid {
            background: rgba(34, 197, 94, 0.2);
            color: #22c55e;
        }
        
        .status-failed {
            background: rgba(239, 68, 68, 0.2);
            color: #ef4444;
        }
        
        .status-refunded {
            background: rgba(107, 114, 128, 0.2);
            color: #6b7280;
        }
        
        /* Responsive */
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
                        <a href="<?= e(url_for('admin/payments.php')) ?>" class="admin-nav-item active">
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
                    <span class="eyebrow">Payment Management</span>
                    <h1>Payments</h1>
                    <p class="muted">
                        View and manage individual payment transactions, update statuses, and track revenue.
                    </p>

                    <div class="inline-actions" style="margin-top:18px;">
                        <a href="<?= e(url_for('admin/admin_dashboard.php')) ?>" class="btn btn-secondary">Back to
                            Dashboard</a>
                    </div>
                </div>

                <div class="admin-hero-card">
                    <span>Admin User</span>
                    <strong><?= e($adminName) ?></strong>
                    <small>Monitor class payments, membership fees, and financial transactions.</small>
                </div>
            </section>

            <?php if ($success): ?>
                <div class="alert alert-success"><?= e($success) ?></div>
            <?php endif; ?>

            <section class="admin-stats-grid">
                <div class="admin-stat-tile">
                    <span>Total Payments</span>
                    <strong><?= (int) $stats['total_payments'] ?></strong>
                    <small>All payment transactions</small>
                </div>

                <div class="admin-stat-tile">
                    <span>Total Revenue</span>
                    <strong>₱<?= number_format((float) $stats['total_revenue'], 2) ?></strong>
                    <small>Successfully paid amounts</small>
                </div>

                <div class="admin-stat-tile">
                    <span>Pending Payments</span>
                    <strong><?= (int) $stats['pending_count'] ?></strong>
                    <small>₱<?= number_format((float) $stats['pending_amount'], 2) ?> pending</small>
                </div>

                <div class="admin-stat-tile">
                    <span>Average Payment</span>
                    <strong>₱<?= number_format((float) $stats['avg_payment'], 2) ?></strong>
                    <small>Per successful transaction</small>
                </div>
            </section>

            <section class="admin-panels-grid">
                <div class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Filter Payments</h2>
                    </div>

                    <form method="GET" class="form-grid">
                        <div class="auth-field">
                            <label for="q">Search</label>
                            <input type="text" id="q" name="q" value="<?= e($searchQuery) ?>"
                                placeholder="Search user, email, class, description">
                        </div>

                        <div class="auth-field">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="">All Status</option>
                                <option value="pending" <?= $filterStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="paid" <?= $filterStatus === 'paid' ? 'selected' : '' ?>>Paid</option>
                                <option value="failed" <?= $filterStatus === 'failed' ? 'selected' : '' ?>>Failed</option>
                                <option value="refunded" <?= $filterStatus === 'refunded' ? 'selected' : '' ?>>Refunded</option>
                            </select>
                        </div>

                        <div class="auth-field">
                            <label for="method">Payment Method</label>
                            <select id="method" name="method">
                                <option value="">All Methods</option>
                                <?php foreach ($paymentMethods as $method): ?>
                                    <option value="<?= e($method) ?>" <?= $filterMethod === $method ? 'selected' : '' ?>>
                                        <?= ucfirst(str_replace('_', ' ', e($method))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="auth-field">
                            <label for="date_from">Date From</label>
                            <input type="date" id="date_from" name="date_from" value="<?= e($filterDateFrom) ?>">
                        </div>

                        <div class="auth-field">
                            <label for="date_to">Date To</label>
                            <input type="date" id="date_to" name="date_to" value="<?= e($filterDateTo) ?>">
                        </div>

                        <div class="inline-actions">
                            <button type="submit" class="btn btn-primary">Apply Filters</button>
                            <a href="<?= e(url_for('admin/payments.php')) ?>" class="btn btn-secondary">Reset</a>
                        </div>
                    </form>
                </div>
            </section>

            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>Payment Transactions</h2>
                    <span style="font-size: 12px; color: #666;">Showing latest 100 payments</span>
                </div>

                <?php if (!$payments): ?>
                    <div class="empty-state">No payment transactions found.</div>
                <?php else: ?>
                    <div class="payment-table-wrap">
                        <table class="payment-table">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Class/Service</th>
                                    <th>Amount</th>
                                    <th>Method</th>
                                    <th>Status</th>
                                    <th>Payment Date</th>
                                    <th>Created</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments as $payment): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($payment['user_name'] ?? 'Unknown User') ?></strong><br>
                                            <small><?= e($payment['user_email'] ?? '') ?></small>
                                        </td>
                                        <td>
                                            <?php if (!empty($payment['class_name'])): ?>
                                                <strong><?= e($payment['class_name']) ?></strong><br>
                                                <small>
                                                    <?= e($payment['trainer_name'] ?? '') ?>
                                                    <?php if (!empty($payment['class_date'])): ?>
                                                        • <?= e(date('M d, Y', strtotime($payment['class_date']))) ?>
                                                    <?php endif; ?>
                                                </small>
                                            <?php else: ?>
                                                <span><?= e($payment['description'] ?? 'Payment') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong>₱<?= number_format((float) $payment['amount'], 2) ?></strong>
                                        </td>
                                        <td>
                                            <?= ucfirst(str_replace('_', ' ', e($payment['payment_method']))) ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?= e($payment['status']) ?>">
                                                <?= ucfirst(e($payment['status'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?= $payment['payment_date'] 
                                                ? e(date('M d, Y g:i A', strtotime($payment['payment_date']))) 
                                                : '—' ?>
                                        </td>
                                        <td>
                                            <?= e(date('M d, Y', strtotime($payment['created_at']))) ?>
                                        </td>
                                        <td>
                                            <?php if ($payment['status'] !== 'paid'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                                                    <select name="new_status" onchange="this.form.submit()" style="font-size: 12px; padding: 4px 8px;">
                                                        <option value="">Update Status</option>
                                                        <?php if ($payment['status'] !== 'paid'): ?>
                                                            <option value="paid">Mark as Paid</option>
                                                        <?php endif; ?>
                                                        <?php if ($payment['status'] !== 'failed'): ?>
                                                            <option value="failed">Mark as Failed</option>
                                                        <?php endif; ?>
                                                        <?php if ($payment['status'] === 'paid'): ?>
                                                            <option value="refunded">Mark as Refunded</option>
                                                        <?php endif; ?>
                                                        <?php if ($payment['status'] !== 'pending'): ?>
                                                            <option value="pending">Mark as Pending</option>
                                                        <?php endif; ?>
                                                    </select>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                                                    <button type="submit" name="new_status" value="refunded" 
                                                            class="btn btn-sm btn-secondary"
                                                            onclick="return confirm('Mark this payment as refunded?')">
                                                        Refund
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php if (!empty($payment['notes'])): ?>
                                        <tr>
                                            <td colspan="8" style="background: rgba(0,0,0,0.05); padding: 10px; font-size: 12px;">
                                                <strong>Notes:</strong> <?= nl2br(e($payment['notes'])) ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            </div><!-- /.admin-content -->
        </main>
    </div>
</body>

</html>
