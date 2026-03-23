<?php
require_once __DIR__ . '/../functions.php';
require_user_role();

$user = current_user();
$pdo = db();
$currentPage = 'gym_tips';

function ut_table_exists(PDO $pdo, string $table): bool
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

// Get search and filter parameters
$q = trim((string) ($_GET['q'] ?? ''));
$filterCategory = trim((string) ($_GET['category'] ?? ''));
$filterGoal = trim((string) ($_GET['goal'] ?? ''));

$where = ['gt.status = :status'];
$params = [':status' => 'published'];

if ($q !== '') {
    $where[] = "(gt.title LIKE :q OR gt.category LIKE :q OR gt.target_goal LIKE :q OR gt.summary LIKE :q OR gt.content LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

if ($filterCategory !== '') {
    $where[] = "gt.category LIKE :category";
    $params[':category'] = '%' . $filterCategory . '%';
}

if ($filterGoal !== '') {
    $where[] = "gt.target_goal LIKE :goal";
    $params[':goal'] = '%' . $filterGoal . '%';
}

$whereSql = 'WHERE ' . implode(' AND ', $where);

$tips = [];
$categories = [];
$goals = [];

if (ut_table_exists($pdo, 'gym_tips')) {
    // Get published tips
    $sql = "
        SELECT gt.*
        FROM gym_tips gt
        {$whereSql}
        ORDER BY gt.created_at DESC, gt.id DESC
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tips = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get unique categories and goals for filters
    $stmt = $pdo->query("
        SELECT DISTINCT category 
        FROM gym_tips 
        WHERE status = 'published' AND category IS NOT NULL AND category != '' 
        ORDER BY category
    ");
    $categories = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $stmt = $pdo->query("
        SELECT DISTINCT target_goal 
        FROM gym_tips 
        WHERE status = 'published' AND target_goal IS NOT NULL AND target_goal != '' 
        ORDER BY target_goal
    ");
    $goals = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

$displayName = $user['full_name'] ?? $user['username'] ?? 'User';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gym Tips | <?= e(APP_NAME) ?></title>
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
                    <span class="eyebrow">Fitness Resources</span>
                    <h1>Gym Tips & Advice</h1>
                    <p>Expert fitness tips to help you reach your goals</p>
                </div>
            </section>

            <!-- Filters -->
            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>Filter Tips</h2>
                </div>
                <form method="GET" style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                    <div>
                        <label style="display: block; margin-bottom: 8px; font-size: 13px; font-weight: 600; text-transform: uppercase; color: #9db0c3;">Search Tips</label>
                        <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Search for tips, keywords..." style="width: 100%; padding: 12px 16px; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 12px; background: rgba(255, 255, 255, 0.05); color: #ffffff;">
                    </div>

                    <div>
                        <label style="display: block; margin-bottom: 8px; font-size: 13px; font-weight: 600; text-transform: uppercase; color: #9db0c3;">Category</label>
                        <select id="category" name="category" style="width: 100%; padding: 12px 16px; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 12px; background: rgba(255, 255, 255, 0.05); color: #ffffff;">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= e($category) ?>" <?= $filterCategory === $category ? 'selected' : '' ?>>
                                    <?= e($category) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label style="display: block; margin-bottom: 8px; font-size: 13px; font-weight: 600; text-transform: uppercase; color: #9db0c3;">Goal</label>
                        <select id="goal" name="goal" style="width: 100%; padding: 12px 16px; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 12px; background: rgba(255, 255, 255, 0.05); color: #ffffff;">
                            <option value="">All Goals</option>
                            <?php foreach ($goals as $goal): ?>
                                <option value="<?= e($goal) ?>" <?= $filterGoal === $goal ? 'selected' : '' ?>>
                                    <?= e($goal) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>

                <div style="display: flex; gap: 12px;">
                    <button type="submit" class="btn btn-primary" style="padding: 12px 24px;">Apply Filters</button>
                    <a href="gym_tips.php" class="btn btn-secondary" style="padding: 12px 24px;">Reset</a>
                </div>
            </section>

            <!-- Tips Grid -->
            <?php if (!$tips): ?>
                <div class="empty-state" style="text-align: center; padding: 80px 20px; color: #9db0c3;">
                    <div style="font-size: 64px; margin-bottom: 20px; opacity: 0.5;">📝</div>
                    <h3 style="font-size: 24px; color: #ffffff; margin: 0 0 12px 0;">No gym tips found</h3>
                    <p style="font-size: 16px; margin: 0;">
                        <?php if ($q || $filterCategory || $filterGoal): ?>
                            Try adjusting your search filters to find more tips.
                        <?php else: ?>
                            Check back later for new fitness tips from our trainers!
                        <?php endif; ?>
                    </p>
                    <?php if ($q || $filterCategory || $filterGoal): ?>
                        <div style="margin-top: 20px;">
                            <a href="gym_tips.php" class="btn btn-primary">View All Tips</a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <section style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 25px; margin-bottom: 30px;">
                    <?php foreach ($tips as $tip): ?>
                        <div class="admin-panel">
                            <h3 style="color: #ffffff; margin: 0 0 12px 0; font-size: 1.1em; font-weight: 700;"><?= e($tip['title']) ?></h3>

                            <div style="display: flex; gap: 12px; margin-bottom: 15px;">
                                <?php if ($tip['category']): ?>
                                    <span class="badge" style="background: rgba(59, 130, 246, 0.2); color: #3b82f6; padding: 4px 12px; border-radius: 20px; font-size: 11px; font-weight: 600; text-transform: uppercase;"><?= e($tip['category']) ?></span>
                                <?php endif; ?>
                                <?php if ($tip['target_goal']): ?>
                                    <span class="badge" style="background: rgba(16, 185, 129, 0.2); color: #10b981; padding: 4px 12px; border-radius: 20px; font-size: 11px; font-weight: 600; text-transform: uppercase;"><?= e($tip['target_goal']) ?></span>
                                <?php endif; ?>
                            </div>

                            <?php if ($tip['summary']): ?>
                                <div style="color: #9db0c3; font-size: 14px; line-height: 1.6; margin-bottom: 15px;">
                                    <?= e($tip['summary']) ?>
                                </div>
                            <?php endif; ?>

                            <div id="content-<?= $tip['id'] ?>">
                                <?php 
                                $content = (string) $tip['content'];
                                $isLong = strlen($content) > 300;
                                if ($isLong) {
                                    echo e(mb_strimwidth($content, 0, 300, '...'));
                                } else {
                                    echo e($content);
                                }
                                ?>
                            </div>

                            <?php if ($isLong): ?>
                                <div style="display: none;" id="full-content-<?= $tip['id'] ?>">
                                    <?= e($content) ?>
                                </div>
                            <?php endif; ?>

                            <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 15px; border-top: 1px solid rgba(255, 255, 255, 0.1); margin-top: 15px;">
                                <span style="color: #9db0c3; font-size: 12px;">
                                    <?= e(date('M d, Y', strtotime((string) $tip['created_at']))) ?>
                                </span>
                                <?php if ($isLong): ?>
                                    <button class="btn btn-secondary" style="padding: 8px 16px; font-size: 12px;" onclick="toggleTip(<?= $tip['id'] ?>)" id="btn-<?= $tip['id'] ?>">
                                        Read More
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </main>
    </div>

    <script>
        function toggleTip(tipId) {
            const content = document.getElementById('content-' + tipId);
            const fullContent = document.getElementById('full-content-' + tipId);
            const btn = document.getElementById('btn-' + tipId);
            
            if (content.style.display === 'none') {
                // Show summary
                content.style.display = 'block';
                fullContent.style.display = 'none';
                btn.textContent = 'Read More';
            } else {
                // Show full content
                content.style.display = 'none';
                fullContent.style.display = 'block';
                btn.textContent = 'Read Less';
            }
        }
    </script>
</body>

</html>





