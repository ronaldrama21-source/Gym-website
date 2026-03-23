<?php
declare(strict_types=1);

require_once __DIR__ . '/../functions.php';
require_user_role();

$currentPage = 'membership';
$user = current_user();
$pdo = db();

$token = trim((string) ($_GET['token'] ?? ''));
$error = '';
$success = '';

ensure_payment_confirmations_table($pdo);

if ($token === '') {
    $error = 'Invalid confirmation link.';
} else {
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM payment_confirmations
            WHERE confirmation_token = ? 
              AND user_id = ? 
              AND status = 'pending'
              AND expires_at > NOW()
            LIMIT 1
        ");
        $stmt->execute([$token, (int)$user['id']]);
        $confirmation = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$confirmation) {
            $stmt = $pdo->prepare("
                SELECT status, expires_at FROM payment_confirmations 
                WHERE confirmation_token = ? AND user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$token, (int)$user['id']]);
            $existingToken = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existingToken) {
                if ($existingToken['status'] === 'confirmed') {
                    $error = 'This confirmation link has already been used.';
                } elseif (strtotime($existingToken['expires_at']) <= time()) {
                    $error = 'This confirmation link has expired. Please request a new one.';
                } else {
                    $error = 'Invalid confirmation link.';
                }
            } else {
                $error = 'Invalid confirmation link.';
            }
        } else {
            $stmt = $pdo->prepare("
                UPDATE payment_confirmations 
                SET status = 'confirmed', confirmed_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([(int)$confirmation['id']]);
            
            $success = 'Payment confirmed! You can now proceed with the transaction.';
            
            header('Location: ' . url_for('user/payments.php?booking=' . $confirmation['booking_id'] . '&confirmed=' . $token));
            exit;
        }
    } catch (Exception $e) {
        $error = 'Database error: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Confirmation | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../assets/user-white-theme.css?v=<?= time() ?>">
</head>

<body>
    <div class="dashboard-shell">
        <?php include __DIR__ . '/partials/sidebar.php'; ?>
        
        <main class="dashboard-main">
            <?php if ($error): ?>
                <section class="admin-hero-panel" style="background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(220, 38, 38, 0.05));">
                    <div>
                        <span class="eyebrow" style="background: rgba(239, 68, 68, 0.2); color: #ef4444;">âŒ Error</span>
                        <h1>Confirmation Failed</h1>
                        <p><?= e($error) ?></p>
                    </div>
                </section>
                
                <div style="text-align: center; margin-top: 30px;">
                    <a href="<?= e(url_for('user/class_schedule.php')) ?>" class="btn btn-primary">Back to Classes</a>
                </div>
            <?php elseif ($success): ?>
                <section class="admin-hero-panel">
                    <div>
                        <span class="eyebrow">âœ“ Confirmed</span>
                        <h1>Payment Confirmed!</h1>
                        <p><?= e($success) ?></p>
                    </div>
                </section>
            <?php endif; ?>
    </div>
</body>
</html>




