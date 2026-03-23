<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../functions.php';

require_user_role();

$currentPage = 'payments';
$pdo = db();
$user = current_user();
$userId = (int) ($user['id'] ?? 0);

function user_url(string $path): string
{
    return url_for('user/' . $path);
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

// Ensure payments table exists
if (!table_exists($pdo, 'payments')) {
    $pdo->exec("
        CREATE TABLE payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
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

// Add booking_id column if it doesn't exist
if (!column_exists($pdo, 'payments', 'booking_id')) {
    $pdo->exec("ALTER TABLE payments ADD COLUMN booking_id INT DEFAULT NULL AFTER user_id");
}

$bookingId = (int) ($_GET['booking'] ?? 0);
$booking = null;
$payment = null;

if ($bookingId > 0) {
    // Get booking details with class information
    $stmt = $pdo->prepare("
        SELECT 
            cb.*,
            cs.class_name,
            cs.trainer_name,
            cs.class_date,
            cs.start_time,
            cs.end_time,
            cs.room_name,
            cs.class_fee
        FROM class_bookings cb
        JOIN class_schedules cs ON cs.id = cb.schedule_id
        WHERE cb.id = ? AND cb.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$bookingId, $userId]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($booking) {
        // Get payment record
        $stmt = $pdo->prepare("
            SELECT * FROM payments 
            WHERE booking_id = ? AND user_id = ?
            ORDER BY created_at DESC
            LIMIT 1
        ");
        $stmt->execute([$bookingId, $userId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

// Handle delete payment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$booking) {
    verify_csrf();
    
    $action = (string) ($_POST['action'] ?? '');
    
    if ($action === 'delete_payment') {
        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        
        if ($paymentId > 0) {
            try {
                // Verify the payment belongs to the user
                $stmt = $pdo->prepare("SELECT id FROM payments WHERE id = ? AND user_id = ? LIMIT 1");
                $stmt->execute([$paymentId, $userId]);
                
                if ($stmt->fetchColumn()) {
                    // Delete the payment
                    $stmt = $pdo->prepare("DELETE FROM payments WHERE id = ? AND user_id = ?");
                    $stmt->execute([$paymentId, $userId]);
                    
                    set_flash('success', 'Payment record deleted successfully.');
                } else {
                    set_flash('error', 'Payment record not found or access denied.');
                }
            } catch (Exception $e) {
                set_flash('error', 'Failed to delete payment record. Please try again.');
            }
        }
        
        header('Location: ' . user_url('payments.php'));
        exit;
    }
}

// Handle payment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $booking) {
    verify_csrf();
    
    $action = (string) ($_POST['action'] ?? '');
    
    if ($action === 'request_confirmation') {
        require_once __DIR__ . '/../mailer.php';
        
        try {
            $confirmationToken = create_payment_confirmation($pdo, $userId, $bookingId);
            
            $emailResult = send_payment_confirmation_email(
                $user['email'],
                $user['full_name'],
                $booking,
                $confirmationToken
            );
            
            if ($emailResult['ok']) {
                set_flash('success', 'Confirmation email sent! Please check your email and click the confirmation link before proceeding with payment.');
            } else {
                set_flash('error', 'Failed to send confirmation email: ' . $emailResult['message']);
            }
            
        } catch (Exception $e) {
            set_flash('error', 'Failed to create payment confirmation. Please try again.');
        }
        
        header('Location: ' . user_url('payments.php?booking=' . $bookingId));
        exit;
    }
    
    if ($action === 'process_payment') {
        $confirmedToken = trim((string) ($_GET['confirmed'] ?? ''));
        $isConfirmed = false;
        
        if ($confirmedToken !== '') {
            $stmt = $pdo->prepare("
                SELECT id FROM payment_confirmations 
                WHERE confirmation_token = ? AND user_id = ? AND booking_id = ? AND status = 'confirmed'
                LIMIT 1
            ");
            $stmt->execute([$confirmedToken, $userId, $bookingId]);
            $isConfirmed = (bool)$stmt->fetchColumn();
        }
        
        if (!$isConfirmed) {
            set_flash('error', 'Payment confirmation required. Please confirm via email first.');
            header('Location: ' . user_url('payments.php?booking=' . $bookingId));
            exit;
        }
        
        $paymentMethod = trim((string) ($_POST['payment_method'] ?? 'cash'));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        
        $allowedMethods = ['cash', 'gcash', 'bank_transfer', 'credit_card'];
        if (!in_array($paymentMethod, $allowedMethods)) {
            $paymentMethod = 'cash';
        }
        
        try {
            if ($payment) {
                $stmt = $pdo->prepare("
                    UPDATE payments 
                    SET payment_method = ?, status = 'paid', payment_date = NOW(), notes = ?
                    WHERE id = ?
                ");
                $stmt->execute([$paymentMethod, $notes, $payment['id']]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO payments (
                        user_id, booking_id, amount, payment_method, 
                        status, payment_date, description, notes
                    ) VALUES (?, ?, ?, ?, 'paid', NOW(), ?, ?)
                ");
                $stmt->execute([
                    $userId,
                    $bookingId,
                    $booking['amount'],
                    $paymentMethod,
                    'Class booking payment for ' . $booking['class_name'],
                    $notes
                ]);
            }
            
            $stmt = $pdo->prepare("
                UPDATE class_bookings 
                SET payment_status = 'paid' 
                WHERE id = ?
            ");
            $stmt->execute([$bookingId]);
            
            set_flash('success', 'Payment completed successfully! Your class booking is confirmed.');
            header('Location: ' . user_url('class_schedule.php'));
            exit;
            
        } catch (Exception $e) {
            set_flash('error', 'Payment processing failed. Please try again.');
        }
    }
}

// Get all user payments for history
$allPayments = [];
if (table_exists($pdo, 'payments')) {
    $stmt = $pdo->prepare("
        SELECT 
            p.*,
            cb.schedule_id,
            cs.class_name,
            cs.trainer_name,
            cs.class_date
        FROM payments p
        LEFT JOIN class_bookings cb ON cb.id = p.booking_id
        LEFT JOIN class_schedules cs ON cs.id = cb.schedule_id
        WHERE p.user_id = ?
        ORDER BY p.created_at DESC
    ");
    $stmt->execute([$userId]);
    $allPayments = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$success = get_flash('success');
$error = get_flash('error');
$userName = trim((string) ($user['full_name'] ?? $user['name'] ?? 'User'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments - GymFitness</title>
    <link rel="stylesheet" href="<?= e(url_for('assets/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(url_for('assets/user-white-theme.css')) ?>?v=<?= time() ?>">
    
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
        <?php include __DIR__ . '/partials/sidebar.php'; ?>
        
        <main class="dashboard-main">
            <?php if ($success): ?>
                <div class="alert alert-success"><?= e($success) ?></div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>
            
            <?php if ($booking && $booking['payment_status'] === 'pending'): ?>
                <section class="admin-hero-panel">
                    <div>
                        <span class="eyebrow">Payment Required</span>
                        <h1>Complete Your Payment</h1>
                        <p>Please complete your payment to confirm your class booking.</p>
                    </div>
                </section>
                
                <section class="admin-panel">
                    <div class="admin-panel-header">
                        <h2 class="admin-panel-title">Class Booking Details</h2>
                    </div>
                    
                    <div class="admin-panel-content">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                            <div style="padding: 14px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                <span style="display: block; color: #6b7280; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">Class Name</span>
                                <strong style="color: #1f2937; font-size: 14px; font-weight: 600; display: block;"><?= e($booking['class_name']) ?></strong>
                            </div>
                            
                            <div style="padding: 14px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                <span style="display: block; color: #6b7280; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">Trainer</span>
                                <strong style="color: #1f2937; font-size: 14px; font-weight: 600; display: block;"><?= e($booking['trainer_name']) ?></strong>
                            </div>
                            
                            <div style="padding: 14px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                <span style="display: block; color: #6b7280; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">Date</span>
                                <strong style="color: #1f2937; font-size: 14px; font-weight: 600; display: block;"><?= e(date('M d, Y', strtotime($booking['class_date']))) ?></strong>
                            </div>
                            
                            <div style="padding: 14px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                <span style="display: block; color: #6b7280; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">Time</span>
                                <strong style="color: #1f2937; font-size: 14px; font-weight: 600; display: block;"><?= e(substr($booking['start_time'], 0, 5)) ?> - <?= e(substr($booking['end_time'], 0, 5)) ?></strong>
                            </div>
                            
                            <?php if (!empty($booking['room_name'])): ?>
                                <div style="padding: 14px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                    <span style="display: block; color: #6b7280; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">Room</span>
                                    <strong style="color: #1f2937; font-size: 14px; font-weight: 600; display: block;"><?= e($booking['room_name']) ?></strong>
                                </div>
                            <?php endif; ?>
                            
                            <div style="padding: 14px; background: #ecfdf5; border-radius: 8px; border: 2px solid #10b981;">
                                <span style="display: block; color: #047857; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">Total Amount</span>
                                <strong style="color: #059669; font-size: 18px; font-weight: 700; display: block;">₱<?= number_format((float) $booking['amount'], 2) ?></strong>
                            </div>
                        </div>
                    </div>
                </section>
                
                <section class="admin-panel">
                    <div class="admin-panel-header">
                        <h2 class="admin-panel-title">Complete Payment</h2>
                    </div>
                    
                    <div class="admin-panel-content">
                        <?php 
                        $confirmedToken = trim((string) ($_GET['confirmed'] ?? ''));
                        $isConfirmed = false;
                        
                        if ($confirmedToken !== '') {
                            $stmt = $pdo->prepare("
                                SELECT id FROM payment_confirmations 
                                WHERE confirmation_token = ? AND user_id = ? AND booking_id = ? AND status = 'confirmed'
                                LIMIT 1
                            ");
                            $stmt->execute([$confirmedToken, $userId, $bookingId]);
                            $isConfirmed = (bool)$stmt->fetchColumn();
                        }
                        ?>
                        
                        <?php if (!$isConfirmed): ?>
                            <div style="background: #fef3c7; border: 2px solid #fbbf24; border-radius: 10px; padding: 18px; margin-bottom: 20px;">
                                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                                    <span style="font-size: 24px;">📧</span>
                                    <h3 style="color: #92400e; margin: 0; font-size: 16px; font-weight: 700;">Email Confirmation Required</h3>
                                </div>
                                <p style="color: #78350f; margin: 0 0 14px; font-size: 13px; line-height: 1.5;">
                                    For security purposes, you must confirm this payment transaction via email before proceeding.
                                </p>
                                <form method="POST" style="margin: 0;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="request_confirmation">
                                    <button type="submit" class="btn btn-primary" style="background: linear-gradient(135deg, #f59e0b, #d97706); border: none; padding: 10px 20px; font-weight: 600; font-size: 13px;">
                                        📧 Send Confirmation Email
                                    </button>
                                </form>
                            </div>
                            
                            <div style="opacity: 0.5; pointer-events: none;">
                        <?php else: ?>
                            <div style="background: #d1fae5; border: 2px solid #10b981; border-radius: 10px; padding: 18px; margin-bottom: 20px;">
                                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
                                    <span style="font-size: 24px;">✅</span>
                                    <h3 style="color: #065f46; margin: 0; font-size: 16px; font-weight: 700;">Payment Confirmed via Email</h3>
                                </div>
                                <p style="color: #047857; margin: 0; font-size: 13px;">
                                    Your payment has been confirmed. You can now proceed with the transaction.
                                </p>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" style="display: grid; gap: 20px;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="process_payment">
                            
                            <div>
                                <label style="color: #000000 !important; font-size: 14px !important; font-weight: 700 !important; text-transform: uppercase !important; letter-spacing: 0.5px !important; display: block !important; margin-bottom: 12px !important;">Select Payment Method</label>
                                
                                <div style="display: grid; gap: 10px;">
                                    <label style="display: flex; align-items: center; padding: 14px 18px; border: 2px solid #d1d5db; border-radius: 8px; cursor: pointer; transition: all 0.2s ease; background: #ffffff;" 
                                           onmouseover="this.style.borderColor='#10b981'; this.style.background='#f0fdf4'" 
                                           onmouseout="this.style.borderColor='#d1d5db'; this.style.background='#ffffff'">
                                        <input type="radio" name="payment_method" value="cash" checked style="margin-right: 14px; accent-color: #10b981; width: 20px; height: 20px;">
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                            <span style="font-size: 24px;">💵</span>
                                            <div>
                                                <strong style="color: #000000 !important; display: block !important; font-size: 15px !important; font-weight: 700 !important; margin-bottom: 2px !important;">Cash Payment</strong>
                                                <small style="color: #374151 !important; font-size: 12px !important; font-weight: 500 !important;">Pay at the gym counter</small>
                                            </div>
                                        </div>
                                    </label>
                                    
                                    <label style="display: flex; align-items: center; padding: 14px 18px; border: 2px solid #d1d5db; border-radius: 8px; cursor: pointer; transition: all 0.2s ease; background: #ffffff;" 
                                           onmouseover="this.style.borderColor='#10b981'; this.style.background='#f0fdf4'" 
                                           onmouseout="this.style.borderColor='#d1d5db'; this.style.background='#ffffff'">
                                        <input type="radio" name="payment_method" value="gcash" style="margin-right: 14px; accent-color: #10b981; width: 20px; height: 20px;">
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                            <span style="font-size: 24px;">📱</span>
                                            <div>
                                                <strong style="color: #000000 !important; display: block !important; font-size: 15px !important; font-weight: 700 !important; margin-bottom: 2px !important;">GCash</strong>
                                                <small style="color: #374151 !important; font-size: 12px !important; font-weight: 500 !important;">Mobile wallet payment</small>
                                            </div>
                                        </div>
                                    </label>
                                    
                                    <label style="display: flex; align-items: center; padding: 14px 18px; border: 2px solid #d1d5db; border-radius: 8px; cursor: pointer; transition: all 0.2s ease; background: #ffffff;" 
                                           onmouseover="this.style.borderColor='#10b981'; this.style.background='#f0fdf4'" 
                                           onmouseout="this.style.borderColor='#d1d5db'; this.style.background='#ffffff'">
                                        <input type="radio" name="payment_method" value="bank_transfer" style="margin-right: 14px; accent-color: #10b981; width: 20px; height: 20px;">
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                            <span style="font-size: 24px;">🏦</span>
                                            <div>
                                                <strong style="color: #000000 !important; display: block !important; font-size: 15px !important; font-weight: 700 !important; margin-bottom: 2px !important;">Bank Transfer</strong>
                                                <small style="color: #374151 !important; font-size: 12px !important; font-weight: 500 !important;">Online banking transfer</small>
                                            </div>
                                        </div>
                                    </label>
                                    
                                    <label style="display: flex; align-items: center; padding: 14px 18px; border: 2px solid #d1d5db; border-radius: 8px; cursor: pointer; transition: all 0.2s ease; background: #ffffff;" 
                                           onmouseover="this.style.borderColor='#10b981'; this.style.background='#f0fdf4'" 
                                           onmouseout="this.style.borderColor='#d1d5db'; this.style.background='#ffffff'">
                                        <input type="radio" name="payment_method" value="credit_card" style="margin-right: 14px; accent-color: #10b981; width: 20px; height: 20px;">
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                            <span style="font-size: 24px;">💳</span>
                                            <div>
                                                <strong style="color: #000000 !important; display: block !important; font-size: 15px !important; font-weight: 700 !important; margin-bottom: 2px !important;">Credit Card</strong>
                                                <small style="color: #374151 !important; font-size: 12px !important; font-weight: 500 !important;">Visa, Mastercard, etc.</small>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                            </div>
                            
                            <div>
                                <label style="color: #000000 !important; font-size: 14px !important; font-weight: 700 !important; text-transform: uppercase !important; letter-spacing: 0.5px !important; display: block !important; margin-bottom: 10px !important;">Payment Notes (Optional)</label>
                                <textarea name="notes" rows="3" placeholder="Add reference numbers, transaction details, or special instructions..."
                                          style="width: 100%; padding: 12px; border: 2px solid #d1d5db; border-radius: 8px; background: #ffffff; color: #000000 !important; font-family: inherit; font-size: 14px !important; resize: vertical; transition: all 0.2s ease;"
                                          onfocus="this.style.borderColor='#10b981'; this.style.background='#f0fdf4'"
                                          onblur="this.style.borderColor='#d1d5db'; this.style.background='#ffffff'"></textarea>
                            </div>
                            
                            <div style="display: flex; gap: 12px; justify-content: flex-end; padding-top: 16px; border-top: 2px solid #e5e7eb;">
                                <a href="<?= e(user_url('class_schedule.php')) ?>" class="btn btn-secondary" style="padding: 11px 20px; font-weight: 600; font-size: 13px;">Cancel Booking</a>
                                <button type="submit" class="btn btn-primary" style="padding: 11px 24px; font-weight: 600; font-size: 13px; background: linear-gradient(135deg, #10b981, #059669); border: none; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);">
                                    <?= $isConfirmed ? '✓ Complete Payment' : '📧 Confirm via Email First' ?> - ₱<?= number_format((float) $booking['amount'], 2) ?>
                                </button>
                            </div>
                        </form>
                        
                        <?php if (!$isConfirmed): ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>
                
            <?php elseif ($booking && $booking['payment_status'] === 'paid'): ?>
                <?php $isFreeClass = (float)($booking['amount'] ?? 0) == 0; ?>
                <section class="admin-hero-panel">
                    <div>
                        <?php if ($isFreeClass): ?>
                            <span class="eyebrow">✓ Class Confirmed</span>
                            <h1>Class Booking Confirmed!</h1>
                            <p>Your free class booking has been confirmed. No payment required!</p>
                        <?php else: ?>
                            <span class="eyebrow">✓ Payment Complete</span>
                            <h1>Payment Successful!</h1>
                            <p>Your class booking has been confirmed. Thank you for your payment!</p>
                        <?php endif; ?>
                    </div>
                </section>
                
                <section class="admin-panel">
                    <div class="admin-panel-head">
                        <h2>Booking Confirmed</h2>
                    </div>
                    
                    <div class="overview-list">
                        <div class="overview-item">
                            <span class="overview-label">Class Name</span>
                            <strong><?= e($booking['class_name']) ?></strong>
                        </div>
                        
                        <div class="overview-item">
                            <span class="overview-label">Trainer</span>
                            <strong><?= e($booking['trainer_name']) ?></strong>
                        </div>
                        
                        <div class="overview-item">
                            <span class="overview-label">Date</span>
                            <strong><?= e(date('M d, Y', strtotime($booking['class_date']))) ?></strong>
                        </div>
                        
                        <div class="overview-item">
                            <span class="overview-label">Time</span>
                            <strong><?= e(substr($booking['start_time'], 0, 5)) ?> - <?= e(substr($booking['end_time'], 0, 5)) ?></strong>
                        </div>
                        
                        <div class="overview-item">
                            <span class="overview-label"><?= $isFreeClass ? 'Class Fee' : 'Amount Paid' ?></span>
                            <?php if ($isFreeClass): ?>
                                <strong style="color: #22c55e; font-size: 1.2em;">Free</strong>
                            <?php else: ?>
                                <strong style="color: #22c55e; font-size: 1.2em;">₱<?= number_format((float) $booking['amount'], 2) ?></strong>
                            <?php endif; ?>
                        </div>
                        
                        <div class="overview-item">
                            <span class="overview-label">Status</span>
                            <strong style="color: #22c55e;">✓ Confirmed</strong>
                        </div>
                    </div>
                    
                    <div style="text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid rgba(255, 255, 255, 0.1);">
                        <div style="margin-bottom: 20px;">
                            <div style="display: inline-block; padding: 12px 20px; background: rgba(34, 197, 94, 0.1); border: 1px solid rgba(34, 197, 94, 0.3); border-radius: 8px; color: #22c55e; font-weight: 600; margin-bottom: 15px;">
                                <?= $isFreeClass ? '🎉 Your free class spot is reserved! See you at the gym.' : '🎉 Your spot is reserved! See you at the gym.' ?>
                            </div>
                        </div>
                        <div style="display: flex; gap: 15px; justify-content: center; flex-wrap: wrap;">
                            <a href="<?= e(user_url('class_schedule.php')) ?>" class="btn btn-primary">View My Classes</a>
                            <a href="<?= e(user_url('user_dashboard.php')) ?>" class="btn btn-secondary">Back to Dashboard</a>
                        </div>
                    </div>
                </section>
                
            <?php else: ?>
                <section class="admin-hero-panel">
                    <div>
                        <span class="eyebrow">Payment History</span>
                        <h1>My Payments</h1>
                        <p class="muted">View your payment history and transaction details.</p>
                    </div>

                    <div class="admin-hero-card">
                        <span>Member Portal</span>
                        <strong>GymFitness</strong>
                        <small>Track your payments and transactions</small>
                    </div>
                </section>

                <?php
                // Calculate payment statistics
                $totalPaid = 0;
                $totalPending = 0;
                $paidCount = 0;
                $pendingCount = 0;
                
                foreach ($allPayments as $p) {
                    if ($p['status'] === 'paid') {
                        $totalPaid += (float) $p['amount'];
                        $paidCount++;
                    } elseif ($p['status'] === 'pending') {
                        $totalPending += (float) $p['amount'];
                        $pendingCount++;
                    }
                }
                ?>

                <!-- Payment Stats -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 32px;">
                    <div class="admin-stat-card stat-gradient-green">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Total Paid</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-bottom: 4px;">₱<?= number_format($totalPaid, 2) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;"><?= $paidCount ?> completed payments</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">✅</span>
                        </div>
                    </div>

                    <div class="admin-stat-card stat-gradient-orange">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Pending</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-bottom: 4px;">₱<?= number_format($totalPending, 2) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;"><?= $pendingCount ?> pending payments</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">⏳</span>
                        </div>
                    </div>

                    <div class="admin-stat-card stat-gradient-blue">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="color: rgba(255,255,255,0.9) !important; font-size: 11px !important; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Total Transactions</span>
                                <strong style="color: white !important; font-size: 32px !important; display: block; margin-bottom: 4px;"><?= count($allPayments) ?></strong>
                                <span style="color: rgba(255,255,255,0.8) !important; font-size: 12px !important;">All time</span>
                            </div>
                            <span style="font-size: 48px; opacity: 0.3;">📊</span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($allPayments): ?>
                <section class="admin-panel">
                    <div class="admin-panel-header">
                        <h2 class="admin-panel-title">Payment History</h2>
                        <span style="font-size: 13px; color: #6b7280; font-weight: 600;"><?= count($allPayments) ?> transactions</span>
                    </div>
                    
                    <div class="admin-panel-content">
                        <div style="display: grid; gap: 16px;">
                            <?php foreach ($allPayments as $paymentRecord): ?>
                                <div style="padding: 18px; background: #ffffff; border-radius: 10px; border-left: 4px solid <?= $paymentRecord['status'] === 'paid' ? '#10b981' : ($paymentRecord['status'] === 'pending' ? '#f59e0b' : '#ef4444') ?>; box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1); transition: all 0.2s ease;"
                                     onmouseover="this.style.boxShadow='0 4px 12px rgba(0, 0, 0, 0.15)'; this.style.transform='translateY(-2px)'"
                                     onmouseout="this.style.boxShadow='0 2px 6px rgba(0, 0, 0, 0.1)'; this.style.transform='translateY(0)'">
                                    
                                    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px; flex-wrap: wrap; gap: 10px;">
                                        <div>
                                            <h3 style="color: #1f2937; margin: 0 0 4px 0; font-size: 15px; font-weight: 700;"><?= e($paymentRecord['class_name'] ?? 'Payment') ?></h3>
                                            <p style="color: #4b5563; margin: 0; font-size: 12px;"><?= e($paymentRecord['description'] ?? '') ?></p>
                                        </div>
                                        <span class="badge <?= e($paymentRecord['status']) ?>" style="font-weight: 600; font-size: 11px;">
                                            <?= ucfirst(e($paymentRecord['status'])) ?>
                                        </span>
                                    </div>
                                    
                                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; margin-bottom: 12px;">
                                        <div style="text-align: center; padding: 10px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                            <span style="display: block; color: #6b7280; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">Amount</span>
                                            <strong style="color: #059669; font-size: 15px; font-weight: 700;">₱<?= number_format((float) $paymentRecord['amount'], 2) ?></strong>
                                        </div>
                                        
                                        <div style="text-align: center; padding: 10px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                            <span style="display: block; color: #6b7280; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">Method</span>
                                            <strong style="color: #1f2937; font-size: 13px; font-weight: 600;"><?= ucfirst(str_replace('_', ' ', e($paymentRecord['payment_method']))) ?></strong>
                                        </div>
                                        
                                        <div style="text-align: center; padding: 10px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                            <span style="display: block; color: #6b7280; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">Date</span>
                                            <strong style="color: #1f2937; font-size: 12px; font-weight: 600;">
                                                <?= $paymentRecord['payment_date'] 
                                                    ? e(date('M d, Y', strtotime($paymentRecord['payment_date']))) 
                                                    : 'Pending' ?>
                                            </strong>
                                        </div>
                                        
                                        <?php if (!empty($paymentRecord['class_date'])): ?>
                                            <div style="text-align: center; padding: 10px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                                                <span style="display: block; color: #6b7280; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">Class Date</span>
                                                <strong style="color: #1f2937; font-size: 12px; font-weight: 600;"><?= e(date('M d, Y', strtotime($paymentRecord['class_date']))) ?></strong>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if (!empty($paymentRecord['notes'])): ?>
                                        <div style="margin-top: 12px; padding: 10px; background: #eff6ff; border-radius: 6px; border-left: 3px solid #3b82f6;">
                                            <div style="display: flex; align-items: flex-start; gap: 8px;">
                                                <span style="color: #1e40af; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Notes:</span>
                                                <span style="color: #1e3a8a; font-size: 12px; line-height: 1.5; font-weight: 500;"><?= e($paymentRecord['notes']) ?></span>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($paymentRecord['status'] === 'paid'): ?>
                                        <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                                            <form method="POST" style="margin: 0;" onsubmit="return confirm('Are you sure you want to delete this payment record? This action cannot be undone.');">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_payment">
                                                <input type="hidden" name="payment_id" value="<?= (int) $paymentRecord['id'] ?>">
                                                <button type="submit" style="padding: 7px 14px; font-size: 12px; font-weight: 600; background: #ef4444; color: #ffffff; border: none; border-radius: 6px; cursor: pointer; transition: all 0.2s ease;"
                                                        onmouseover="this.style.background='#dc2626'"
                                                        onmouseout="this.style.background='#ef4444'">
                                                    🗑️ Delete
                                                </button>
                                            </form>
                                            <button onclick="printReceipt(<?= (int) $paymentRecord['id'] ?>)" 
                                                    class="btn btn-secondary" style="padding: 7px 14px; font-size: 12px; font-weight: 600;">
                                                🖨️ Print Receipt
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb; text-align: right;">
                                            <form method="POST" style="margin: 0; display: inline-block;" onsubmit="return confirm('Are you sure you want to delete this payment record? This action cannot be undone.');">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_payment">
                                                <input type="hidden" name="payment_id" value="<?= (int) $paymentRecord['id'] ?>">
                                                <button type="submit" style="padding: 7px 14px; font-size: 12px; font-weight: 600; background: #ef4444; color: #ffffff; border: none; border-radius: 6px; cursor: pointer; transition: all 0.2s ease;"
                                                        onmouseover="this.style.background='#dc2626'"
                                                        onmouseout="this.style.background='#ef4444'">
                                                    🗑️ Delete
                                                </button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php else: ?>
                <section class="admin-panel">
                    <div class="admin-panel-content">
                        <div class="empty-state">
                            <div style="font-size: 48px; margin-bottom: 16px;">💳</div>
                            <div style="margin-bottom: 8px;">No payment history yet</div>
                            <small>Your payment transactions will appear here</small>
                        </div>
                    </div>
                </section>
            <?php endif; ?>
        </main>
    </div>

    <!-- Receipt Modal -->
    <div id="receiptModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.8); z-index: 1000; backdrop-filter: blur(5px);">
        <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: #ffffff; border-radius: 15px; max-width: 500px; width: 90%; max-height: 90%; overflow-y: auto; box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);">
            <div id="receiptContent" style="padding: 30px; color: #1a1a1a; font-family: 'Courier New', monospace;">
                <!-- Receipt content will be loaded here -->
            </div>
            <div style="padding: 20px 30px; border-top: 1px solid #e5e5e5; background: #f8f9fa; border-radius: 0 0 15px 15px; display: flex; gap: 10px; justify-content: flex-end;">
                <button onclick="printReceiptContent()" style="background: #22c55e; color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer;">
                    🖨️ Print
                </button>
                <button onclick="closeReceiptModal()" style="background: #6b7280; color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer;">
                    Close
                </button>
            </div>
        </div>
    </div>

    <script>
        function printReceipt(paymentId) {
            // Find payment data
            const payments = <?= json_encode($allPayments) ?>;
            const payment = payments.find(p => p.id == paymentId);
            
            if (!payment) {
                alert('Payment record not found');
                return;
            }
            
            // Generate receipt content
            const receiptContent = generateReceiptHTML(payment);
            document.getElementById('receiptContent').innerHTML = receiptContent;
            document.getElementById('receiptModal').style.display = 'block';
        }
        
        function generateReceiptHTML(payment) {
            const paymentDate = payment.payment_date ? new Date(payment.payment_date).toLocaleString() : 'Pending';
            const classDate = payment.class_date ? new Date(payment.class_date).toLocaleDateString() : 'N/A';
            
            return `
                <div style="text-align: center; margin-bottom: 25px; border-bottom: 2px solid #1a1a1a; padding-bottom: 20px;">
                    <h1 style="margin: 0; font-size: 24px; font-weight: bold; color: #1a1a1a;">GymFitness</h1>
                    <p style="margin: 5px 0 0 0; font-size: 14px; color: #666;">Member Fitness Panel</p>
                    <p style="margin: 5px 0 0 0; font-size: 12px; color: #666;">Payment Receipt</p>
                </div>
                
                <div style="margin-bottom: 20px;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                        <span style="font-weight: bold;">Receipt #:</span>
                        <span>GS-${payment.id.toString().padStart(6, '0')}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                        <span style="font-weight: bold;">Date:</span>
                        <span>${paymentDate}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                        <span style="font-weight: bold;">Customer:</span>
                        <span><?= e($userName) ?></span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                        <span style="font-weight: bold;">Status:</span>
                        <span style="color: #22c55e; font-weight: bold;">${payment.status.toUpperCase()}</span>
                    </div>
                </div>
                
                <div style="border-top: 1px dashed #666; border-bottom: 1px dashed #666; padding: 15px 0; margin: 20px 0;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                        <span style="font-weight: bold;">Service:</span>
                        <span>${payment.class_name || 'Gym Service'}</span>
                    </div>
                    ${payment.trainer_name ? `
                        <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                            <span>Trainer:</span>
                            <span>${payment.trainer_name}</span>
                        </div>
                    ` : ''}
                    ${payment.class_date ? `
                        <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                            <span>Class Date:</span>
                            <span>${classDate}</span>
                        </div>
                    ` : ''}
                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                        <span>Payment Method:</span>
                        <span>${payment.payment_method.replace('_', ' ').toUpperCase()}</span>
                    </div>
                </div>
                
                <div style="margin: 20px 0;">
                    <div style="display: flex; justify-content: space-between; font-size: 18px; font-weight: bold; margin-bottom: 10px;">
                        <span>TOTAL AMOUNT:</span>
                        <span>₱${parseFloat(payment.amount).toFixed(2)}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 14px; color: #666;">
                        <span>Amount Paid:</span>
                        <span>₱${parseFloat(payment.amount).toFixed(2)}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 14px; color: #666;">
                        <span>Balance:</span>
                        <span>₱0.00</span>
                    </div>
                </div>
                
                ${payment.notes ? `
                    <div style="margin: 20px 0; padding: 10px; background: #f8f9fa; border-radius: 5px;">
                        <div style="font-weight: bold; margin-bottom: 5px;">Notes:</div>
                        <div style="font-size: 12px; color: #666;">${payment.notes}</div>
                    </div>
                ` : ''}
                
                <div style="text-align: center; margin-top: 25px; padding-top: 20px; border-top: 1px dashed #666; font-size: 12px; color: #666;">
                    <p style="margin: 0 0 5px 0;">Thank you for choosing GymFitness!</p>
                    <p style="margin: 0 0 5px 0;">Keep this receipt for your records.</p>
                    <p style="margin: 0;">Generated on ${new Date().toLocaleString()}</p>
                </div>
            `;
        }
        
        function printReceiptContent() {
            const receiptContent = document.getElementById('receiptContent').innerHTML;
            const printWindow = window.open('', '_blank');
            
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Payment Receipt</title>
                    <style>
                        body { 
                            font-family: 'Courier New', monospace; 
                            margin: 20px; 
                            color: #1a1a1a; 
                            line-height: 1.4;
                        }
                        @media print {
                            body { margin: 0; }
                            .no-print { display: none; }
                        }
                    </style>
                </head>
                <body>
                    ${receiptContent}
                </body>
                </html>
            `);
            
            printWindow.document.close();
            printWindow.focus();
            printWindow.print();
            printWindow.close();
        }
        
        function closeReceiptModal() {
            document.getElementById('receiptModal').style.display = 'none';
        }
        
        // Close modal when clicking outside
        document.getElementById('receiptModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeReceiptModal();
            }
        });
    </script>
</body>
</html>





