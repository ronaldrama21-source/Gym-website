<?php
require_once __DIR__ . '/../functions.php';
require_user_role();

$user = current_user();
$success = get_flash('success');
$error = get_flash('error');
$currentPage = 'user_information';

// Get fresh user data from database
try {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user['id']]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($userData) {
        $user = $userData;
    }
} catch (Exception $e) {
    // Use existing user data if query fails
}

// Display user information (showing "Not set" for missing fields as originally intended)
$displayName = $user['full_name'] ?? 'Not set';
$email = $user['email'] ?? 'Not set';
$username = $user['username'] ?? 'Not set';
$role = $user['role'] ?? 'Not set';
$createdAt = !empty($user['created_at']) ? date('F d, Y', strtotime($user['created_at'])) : 'Not set';
$sex = $user['sex'] ?? 'Not set';
$age = $user['age'] ?? 'Not set';
$contactNumber = $user['contact_number'] ?? 'Not set';
$address = $user['address'] ?? 'Not set';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Information | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../assets/user-white-theme.css?v=<?= time() ?>">
    <style>
        /* Force modern layout - override any cached styles */
        .dashboard-main {
            background: #f5f5f5 !important;
            padding: 24px !important;
        }
        
        /* Profile header responsive */
        .profile-header-flex {
            display: flex;
            gap: 32px;
            align-items: center;
        }
        
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
            color: white;
            font-weight: 700;
            flex-shrink: 0;
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.3);
        }
        
        .profile-info {
            flex: 1;
            min-width: 0;
        }
        
        .profile-contact-grid {
            display: flex;
            gap: 24px;
            flex-wrap: wrap;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 24px;
        }
        
        /* Responsive breakpoints */
        @media (max-width: 768px) {
            .dashboard-main {
                padding: 16px !important;
            }
            
            .profile-header-flex {
                flex-direction: column;
                text-align: center;
                gap: 20px;
            }
            
            .profile-avatar {
                width: 100px;
                height: 100px;
                font-size: 40px;
            }
            
            .profile-contact-grid {
                justify-content: center;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            
            .page-header-flex {
                flex-direction: column;
                align-items: flex-start !important;
                gap: 16px;
            }
            
            .page-header-flex h1 {
                font-size: 24px !important;
            }
            
            .action-buttons {
                width: 100%;
                justify-content: stretch;
            }
            
            .action-buttons button,
            .action-buttons a {
                flex: 1;
            }
        }
        
        @media (max-width: 480px) {
            .profile-avatar {
                width: 80px;
                height: 80px;
                font-size: 32px;
            }
            
            .profile-contact-grid {
                flex-direction: column;
                gap: 16px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }
        
        /* Ensure all text is visible */
        .dashboard-main h1,
        .dashboard-main h2,
        .dashboard-main h3,
        .dashboard-main p,
        .dashboard-main span,
        .dashboard-main strong,
        .dashboard-main label {
            color: #000000 !important;
        }
    </style>
</head>

<body>
    <div class="dashboard-shell">
        <?php require __DIR__ . '/partials/sidebar.php'; ?>

        <main class="dashboard-main">
            <!-- Page Header -->
            <div style="margin-bottom: 32px;">
                <div class="page-header-flex" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                    <h1 style="color: #000000 !important; font-size: 28px !important; margin: 0; font-weight: 700 !important;">User Profile</h1>
                    <div class="action-buttons" style="display: flex; gap: 12px;">
                        <button onclick="window.print()" class="btn btn-secondary" style="padding: 10px 20px; font-size: 14px; font-weight: 600;">🖨️ Print</button>
                        <a href="edit_profile.php" class="btn btn-primary" style="padding: 10px 20px; font-size: 14px; font-weight: 600;">✏️ Edit Profile</a>
                    </div>
                </div>
            </div>

            <?php if ($success): ?>
                <div class="alert alert-success"><?= e($success) ?></div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <!-- Profile Header Card -->
            <div class="admin-panel" style="margin-bottom: 24px;">
                <div class="admin-panel-content" style="padding: 32px;">
                    <div class="profile-header-flex">
                        <!-- Avatar -->
                        <div class="profile-avatar">
                            <?= strtoupper(substr($displayName, 0, 1)) ?>
                        </div>
                        
                        <!-- User Info -->
                        <div class="profile-info">
                            <h2 style="color: #000000 !important; font-size: 24px !important; font-weight: 700 !important; margin: 0 0 8px 0;"><?= e($displayName) ?></h2>
                            <p style="color: #6b7280 !important; font-size: 14px !important; margin: 0 0 16px 0;"><?= e(ucfirst($role)) ?> • Member since <?= e($createdAt) ?></p>
                            
                            <div class="profile-contact-grid">
                                <div>
                                    <span style="color: #6b7280 !important; font-size: 12px !important; display: block; margin-bottom: 4px;">Email</span>
                                    <a href="mailto:<?= e($email) ?>" style="color: #3b82f6 !important; font-size: 14px !important; text-decoration: none; font-weight: 500 !important; word-break: break-all;"><?= e($email) ?></a>
                                </div>
                                <?php if ($contactNumber !== 'Not set'): ?>
                                <div>
                                    <span style="color: #6b7280 !important; font-size: 12px !important; display: block; margin-bottom: 4px;">Phone</span>
                                    <a href="tel:<?= e($contactNumber) ?>" style="color: #3b82f6 !important; font-size: 14px !important; text-decoration: none; font-weight: 500 !important;"><?= e($contactNumber) ?></a>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Information Grid -->
            <div class="info-grid">
                <!-- Personal Information -->
                <div class="admin-panel">
                    <div class="admin-panel-header">
                        <h3 class="admin-panel-title" style="color: #000000 !important; font-size: 18px !important;">Personal Information</h3>
                    </div>
                    <div class="admin-panel-content">
                        <div style="display: grid; gap: 20px;">
                            <div>
                                <span style="color: #6b7280 !important; font-size: 12px !important; font-weight: 600 !important; text-transform: uppercase; display: block; margin-bottom: 6px;">Full Name</span>
                                <strong style="color: #000000 !important; font-size: 15px !important; font-weight: 600 !important;"><?= e($displayName) ?></strong>
                            </div>
                            <div>
                                <span style="color: #6b7280 !important; font-size: 12px !important; font-weight: 600 !important; text-transform: uppercase; display: block; margin-bottom: 6px;">Username</span>
                                <strong style="color: #000000 !important; font-size: 15px !important; font-weight: 600 !important;"><?= e($username) ?></strong>
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                                <div>
                                    <span style="color: #6b7280 !important; font-size: 12px !important; font-weight: 600 !important; text-transform: uppercase; display: block; margin-bottom: 6px;">Sex</span>
                                    <strong style="color: #000000 !important; font-size: 15px !important; font-weight: 600 !important;"><?= e($sex) ?></strong>
                                </div>
                                <div>
                                    <span style="color: #6b7280 !important; font-size: 12px !important; font-weight: 600 !important; text-transform: uppercase; display: block; margin-bottom: 6px;">Age</span>
                                    <strong style="color: #000000 !important; font-size: 15px !important; font-weight: 600 !important;"><?= e($age) ?></strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Contact Information -->
                <div class="admin-panel">
                    <div class="admin-panel-header">
                        <h3 class="admin-panel-title" style="color: #000000 !important; font-size: 18px !important;">Contact Information</h3>
                    </div>
                    <div class="admin-panel-content">
                        <div style="display: grid; gap: 20px;">
                            <div>
                                <span style="color: #6b7280 !important; font-size: 12px !important; font-weight: 600 !important; text-transform: uppercase; display: block; margin-bottom: 6px;">Email Address</span>
                                <strong style="color: #000000 !important; font-size: 15px !important; font-weight: 600 !important; word-break: break-all;"><?= e($email) ?></strong>
                            </div>
                            <div>
                                <span style="color: #6b7280 !important; font-size: 12px !important; font-weight: 600 !important; text-transform: uppercase; display: block; margin-bottom: 6px;">Contact Number</span>
                                <strong style="color: #000000 !important; font-size: 15px !important; font-weight: 600 !important;"><?= e($contactNumber) ?></strong>
                            </div>
                            <div>
                                <span style="color: #6b7280 !important; font-size: 12px !important; font-weight: 600 !important; text-transform: uppercase; display: block; margin-bottom: 6px;">Address</span>
                                <strong style="color: #000000 !important; font-size: 15px !important; font-weight: 600 !important; line-height: 1.6;"><?= e($address) ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
