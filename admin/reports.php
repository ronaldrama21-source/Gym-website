<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../functions.php';

require_admin();

$pdo = db();
$user = current_user();

// Helper function to check if table exists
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

// Get date range from filters
$startDate = $_GET['start_date'] ?? date('Y-m-01'); // First day of current month
$endDate = $_GET['end_date'] ?? date('Y-m-d'); // Today
$reportType = $_GET['report_type'] ?? 'overview';

// Validate dates
if (!$startDate) $startDate = date('Y-m-01');
if (!$endDate) $endDate = date('Y-m-d');

// Initialize report data with default values
$reportData = [
    'users' => ['total_users' => 0, 'members' => 0, 'admins' => 0, 'verified_users' => 0, 'new_users_period' => 0],
    'memberships' => ['total_memberships' => 0, 'active_memberships' => 0, 'expired_memberships' => 0, 'pending_memberships' => 0, 'new_memberships_period' => 0, 'avg_membership_value' => 0],
    'payments' => ['total_payments' => 0, 'total_revenue' => 0, 'pending_revenue' => 0, 'failed_payments' => 0, 'avg_payment_amount' => 0, 'period_revenue' => 0],
    'classes' => ['total_classes' => 0, 'active_classes' => 0, 'total_trainers' => 0, 'avg_capacity' => 0, 'new_classes_period' => 0],
    'progress' => ['total_progress_records' => 0, 'members_tracking' => 0, 'improving_members' => 0, 'needs_attention' => 0, 'new_records_period' => 0],
    'tips' => ['total_tips' => 0, 'published_tips' => 0, 'draft_tips' => 0, 'categories_count' => 0, 'new_tips_period' => 0],
    'attendance' => ['total_visits' => 0, 'unique_visitors' => 0, 'avg_duration' => 0, 'period_visits' => 0],
    'recent_users' => [],
    'plan_popularity' => [],
    'payment_methods' => [],
    'daily_revenue' => [],
    'popular_classes' => [],
    'tips_by_category' => [],
    'peak_hours' => []
];

// Users Report
if (table_exists($pdo, 'users')) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_users,
                SUM(CASE WHEN role = 'user' THEN 1 ELSE 0 END) as members,
                SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admins,
                SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) as verified_users,
                SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as new_users_period
            FROM users
        ");
        $stmt->execute([$startDate]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) {
            $reportData['users'] = array_merge($reportData['users'], $result);
        }
        
        // Recent users
        $stmt = $pdo->prepare("
            SELECT full_name, email, role, is_verified, created_at
            FROM users 
            WHERE created_at BETWEEN ? AND ?
            ORDER BY created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$startDate, $endDate . ' 23:59:59']);
        $reportData['recent_users'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Handle error silently, keep default values
        error_log("Users report error: " . $e->getMessage());
    }
}

// Memberships Report
if (table_exists($pdo, 'memberships')) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_memberships,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_memberships,
                SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired_memberships,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_memberships,
                SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as new_memberships_period,
                AVG(CASE WHEN amount IS NOT NULL THEN amount END) as avg_membership_value
            FROM memberships
        ");
        $stmt->execute([$startDate]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) {
            $reportData['memberships'] = array_merge($reportData['memberships'], $result);
        }
        
        // Membership plans popularity
        if (table_exists($pdo, 'membership_plans')) {
            $stmt = $pdo->prepare("
                SELECT 
                    COALESCE(mp.name, m.plan_name, 'Unknown Plan') as plan_name,
                    COUNT(m.id) as member_count,
                    SUM(CASE WHEN m.amount IS NOT NULL THEN m.amount ELSE 0 END) as total_revenue
                FROM memberships m
                LEFT JOIN membership_plans mp ON mp.id = m.plan_id
                WHERE m.created_at BETWEEN ? AND ?
                GROUP BY COALESCE(mp.name, m.plan_name)
                ORDER BY member_count DESC
            ");
            $stmt->execute([$startDate, $endDate . ' 23:59:59']);
            $reportData['plan_popularity'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        error_log("Memberships report error: " . $e->getMessage());
    }
}

// Payments Report
if (table_exists($pdo, 'payments')) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_payments,
                SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END) as total_revenue,
                SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END) as pending_revenue,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_payments,
                AVG(CASE WHEN status = 'completed' THEN amount END) as avg_payment_amount,
                SUM(CASE WHEN created_at >= ? THEN amount ELSE 0 END) as period_revenue
            FROM payments
        ");
        $stmt->execute([$startDate]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) {
            $reportData['payments'] = array_merge($reportData['payments'], $result);
        }
        
        // Payment methods breakdown
        $stmt = $pdo->prepare("
            SELECT 
                payment_method,
                COUNT(*) as transaction_count,
                SUM(amount) as total_amount
            FROM payments 
            WHERE created_at BETWEEN ? AND ? AND status = 'completed'
            GROUP BY payment_method
            ORDER BY total_amount DESC
        ");
        $stmt->execute([$startDate, $endDate . ' 23:59:59']);
        $reportData['payment_methods'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Daily revenue for chart
        $stmt = $pdo->prepare("
            SELECT 
                DATE(created_at) as payment_day,
                SUM(amount) as daily_revenue,
                COUNT(*) as daily_transactions
            FROM payments 
            WHERE created_at BETWEEN ? AND ? AND status = 'completed'
            GROUP BY DATE(created_at)
            ORDER BY payment_day ASC
        ");
        $stmt->execute([$startDate, $endDate . ' 23:59:59']);
        $reportData['daily_revenue'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Payments report error: " . $e->getMessage());
    }
}

// Class Schedules Report
if (table_exists($pdo, 'class_schedules')) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_classes,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_classes,
                COUNT(DISTINCT trainer_name) as total_trainers,
                AVG(capacity) as avg_capacity,
                SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as new_classes_period
            FROM class_schedules
        ");
        $stmt->execute([$startDate]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) {
            $reportData['classes'] = array_merge($reportData['classes'], $result);
        }
        
        // Popular classes
        if (table_exists($pdo, 'class_bookings')) {
            $stmt = $pdo->prepare("
                SELECT 
                    cs.class_name,
                    cs.trainer_name,
                    COUNT(cb.id) as booking_count,
                    cs.capacity,
                    ROUND((COUNT(cb.id) / cs.capacity) * 100, 1) as utilization_rate
                FROM class_schedules cs
                LEFT JOIN class_bookings cb ON cs.id = cb.schedule_id 
                    AND cb.booking_status = 'active'
                    AND cb.created_at BETWEEN ? AND ?
                WHERE cs.status = 'active'
                GROUP BY cs.id, cs.class_name, cs.trainer_name, cs.capacity
                ORDER BY booking_count DESC
                LIMIT 10
            ");
            $stmt->execute([$startDate, $endDate . ' 23:59:59']);
            $reportData['popular_classes'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        error_log("Classes report error: " . $e->getMessage());
    }
}

// Progress Tracking Report
if (table_exists($pdo, 'member_progress')) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_progress_records,
                COUNT(DISTINCT user_id) as members_tracking,
                SUM(CASE WHEN result_status = 'improving' THEN 1 ELSE 0 END) as improving_members,
                SUM(CASE WHEN result_status = 'needs_attention' THEN 1 ELSE 0 END) as needs_attention,
                SUM(CASE WHEN recorded_at >= ? THEN 1 ELSE 0 END) as new_records_period
            FROM member_progress
        ");
        $stmt->execute([$startDate]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) {
            $reportData['progress'] = array_merge($reportData['progress'], $result);
        }
    } catch (PDOException $e) {
        error_log("Progress report error: " . $e->getMessage());
    }
}

// Gym Tips Report
if (table_exists($pdo, 'gym_tips')) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_tips,
                SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published_tips,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_tips,
                COUNT(DISTINCT category) as categories_count,
                SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as new_tips_period
            FROM gym_tips
        ");
        $stmt->execute([$startDate]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) {
            $reportData['tips'] = array_merge($reportData['tips'], $result);
        }
        
        // Tips by category
        $stmt = $pdo->prepare("
            SELECT 
                category,
                COUNT(*) as tip_count
            FROM gym_tips 
            WHERE status = 'published' AND category IS NOT NULL
            GROUP BY category
            ORDER BY tip_count DESC
        ");
        $stmt->execute();
        $reportData['tips_by_category'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Tips report error: " . $e->getMessage());
    }
}

// Attendance Report
if (table_exists($pdo, 'attendance')) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_visits,
                COUNT(DISTINCT user_id) as unique_visitors,
                AVG(duration_minutes) as avg_duration,
                SUM(CASE WHEN check_in_time >= ? THEN 1 ELSE 0 END) as period_visits
            FROM attendance
            WHERE check_in_time IS NOT NULL
        ");
        $stmt->execute([$startDate]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) {
            $reportData['attendance'] = array_merge($reportData['attendance'], $result);
        }
        
        // Peak hours analysis
        $stmt = $pdo->prepare("
            SELECT 
                HOUR(check_in_time) as hour_of_day,
                COUNT(*) as visit_count
            FROM attendance 
            WHERE check_in_time BETWEEN ? AND ?
            GROUP BY HOUR(check_in_time)
            ORDER BY hour_of_day
        ");
        $stmt->execute([$startDate, $endDate . ' 23:59:59']);
        $reportData['peak_hours'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Attendance report error: " . $e->getMessage());
    }
}

$adminName = trim((string) ($user['full_name'] ?? $user['name'] ?? 'Admin'));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - GymFitness</title>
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
        
        /* Light theme for reports page */
        .reports-hero {
            background: #ffffff;
            border: 1px solid rgba(0, 0, 0, 0.09);
            border-radius: 14px;
            padding: 20px 22px;
            margin-bottom: 20px;
            color: #111827;
            position: relative;
            overflow: hidden;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.07);
        }
        
        .reports-hero::before {
            display: none;
        }
        
        .reports-hero-content {
            position: relative;
            z-index: 2;
        }
        
        .reports-filters {
            background: #ffffff;
            border: 1px solid rgba(0, 0, 0, 0.09);
            border-radius: 14px;
            padding: 16px 18px;
            margin-bottom: 22px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        }
        
        .filter-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr auto;
            gap: 14px;
            align-items: end;
        }
        
        .filter-field {
            display: flex;
            flex-direction: column;
        }
        
        .filter-field label {
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 8px;
        }
        
        .filter-field input,
        .filter-field select {
            padding: 10px 14px;
            border: 1px solid rgba(0, 0, 0, 0.12);
            border-radius: 12px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #f8fafc;
            color: #111827;
        }
        
        .filter-field input:focus,
        .filter-field select:focus {
            outline: none;
            border-color: rgba(34, 197, 94, 0.4);
            background: #ffffff;
            box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.1);
        }
        
        .filter-btn {
            padding: 12px 24px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 14px;
            border: none;
            cursor: pointer;
            transition: all 0.2s ease;
            background: #3b82f6;
            color: #ffffff;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4), 0 2px 6px rgba(59, 130, 246, 0.3);
        }
        
        .filter-btn:hover {
            transform: translateY(-2px);
            background: #2563eb;
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.5), 0 4px 10px rgba(59, 130, 246, 0.4);
        }
        
        .reports-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .reports-overview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 32px;
        }
        
        .reports-detailed-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 24px;
            margin-bottom: 32px;
        }
        
        .reports-charts-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 24px;
            margin-bottom: 32px;
        }
        
        .report-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 20px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15), 0 2px 6px rgba(0, 0, 0, 0.1);
        }
        
        .report-card.compact {
            padding: 18px;
        }
        
        .report-card.detailed {
            padding: 24px;
        }
        
        .report-card::before {
            display: none;
        }
        
        .report-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 16px 32px rgba(0, 0, 0, 0.25), 0 8px 16px rgba(0, 0, 0, 0.18);
        }
        
        .report-card.wide {
            grid-column: 1 / -1;
        }
        
        .report-card::before {
            display: none;
        }
        
        .report-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);
        }
        
        .report-card-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 2px solid #f3f4f6;
        }
        
        .report-card-icon {
            width: 48px;
            height: 48px;
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4), 0 2px 6px rgba(59, 130, 246, 0.3);
        }
        
        .report-card-title {
            font-size: 18px;
            font-weight: 700;
            color: #111827;
            margin: 0;
        }
        
        .report-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 16px;
        }
        
        .report-stats.horizontal {
            display: flex;
            justify-content: space-around;
            flex-wrap: wrap;
            gap: 24px;
        }
        
        .stat-item {
            background: #f9fafb;
            padding: 14px;
            border-radius: 10px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            border: 1px solid #e5e7eb;
            transition: all 0.2s ease;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08), 0 1px 3px rgba(0, 0, 0, 0.05);
        }
        
        .stat-item:hover {
            background: #f3f4f6;
            transform: translateY(-2px);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15), 0 3px 6px rgba(0, 0, 0, 0.1);
        }
        
        .stat-item.horizontal {
            flex-direction: column;
            align-items: center;
            text-align: center;
            min-width: 100px;
            background: transparent;
            padding: 0;
            border: none;
        }
        
        .stat-item.horizontal:hover {
            background: transparent;
            transform: none;
        }
        
        .stat-label {
            color: #6b7280;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .stat-value {
            color: #111827;
            font-size: 20px;
            font-weight: 800;
            line-height: 1;
        }
        
        .stat-value.large {
            font-size: 28px;
            font-weight: 800;
            color: #3b82f6;
        }
        
        .stat-value.horizontal {
            font-size: 24px;
            font-weight: 800;
            margin-bottom: 8px;
            color: #111827;
        }
        
        .stat-value.currency::before {
            content: '$';
            font-size: 14px;
            opacity: 0.7;
        }
        
        .stat-value.percentage::after {
            content: '%';
            font-size: 14px;
            opacity: 0.7;
        }
        
        .report-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 20px;
            font-size: 14px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1), 0 1px 4px rgba(0, 0, 0, 0.06);
        }
        
        .report-table th,
        .report-table td {
            padding: 14px 16px;
            text-align: left;
        }
        
        .report-table th {
            color: #374151;
            font-weight: 700;
            font-size: 12px;
            background: #f9fafb;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #e5e7eb;
        }
        
        .report-table td {
            color: #4b5563;
            font-size: 14px;
            border-bottom: 1px solid #f3f4f6;
        }
        
        .report-table tbody tr:hover {
            background: #f9fafb;
        }
        
        .report-table tbody tr:last-child td {
            border-bottom: none;
        }
        
        .chart-container {
            height: 200px;
            display: flex;
            align-items: end;
            gap: 4px;
            padding: 20px 0;
            overflow-x: auto;
        }

        /* Smaller charts used in the top summary cards */
        .chart-container.small-chart {
            height: 120px;
            padding-top: 12px;
        }
        
        .chart-container.small-chart .chart-bar {
            min-width: 28px;
        }
        
        .chart-bar {
            background: linear-gradient(180deg, rgba(59, 130, 246, 0.8), rgba(59, 130, 246, 0.4));
            border-radius: 4px 4px 0 0;
            min-width: 20px;
            position: relative;
            transition: all 0.3s ease;
        }
        
        .chart-bar:hover {
            background: linear-gradient(180deg, rgba(59, 130, 246, 1), rgba(59, 130, 246, 0.6));
        }
        
        .chart-label {
            position: absolute;
            bottom: -25px;
            left: 50%;
            transform: translateX(-50%);
            font-size: 10px;
            color: #6b7280;
            white-space: nowrap;
        }
        
        .chart-value {
            position: absolute;
            top: -25px;
            left: 50%;
            transform: translateX(-50%);
            font-size: 10px;
            color: #111827;
            font-weight: 600;
            white-space: nowrap;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #6b7280;
        }
        
        .empty-state-icon {
            font-size: 48px;
            margin-bottom: 16px;
            opacity: 0.5;
        }
        
        .empty-state h3 {
            color: #374151;
            margin: 0 0 8px 0;
        }
        
        .empty-state p {
            margin: 0;
            color: #6b7280;
        }
        
        @media (max-width: 1400px) {
            .reports-overview-grid {
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            }
        }
        
        @media (max-width: 1200px) {
            .reports-overview-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 900px) {
            .reports-overview-grid {
                grid-template-columns: 1fr;
            }
            
            .stat-item {
                padding: 14px;
            }
        }
        
        @media (max-width: 768px) {
            .filter-grid {
                grid-template-columns: 1fr;
            }
            
            .reports-overview-grid {
                grid-template-columns: 1fr;
            }
            
            .reports-detailed-grid {
                grid-template-columns: 1fr;
            }
            
            .report-stats.horizontal {
                flex-direction: column;
                align-items: stretch;
            }
            
            .stat-item.horizontal {
                flex-direction: row;
                justify-content: space-between;
                align-items: center;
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
                        <a href="<?= e(url_for('admin/reports.php')) ?>" class="admin-nav-item active">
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
                    <span class="eyebrow">Analytics & Insights</span>
                    <h1>Comprehensive Reports</h1>
                    <p class="muted">
                        Complete analytics and insights for your gym management
                    </p>

                    <div class="inline-actions" style="margin-top:18px;">
                        <a href="<?= e(url_for('admin/admin_dashboard.php')) ?>" class="btn btn-secondary">Back to Dashboard</a>
                    </div>
                </div>

                <div class="admin-hero-card">
                    <span>Admin Panel</span>
                    <strong>Reports & Analytics</strong>
                    <small>Track performance, revenue, and member activity</small>
                </div>
            </section>

            <!-- Filters -->
            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>Report Filters</h2>
                </div>
                <form method="GET" style="padding: 20px;">
                    <div class="filter-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; align-items: end;">
                        <div class="filter-field">
                            <label for="start_date">Start Date</label>
                            <input type="date" id="start_date" name="start_date" value="<?= e($startDate) ?>">
                        </div>

                        <div class="filter-field">
                            <label for="end_date">End Date</label>
                            <input type="date" id="end_date" name="end_date" value="<?= e($endDate) ?>">
                        </div>

                        <div class="filter-field">
                            <label for="report_type">Report Type</label>
                            <select id="report_type" name="report_type">
                                <option value="overview" <?= $reportType === 'overview' ? 'selected' : '' ?>>Overview</option>
                                <option value="financial" <?= $reportType === 'financial' ? 'selected' : '' ?>>Financial</option>
                                <option value="membership" <?= $reportType === 'membership' ? 'selected' : '' ?>>Membership</option>
                                <option value="classes" <?= $reportType === 'classes' ? 'selected' : '' ?>>Classes</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary">📊 Generate Report</button>
                    </div>
                </form>
            </section>

            <!-- Reports Grid -->
            <!-- Overview Cards -->
            <section class="reports-overview-grid">
                <!-- Users Report -->
                <?php if ($reportData['users']['total_users'] > 0): ?>
                <div class="report-card compact">
                    <div class="report-card-header">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #3b82f6, #2563eb); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                👥
                            </div>
                            <h3 class="report-card-title">Users</h3>
                        </div>
                    </div>
                    <div class="report-stats horizontal">
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal"><?= (int) $reportData['users']['total_users'] ?></span>
                            <span class="stat-label">Total</span>
                        </div>
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal"><?= (int) $reportData['users']['members'] ?></span>
                            <span class="stat-label">Members</span>
                        </div>
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal"><?= (int) $reportData['users']['new_users_period'] ?></span>
                            <span class="stat-label">New</span>
                        </div>
                    </div>
                    <?php
                        $uTotal   = (int) $reportData['users']['total_users'];
                        $uMembers = (int) $reportData['users']['members'];
                        $uNew     = (int) $reportData['users']['new_users_period'];
                        $uMax     = max(1, $uTotal, $uMembers, $uNew);
                        $userMetrics = [
                            ['label' => 'Total',   'value' => $uTotal],
                            ['label' => 'Members', 'value' => $uMembers],
                            ['label' => 'New',     'value' => $uNew],
                        ];
                    ?>
                    <div class="chart-container small-chart">
                        <?php foreach ($userMetrics as $metric): 
                            $height = $uMax > 0 ? ($metric['value'] / $uMax) * 90 : 0;
                        ?>
                            <div class="chart-bar" style="height: <?= $height ?>px;">
                                <div class="chart-value"><?= (int) $metric['value'] ?></div>
                                <div class="chart-label"><?= e($metric['label']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Memberships Report -->
                <?php if ($reportData['memberships']['total_memberships'] > 0): ?>
                <div class="report-card compact">
                    <div class="report-card-header">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, #8b5cf6, #7c3aed); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">
                                🎫
                            </div>
                            <h3 class="report-card-title">Memberships</h3>
                        </div>
                    </div>
                    <div class="report-stats horizontal">
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal"><?= (int) $reportData['memberships']['total_memberships'] ?></span>
                            <span class="stat-label">Total</span>
                        </div>
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal"><?= (int) $reportData['memberships']['active_memberships'] ?></span>
                            <span class="stat-label">Active</span>
                        </div>
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal"><?= (int) $reportData['memberships']['new_memberships_period'] ?></span>
                            <span class="stat-label">New</span>
                        </div>
                    </div>
                    <?php
                        $mTotal   = (int) $reportData['memberships']['total_memberships'];
                        $mActive  = (int) $reportData['memberships']['active_memberships'];
                        $mNew     = (int) $reportData['memberships']['new_memberships_period'];
                        $mMax     = max(1, $mTotal, $mActive, $mNew);
                        $membershipMetrics = [
                            ['label' => 'Total',  'value' => $mTotal],
                            ['label' => 'Active', 'value' => $mActive],
                            ['label' => 'New',    'value' => $mNew],
                        ];
                    ?>
                    <div class="chart-container small-chart">
                        <?php foreach ($membershipMetrics as $metric): 
                            $height = $mMax > 0 ? ($metric['value'] / $mMax) * 90 : 0;
                        ?>
                            <div class="chart-bar" style="height: <?= $height ?>px;">
                                <div class="chart-value"><?= (int) $metric['value'] ?></div>
                                <div class="chart-label"><?= e($metric['label']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Payments Report -->
                <?php if ($reportData['payments']['total_payments'] > 0): ?>
                <div class="report-card compact">
                    <div class="report-card-header">
                        <div class="report-card-icon">💰</div>
                        <h3 class="report-card-title">Revenue</h3>
                    </div>
                    <div class="report-stats horizontal">
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal currency"><?= number_format((float) ($reportData['payments']['total_revenue'] ?? 0), 0) ?></span>
                            <span class="stat-label">Total</span>
                        </div>
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal currency"><?= number_format((float) ($reportData['payments']['period_revenue'] ?? 0), 0) ?></span>
                            <span class="stat-label">Period</span>
                        </div>
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal"><?= (int) $reportData['payments']['total_payments'] ?></span>
                            <span class="stat-label">Payments</span>
                        </div>
                    </div>
                    <?php
                        $pTotalRevenue  = (float) ($reportData['payments']['total_revenue'] ?? 0);
                        $pPeriodRevenue = (float) ($reportData['payments']['period_revenue'] ?? 0);
                        $pPending       = (float) ($reportData['payments']['pending_revenue'] ?? 0);
                        $pMax           = max(1.0, $pTotalRevenue, $pPeriodRevenue, $pPending);
                        $paymentMetrics = [
                            ['label' => 'Total',  'value' => $pTotalRevenue],
                            ['label' => 'Period', 'value' => $pPeriodRevenue],
                            ['label' => 'Pending','value' => $pPending],
                        ];
                    ?>
                    <div class="chart-container small-chart">
                        <?php foreach ($paymentMetrics as $metric): 
                            $height = $pMax > 0 ? ($metric['value'] / $pMax) * 90 : 0;
                        ?>
                            <div class="chart-bar" style="height: <?= $height ?>px;">
                                <div class="chart-value">$<?= number_format($metric['value'], 0) ?></div>
                                <div class="chart-label"><?= e($metric['label']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Classes Report -->
                <?php if ($reportData['classes']['total_classes'] > 0): ?>
                <div class="report-card compact">
                    <div class="report-card-header">
                        <div class="report-card-icon">🏃</div>
                        <h3 class="report-card-title">Classes</h3>
                    </div>
                    <div class="report-stats horizontal">
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal"><?= (int) $reportData['classes']['total_classes'] ?></span>
                            <span class="stat-label">Total</span>
                        </div>
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal"><?= (int) $reportData['classes']['active_classes'] ?></span>
                            <span class="stat-label">Active</span>
                        </div>
                        <div class="stat-item horizontal">
                            <span class="stat-value horizontal"><?= (int) $reportData['classes']['total_trainers'] ?></span>
                            <span class="stat-label">Trainers</span>
                        </div>
                    </div>
                    <?php
                        $cTotal    = (int) $reportData['classes']['total_classes'];
                        $cActive   = (int) $reportData['classes']['active_classes'];
                        $cTrainers = (int) $reportData['classes']['total_trainers'];
                        $cMax      = max(1, $cTotal, $cActive, $cTrainers);
                        $classMetrics = [
                            ['label' => 'Total',    'value' => $cTotal],
                            ['label' => 'Active',   'value' => $cActive],
                            ['label' => 'Trainers', 'value' => $cTrainers],
                        ];
                    ?>
                    <div class="chart-container small-chart">
                        <?php foreach ($classMetrics as $metric): 
                            $height = $cMax > 0 ? ($metric['value'] / $cMax) * 90 : 0;
                        ?>
                            <div class="chart-bar" style="height: <?= $height ?>px;">
                                <div class="chart-value"><?= (int) $metric['value'] ?></div>
                                <div class="chart-label"><?= e($metric['label']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </section>

            <!-- Detailed Reports -->
            <section class="reports-detailed-grid">
                <!-- Users Report -->
                <?php if ($reportData['users']['total_users'] > 0): ?>
                <div class="report-card">
                    <div class="report-card-header">
                        <div class="report-card-icon">👥</div>
                        <h3 class="report-card-title">Users & Members</h3>
                    </div>
                    <div class="report-stats">
                        <div class="stat-item">
                            <span class="stat-label">Total Users</span>
                            <span class="stat-value large"><?= (int) $reportData['users']['total_users'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Members</span>
                            <span class="stat-value"><?= (int) $reportData['users']['members'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Administrators</span>
                            <span class="stat-value"><?= (int) $reportData['users']['admins'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Verified Users</span>
                            <span class="stat-value"><?= (int) $reportData['users']['verified_users'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">New Users (Period)</span>
                            <span class="stat-value"><?= (int) $reportData['users']['new_users_period'] ?></span>
                        </div>
                    </div>
                    
                    <?php if (!empty($reportData['recent_users'])): ?>
                    <table class="report-table">
                        <thead>
                            <tr>
                                <th>Recent Users</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Joined</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($reportData['recent_users'], 0, 5) as $recentUser): ?>
                            <tr>
                                <td><?= e($recentUser['full_name']) ?></td>
                                <td><?= e(ucfirst($recentUser['role'])) ?></td>
                                <td><?= $recentUser['is_verified'] ? '✅ Verified' : '⏳ Pending' ?></td>
                                <td><?= e(date('M d, Y', strtotime($recentUser['created_at']))) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Memberships Report -->
                <?php if ($reportData['memberships']['total_memberships'] > 0): ?>
                <div class="report-card">
                    <div class="report-card-header">
                        <div class="report-card-icon">🎫</div>
                        <h3 class="report-card-title">Memberships</h3>
                    </div>
                    <div class="report-stats">
                        <div class="stat-item">
                            <span class="stat-label">Total Memberships</span>
                            <span class="stat-value large"><?= (int) $reportData['memberships']['total_memberships'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Active</span>
                            <span class="stat-value"><?= (int) $reportData['memberships']['active_memberships'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Expired</span>
                            <span class="stat-value"><?= (int) $reportData['memberships']['expired_memberships'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Pending</span>
                            <span class="stat-value"><?= (int) $reportData['memberships']['pending_memberships'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">New (Period)</span>
                            <span class="stat-value"><?= (int) $reportData['memberships']['new_memberships_period'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Avg Value</span>
                            <span class="stat-value currency"><?= number_format((float) ($reportData['memberships']['avg_membership_value'] ?? 0), 2) ?></span>
                        </div>
                    </div>
                    
                    <?php if (!empty($reportData['plan_popularity'])): ?>
                    <table class="report-table">
                        <thead>
                            <tr>
                                <th>Plan Popularity</th>
                                <th>Members</th>
                                <th>Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reportData['plan_popularity'] as $plan): ?>
                            <tr>
                                <td><?= e($plan['plan_name']) ?></td>
                                <td><?= (int) $plan['member_count'] ?></td>
                                <td>$<?= number_format((float) $plan['total_revenue'], 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Payments Report -->
                <?php if ($reportData['payments']['total_payments'] > 0): ?>
                <div class="report-card">
                    <div class="report-card-header">
                        <div class="report-card-icon">💰</div>
                        <h3 class="report-card-title">Financial Overview</h3>
                    </div>
                    <div class="report-stats">
                        <div class="stat-item">
                            <span class="stat-label">Total Revenue</span>
                            <span class="stat-value large currency"><?= number_format((float) ($reportData['payments']['total_revenue'] ?? 0), 2) ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Period Revenue</span>
                            <span class="stat-value currency"><?= number_format((float) ($reportData['payments']['period_revenue'] ?? 0), 2) ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Pending Revenue</span>
                            <span class="stat-value currency"><?= number_format((float) ($reportData['payments']['pending_revenue'] ?? 0), 2) ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Total Payments</span>
                            <span class="stat-value"><?= (int) $reportData['payments']['total_payments'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Failed Payments</span>
                            <span class="stat-value"><?= (int) $reportData['payments']['failed_payments'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Avg Payment</span>
                            <span class="stat-value currency"><?= number_format((float) ($reportData['payments']['avg_payment_amount'] ?? 0), 2) ?></span>
                        </div>
                    </div>
                    
                    <?php if (!empty($reportData['payment_methods'])): ?>
                    <table class="report-table">
                        <thead>
                            <tr>
                                <th>Payment Method</th>
                                <th>Transactions</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reportData['payment_methods'] as $method): ?>
                            <tr>
                                <td><?= e(ucfirst(str_replace('_', ' ', $method['payment_method']))) ?></td>
                                <td><?= (int) $method['transaction_count'] ?></td>
                                <td>$<?= number_format((float) $method['total_amount'], 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Classes Report -->
                <?php if ($reportData['classes']['total_classes'] > 0): ?>
                <div class="report-card">
                    <div class="report-card-header">
                        <div class="report-card-icon">🏃</div>
                        <h3 class="report-card-title">Classes & Training</h3>
                    </div>
                    <div class="report-stats">
                        <div class="stat-item">
                            <span class="stat-label">Total Classes</span>
                            <span class="stat-value large"><?= (int) $reportData['classes']['total_classes'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Active Classes</span>
                            <span class="stat-value"><?= (int) $reportData['classes']['active_classes'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Total Trainers</span>
                            <span class="stat-value"><?= (int) $reportData['classes']['total_trainers'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Avg Capacity</span>
                            <span class="stat-value"><?= number_format((float) ($reportData['classes']['avg_capacity'] ?? 0), 0) ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">New Classes (Period)</span>
                            <span class="stat-value"><?= (int) $reportData['classes']['new_classes_period'] ?></span>
                        </div>
                    </div>
                    
                    <?php if (!empty($reportData['popular_classes'])): ?>
                    <table class="report-table">
                        <thead>
                            <tr>
                                <th>Popular Classes</th>
                                <th>Trainer</th>
                                <th>Bookings</th>
                                <th>Utilization</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($reportData['popular_classes'], 0, 5) as $class): ?>
                            <tr>
                                <td><?= e($class['class_name']) ?></td>
                                <td><?= e($class['trainer_name']) ?></td>
                                <td><?= (int) $class['booking_count'] ?>/<?= (int) $class['capacity'] ?></td>
                                <td><?= number_format((float) $class['utilization_rate'], 1) ?>%</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Progress Report -->
                <?php if ($reportData['progress']['total_progress_records'] > 0): ?>
                <div class="report-card">
                    <div class="report-card-header">
                        <div class="report-card-icon">📈</div>
                        <h3 class="report-card-title">Member Progress</h3>
                    </div>
                    <div class="report-stats">
                        <div class="stat-item">
                            <span class="stat-label">Progress Records</span>
                            <span class="stat-value large"><?= (int) $reportData['progress']['total_progress_records'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Members Tracking</span>
                            <span class="stat-value"><?= (int) $reportData['progress']['members_tracking'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Improving</span>
                            <span class="stat-value"><?= (int) $reportData['progress']['improving_members'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Needs Attention</span>
                            <span class="stat-value"><?= (int) $reportData['progress']['needs_attention'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">New Records (Period)</span>
                            <span class="stat-value"><?= (int) $reportData['progress']['new_records_period'] ?></span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Gym Tips Report -->
                <?php if ($reportData['tips']['total_tips'] > 0): ?>
                <div class="report-card">
                    <div class="report-card-header">
                        <div class="report-card-icon">💡</div>
                        <h3 class="report-card-title">Gym Tips & Content</h3>
                    </div>
                    <div class="report-stats">
                        <div class="stat-item">
                            <span class="stat-label">Total Tips</span>
                            <span class="stat-value large"><?= (int) $reportData['tips']['total_tips'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Published</span>
                            <span class="stat-value"><?= (int) $reportData['tips']['published_tips'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Draft</span>
                            <span class="stat-value"><?= (int) $reportData['tips']['draft_tips'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Categories</span>
                            <span class="stat-value"><?= (int) $reportData['tips']['categories_count'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">New Tips (Period)</span>
                            <span class="stat-value"><?= (int) $reportData['tips']['new_tips_period'] ?></span>
                        </div>
                    </div>
                    
                    <?php if (!empty($reportData['tips_by_category'])): ?>
                    <table class="report-table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Tips Count</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reportData['tips_by_category'] as $category): ?>
                            <tr>
                                <td><?= e($category['category']) ?></td>
                                <td><?= (int) $category['tip_count'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Attendance Report -->
                <?php if ($reportData['attendance']['total_visits'] > 0): ?>
                <div class="report-card">
                    <div class="report-card-header">
                        <div class="report-card-icon">🕐</div>
                        <h3 class="report-card-title">Attendance & Usage</h3>
                    </div>
                    <div class="report-stats">
                        <div class="stat-item">
                            <span class="stat-label">Total Visits</span>
                            <span class="stat-value large"><?= (int) $reportData['attendance']['total_visits'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Unique Visitors</span>
                            <span class="stat-value"><?= (int) $reportData['attendance']['unique_visitors'] ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Avg Duration</span>
                            <span class="stat-value"><?= number_format((float) ($reportData['attendance']['avg_duration'] ?? 0), 0) ?> min</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Period Visits</span>
                            <span class="stat-value"><?= (int) $reportData['attendance']['period_visits'] ?></span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </section>

            <!-- Charts Section -->
            <section class="reports-charts-grid">
                <!-- Daily Revenue Chart -->
                <?php if (!empty($reportData['daily_revenue'])): ?>
                <div class="report-card wide">
                    <div class="report-card-header">
                        <div class="report-card-icon">📊</div>
                        <h3 class="report-card-title">Daily Revenue Trend</h3>
                    </div>
                    <div class="chart-container">
                        <?php 
                        $maxRevenue = max(array_column($reportData['daily_revenue'], 'daily_revenue'));
                        foreach ($reportData['daily_revenue'] as $day): 
                            $height = $maxRevenue > 0 ? (($day['daily_revenue'] / $maxRevenue) * 160) : 0;
                        ?>
                        <div class="chart-bar" style="height: <?= $height ?>px;">
                            <div class="chart-value">$<?= number_format((float) $day['daily_revenue'], 0) ?></div>
                            <div class="chart-label"><?= date('M d', strtotime($day['payment_day'])) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Peak Hours Chart -->
                <?php if (!empty($reportData['peak_hours'])): ?>
                <div class="report-card wide">
                    <div class="report-card-header">
                        <div class="report-card-icon">⏰</div>
                        <h3 class="report-card-title">Peak Hours Analysis</h3>
                    </div>
                    <div class="chart-container">
                        <?php 
                        $maxVisits = max(array_column($reportData['peak_hours'], 'visit_count'));
                        foreach ($reportData['peak_hours'] as $hour): 
                            $height = $maxVisits > 0 ? (($hour['visit_count'] / $maxVisits) * 160) : 0;
                            $hourLabel = sprintf('%02d:00', $hour['hour_of_day']);
                        ?>
                        <div class="chart-bar" style="height: <?= $height ?>px;">
                            <div class="chart-value"><?= (int) $hour['visit_count'] ?></div>
                            <div class="chart-label"><?= $hourLabel ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Empty State -->
                <?php if ($reportData['users']['total_users'] == 0 && $reportData['memberships']['total_memberships'] == 0 && $reportData['payments']['total_payments'] == 0): ?>
                <div class="report-card wide">
                    <div class="empty-state">
                        <div class="empty-state-icon">📊</div>
                        <h3>No Data Available</h3>
                        <p>There's no data available for the selected date range. Try adjusting your filters or check back later.</p>
                    </div>
                </div>
                <?php endif; ?>
            </section>

            <!-- Summary Section -->
            <section class="report-card wide" style="margin-top: 30px;">
                <div class="report-card-header">
                    <div class="report-card-icon">📋</div>
                    <h3 class="report-card-title">Report Summary</h3>
                </div>
                <div style="color: #4b5563; line-height: 1.8; padding: 8px 0;">
                    <p style="margin: 8px 0;"><strong style="color: #111827;">Report Period:</strong> <?= e(date('M d, Y', strtotime($startDate))) ?> to <?= e(date('M d, Y', strtotime($endDate))) ?></p>
                    <p style="margin: 8px 0;"><strong style="color: #111827;">Generated:</strong> <?= date('M d, Y \a\t g:i A') ?></p>
                    <p style="margin: 8px 0;"><strong style="color: #111827;">Generated by:</strong> <?= e($adminName) ?></p>
                    
                    <?php if ($reportData['users']['total_users'] > 0 || $reportData['payments']['total_payments'] > 0): ?>
                    <div style="margin-top: 24px; padding: 20px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px;">
                        <h4 style="color: #111827; margin: 0 0 16px 0; font-size: 16px; font-weight: 700;">Key Insights:</h4>
                        <ul style="margin: 0; padding-left: 20px; color: #4b5563;">
                            <?php if (!empty($reportData['users'])): ?>
                            <li style="margin-bottom: 8px;">Total of <strong style="color: #111827;"><?= (int) $reportData['users']['total_users'] ?></strong> users in the system with <strong style="color: #111827;"><?= (int) $reportData['users']['new_users_period'] ?></strong> new registrations in this period</li>
                            <?php endif; ?>
                            
                            <?php if (!empty($reportData['payments'])): ?>
                            <li style="margin-bottom: 8px;">Generated <strong style="color: #111827;">₱<?= number_format((float) ($reportData['payments']['period_revenue'] ?? 0), 2) ?></strong> in revenue during the selected period</li>
                            <?php endif; ?>
                            
                            <?php if (!empty($reportData['memberships'])): ?>
                            <li style="margin-bottom: 8px;"><strong style="color: #111827;"><?= (int) $reportData['memberships']['active_memberships'] ?></strong> active memberships with <strong style="color: #111827;"><?= (int) $reportData['memberships']['new_memberships_period'] ?></strong> new memberships</li>
                            <?php endif; ?>
                            
                            <?php if (!empty($reportData['classes'])): ?>
                            <li style="margin-bottom: 8px;"><strong style="color: #111827;"><?= (int) $reportData['classes']['active_classes'] ?></strong> active classes managed by <strong style="color: #111827;"><?= (int) $reportData['classes']['total_trainers'] ?></strong> trainers</li>
                            <?php endif; ?>
                            
                            <?php if (!empty($reportData['tips'])): ?>
                            <li style="margin-bottom: 8px;"><strong style="color: #111827;"><?= (int) $reportData['tips']['published_tips'] ?></strong> published gym tips available to members</li>
                            <?php endif; ?>
                        </ul>
                    </div>
                    <?php endif; ?>
                </div>
            </section>
            </div><!-- /.admin-content -->
        </main>
    </div>
</body>

</html>



