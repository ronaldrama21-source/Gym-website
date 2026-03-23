<?php
// Add error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../functions.php';

// Check if user is logged in first
if (!is_logged_in()) {
    set_flash('error', 'Please log in to edit your profile.');
    redirect('../login.php');
}

require_user_role();

$user = current_user();
$currentPage = 'user_information';

$error = get_flash('error');
$success = get_flash('success');

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $username = trim($_POST['username'] ?? '');
    $sex = trim($_POST['sex'] ?? '');
    $age = (int) ($_POST['age'] ?? 0);
    $contact_number = trim($_POST['contact_number'] ?? '');
    $address = trim($_POST['address'] ?? '');
    
    // Validate age
    if ($age < 0 || $age > 120) {
        $age = null;
    }
    
    try {
        $pdo = db();
        
        // First, try to add columns if they don't exist
        $columns = [
            'username VARCHAR(50) DEFAULT NULL',
            'sex ENUM("Male", "Female", "Other") DEFAULT NULL',
            'age INT DEFAULT NULL',
            'contact_number VARCHAR(20) DEFAULT NULL',
            'address TEXT DEFAULT NULL'
        ];
        
        foreach ($columns as $column) {
            try {
                $pdo->exec("ALTER TABLE users ADD COLUMN $column");
            } catch (Exception $e) {
                // Column already exists, continue
            }
        }
        
        // Update user information
        $stmt = $pdo->prepare("
            UPDATE users 
            SET username = ?, sex = ?, age = ?, contact_number = ?, address = ?, updated_at = NOW()
            WHERE id = ?
        ");
        
        $stmt->execute([
            $username ?: null,
            $sex ?: null,
            $age ?: null,
            $contact_number ?: null,
            $address ?: null,
            $user['id']
        ]);
        
        set_flash('success', 'Profile updated successfully!');
        redirect('user_dashboard.php');
        
    } catch (Exception $e) {
        $error = 'Failed to update profile: ' . $e->getMessage();
    }
}

// Get current user data
try {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user['id']]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $userData = $user;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../assets/user-white-theme.css?v=<?= time() ?>">
</head>

<body>
    <div class="dashboard-shell">
        <?php require __DIR__ . '/partials/sidebar.php'; ?>

        <main class="dashboard-main">
            <!-- Hero Section -->
            <section class="admin-hero-panel">
                <div>
                    <span class="eyebrow" style="color: #3b82f6 !important;">Edit Profile</span>
                    <h1 style="color: #000000 !important;">Update Your Information</h1>
                    <p class="muted" style="color: #374151 !important;">Manage your personal details and contact information</p>
                </div>

                <div class="admin-hero-card">
                    <span style="color: #ffffff !important;">Member Portal</span>
                    <strong style="color: #ffffff !important;">GymFitness</strong>
                    <small style="color: #ffffff !important;">Keep your profile up to date</small>
                </div>
            </section>

            <!-- Edit Form Panel -->
            <div class="admin-panel" style="max-width: 800px; margin: 0 auto;">
                <div class="admin-panel-header">
                    <h2 class="admin-panel-title" style="color: #000000 !important;">Profile Information</h2>
                </div>

                <div class="admin-panel-content">
                    <?php if ($error): ?>
                        <div class="alert alert-error"><?= e($error) ?></div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success"><?= e($success) ?></div>
                    <?php endif; ?>

                    <form method="post" style="display: grid; gap: 20px;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px;">
                            <div>
                                <label style="color: #000000 !important; font-size: 13px !important; font-weight: 700 !important; display: block; margin-bottom: 8px;">Full Name</label>
                                <input type="text" value="<?= e($userData['full_name'] ?? '') ?>" readonly style="width: 100%; padding: 12px; border: 2px solid #d1d5db; border-radius: 8px; background: #f9fafb; color: #6b7280 !important; font-size: 14px !important;">
                                <small style="color: #6b7280 !important; font-size: 12px !important; display: block; margin-top: 6px;">Contact admin to change your full name</small>
                            </div>

                            <div>
                                <label for="username" style="color: #000000 !important; font-size: 13px !important; font-weight: 700 !important; display: block; margin-bottom: 8px;">Username</label>
                                <input type="text" id="username" name="username" value="<?= e($userData['username'] ?? '') ?>" placeholder="Enter username" style="width: 100%; padding: 12px; border: 2px solid #d1d5db; border-radius: 8px; background: #ffffff; color: #000000 !important; font-size: 14px !important;">
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px;">
                            <div>
                                <label for="sex" style="color: #000000 !important; font-size: 13px !important; font-weight: 700 !important; display: block; margin-bottom: 8px;">Sex</label>
                                <select id="sex" name="sex" style="width: 100%; padding: 12px; border: 2px solid #d1d5db; border-radius: 8px; background: #ffffff; color: #000000 !important; font-size: 14px !important;">
                                    <option value="">Select sex</option>
                                    <option value="Male" <?= ($userData['sex'] ?? '') === 'Male' ? 'selected' : '' ?>>Male</option>
                                    <option value="Female" <?= ($userData['sex'] ?? '') === 'Female' ? 'selected' : '' ?>>Female</option>
                                    <option value="Other" <?= ($userData['sex'] ?? '') === 'Other' ? 'selected' : '' ?>>Other</option>
                                </select>
                            </div>

                            <div>
                                <label for="age" style="color: #000000 !important; font-size: 13px !important; font-weight: 700 !important; display: block; margin-bottom: 8px;">Age</label>
                                <input type="number" id="age" name="age" value="<?= e($userData['age'] ?? '') ?>" min="1" max="120" placeholder="Enter age" style="width: 100%; padding: 12px; border: 2px solid #d1d5db; border-radius: 8px; background: #ffffff; color: #000000 !important; font-size: 14px !important;">
                            </div>
                        </div>

                        <div>
                            <label for="email" style="color: #000000 !important; font-size: 13px !important; font-weight: 700 !important; display: block; margin-bottom: 8px;">Email Address</label>
                            <input type="email" id="email" value="<?= e($userData['email'] ?? '') ?>" readonly style="width: 100%; padding: 12px; border: 2px solid #d1d5db; border-radius: 8px; background: #f9fafb; color: #6b7280 !important; font-size: 14px !important;">
                            <small style="color: #6b7280 !important; font-size: 12px !important; display: block; margin-top: 6px;">Contact admin to change your email address</small>
                        </div>

                        <div>
                            <label for="contact_number" style="color: #000000 !important; font-size: 13px !important; font-weight: 700 !important; display: block; margin-bottom: 8px;">Contact Number</label>
                            <input type="tel" id="contact_number" name="contact_number" value="<?= e($userData['contact_number'] ?? '') ?>" placeholder="Enter contact number" style="width: 100%; padding: 12px; border: 2px solid #d1d5db; border-radius: 8px; background: #ffffff; color: #000000 !important; font-size: 14px !important;">
                        </div>

                        <div>
                            <label for="address" style="color: #000000 !important; font-size: 13px !important; font-weight: 700 !important; display: block; margin-bottom: 8px;">Address</label>
                            <textarea id="address" name="address" rows="3" placeholder="Enter your address" style="width: 100%; padding: 12px; border: 2px solid #d1d5db; border-radius: 8px; background: #ffffff; color: #000000 !important; font-size: 14px !important; resize: vertical;"><?= e($userData['address'] ?? '') ?></textarea>
                        </div>

                        <div style="display: flex; gap: 12px; justify-content: center; margin-top: 24px; padding-top: 24px; border-top: 2px solid #e5e7eb;">
                            <button type="submit" class="btn btn-primary" style="padding: 12px 32px; font-size: 14px; font-weight: 600;">💾 Update Profile</button>
                            <a href="user_dashboard.php" class="btn btn-secondary" style="padding: 12px 32px; font-size: 14px; font-weight: 600;">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
</body>

</html>




