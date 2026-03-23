<?php
$user = $user ?? current_user();
$currentPage = $currentPage ?? '';

$displayName = $user['full_name'] ?? $user['username'] ?? 'User';
$email = $user['email'] ?? 'No email';
?>
<aside class="dashboard-sidebar">
    <div class="admin-sidebar-header">
        <div class="admin-logo">
            <div>
                <h2>GymFitness</h2>
                <p>Member Portal</p>
            </div>
        </div>
    </div>

    <nav class="admin-sidebar-nav">
        <div class="admin-nav-section">
            <div class="admin-nav-label">MAIN</div>
            <div class="admin-nav-menu">
                <a href="user_dashboard.php" class="admin-nav-item <?= $currentPage === 'dashboard' ? 'active' : '' ?>">
                    🏠 Dashboard
                </a>
            </div>
        </div>

        <div class="admin-nav-section">
            <div class="admin-nav-label">MEMBERSHIP</div>
            <div class="admin-nav-menu">
                <a href="membership.php" class="admin-nav-item <?= $currentPage === 'membership' ? 'active' : '' ?>">
                    💳 My Membership
                </a>
                <a href="payments.php" class="admin-nav-item <?= $currentPage === 'payments' ? 'active' : '' ?>">
                    💰 Payments
                </a>
                <a href="user_information.php" class="admin-nav-item <?= $currentPage === 'user_information' ? 'active' : '' ?>">
                    👤 Profile
                </a>
            </div>
        </div>

        <div class="admin-nav-section">
            <div class="admin-nav-label">FITNESS</div>
            <div class="admin-nav-menu">
                <a href="workout_plans.php" class="admin-nav-item <?= $currentPage === 'workout_plans' ? 'active' : '' ?>">
                    💪 Workout Plans
                </a>
                <a href="class_schedule.php" class="admin-nav-item <?= $currentPage === 'class_schedule' ? 'active' : '' ?>">
                    📅 Class Schedule
                </a>
                <a href="progress.php" class="admin-nav-item <?= $currentPage === 'progress' ? 'active' : '' ?>">
                    📈 Progress
                </a>
                <a href="gym_tips.php" class="admin-nav-item <?= $currentPage === 'gym_tips' ? 'active' : '' ?>">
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
    window.location.href = '../logout.php';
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


