<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../functions.php';

require_user_role();

$currentPage = 'membership';
$pdo = db();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $planId = (int) ($_POST['plan_id'] ?? 0);
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $paymentMethod = strtolower(trim((string) ($_POST['payment_method'] ?? 'cash')));
    $referenceNo = trim((string) ($_POST['reference_no'] ?? ''));
    $notes = trim((string) ($_POST['notes'] ?? ''));

    if (!in_array($paymentMethod, ['cash', 'gcash', 'maya', 'bank'], true)) {
        $paymentMethod = 'cash';
    }

    $stmt = $pdo->prepare("
        SELECT id, name, price, status
        FROM membership_plans
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $planId]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$plan || $plan['status'] !== 'active') {
        set_flash('error', 'Please select a valid active membership plan.');
        redirect('user/apply_membership.php');
    }

    if ($paymentMethod !== 'cash' && $referenceNo === '') {
        set_flash('error', 'Reference number is required for online payment.');
        redirect('user/apply_membership.php');
    }

    $stmt = $pdo->prepare("
        INSERT INTO membership_applications
        (user_id, plan_id, applicant_name, email, phone, amount, payment_method, reference_no, notes, status, payment_status)
        VALUES
        (:user_id, :plan_id, :applicant_name, :email, :phone, :amount, :payment_method, :reference_no, :notes, 'pending', 'pending')
    ");
    $stmt->execute([
        ':user_id' => (int) $user['id'],
        ':plan_id' => (int) $plan['id'],
        ':applicant_name' => (string) ($user['full_name'] ?? 'User'),
        ':email' => (string) ($user['email'] ?? ''),
        ':phone' => $phone,
        ':amount' => (float) $plan['price'],
        ':payment_method' => $paymentMethod,
        ':reference_no' => $referenceNo,
        ':notes' => $notes,
    ]);

    set_flash('success', 'Your membership application has been submitted.');
    redirect('user/apply_membership.php');
}

$success = get_flash('success');
$error = get_flash('error');

$plans = $pdo->query("
    SELECT *
    FROM membership_plans
    WHERE status = 'active'
    ORDER BY price ASC, duration_months ASC
")->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT ma.*, mp.name AS plan_name
    FROM membership_applications ma
    LEFT JOIN membership_plans mp ON mp.id = ma.plan_id
    WHERE ma.user_id = :user_id
    ORDER BY ma.created_at DESC
");
$stmt->execute([':user_id' => (int) $user['id']]);
$applications = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply Membership - GymFitness</title>
    <link rel="stylesheet" href="../assets/style.css">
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
            <section class="admin-hero-panel">
                <div>
                    <span class="eyebrow">Membership Application</span>
                    <h1>Apply for a Gym Plan</h1>
                    <p>Select a plan, choose your payment method, and submit your application.</p>
                </div>
            </section>

            <?php if ($success): ?>
                <div class="alert alert-success"><?= e($success) ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-bottom: 30px;">
                <section class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Application Form</h2>
                    </div>

                    <form method="POST" style="display: grid; gap: 20px;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                        <div>
                            <label style="display: block; margin-bottom: 8px; font-size: 13px; font-weight: 600; text-transform: uppercase; color: #9db0c3;">Membership Plan</label>
                            <select id="plan_id" name="plan_id" required style="width: 100%; padding: 12px 16px; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 12px; background: rgba(255, 255, 255, 0.05); color: #ffffff;">
                                <option value="">Select Plan</option>
                                <?php foreach ($plans as $plan): ?>
                                    <option value="<?= (int) $plan['id'] ?>">
                                        <?= e($plan['name']) ?> - â‚±<?= number_format((float) $plan['price'], 2) ?> / <?= (int) $plan['duration_months'] ?> month(s)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label style="display: block; margin-bottom: 8px; font-size: 13px; font-weight: 600; text-transform: uppercase; color: #9db0c3;">Phone Number</label>
                            <input type="text" id="phone" name="phone" placeholder="09xxxxxxxxx" style="width: 100%; padding: 12px 16px; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 12px; background: rgba(255, 255, 255, 0.05); color: #ffffff;">
                        </div>

                        <div>
                            <label style="display: block; margin-bottom: 8px; font-size: 13px; font-weight: 600; text-transform: uppercase; color: #9db0c3;">Payment Method</label>
                            <select id="payment_method" name="payment_method" required style="width: 100%; padding: 12px 16px; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 12px; background: rgba(255, 255, 255, 0.05); color: #ffffff;">
                                <option value="cash">Cash</option>
                                <option value="gcash">GCash</option>
                                <option value="maya">Maya</option>
                                <option value="bank">Bank</option>
                            </select>
                        </div>

                        <div>
                            <label style="display: block; margin-bottom: 8px; font-size: 13px; font-weight: 600; text-transform: uppercase; color: #9db0c3;">Reference Number</label>
                            <input type="text" id="reference_no" name="reference_no" placeholder="Required for GCash, Maya, Bank" style="width: 100%; padding: 12px 16px; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 12px; background: rgba(255, 255, 255, 0.05); color: #ffffff;">
                        </div>

                        <div>
                            <label style="display: block; margin-bottom: 8px; font-size: 13px; font-weight: 600; text-transform: uppercase; color: #9db0c3;">Notes</label>
                            <textarea id="notes" name="notes" placeholder="Optional notes" style="width: 100%; padding: 12px 16px; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 12px; background: rgba(255, 255, 255, 0.05); color: #ffffff; min-height: 100px;"></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary" style="padding: 14px 24px; font-weight: 600;">Submit Application</button>
                    </form>
                </section>

                <section class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>My Applications</h2>
                    </div>

                    <?php if (!$applications): ?>
                        <div style="text-align: center; padding: 40px 20px; color: #9db0c3;">
                            <p>You have not submitted any application yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="payment-table-wrap">
                            <table class="payment-table">
                                <thead>
                                    <tr>
                                        <th>Plan</th>
                                        <th>Amount</th>
                                        <th>Method</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($applications as $row): ?>
                                        <tr>
                                            <td><?= e($row['plan_name'] ?: 'No Plan') ?></td>
                                            <td>â‚±<?= number_format((float) $row['amount'], 2) ?></td>
                                            <td><?= ucfirst(e($row['payment_method'])) ?></td>
                                            <td><span class="badge <?= e($row['status']) ?>"><?= ucfirst(e($row['status'])) ?></span></td>
                                            <td><span class="badge <?= e($row['payment_status']) ?>"><?= ucfirst(e($row['payment_status'])) ?></span></td>
                                            <td><?= e(date('M d, Y', strtotime((string) $row['created_at']))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>
</body>

</html>




