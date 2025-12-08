<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/hydration_functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'User';

// Get user's goal
$stmt = $mysqli->prepare('SELECT goal FROM users WHERE id = ?');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$daily_goal = floatval($user['goal'] ?? 3.0);
$stmt->close();

// Get all badges
$all_badges = [];
$stmt = $mysqli->prepare('SELECT id, `key`, title, description, points FROM badges ORDER BY points ASC');
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $all_badges[] = $row;
    }
    $stmt->close();
}

// Get earned badges
$earned_badges = get_user_badges($mysqli, $user_id);
$earned_badge_keys = array_map(function($b) { return $b['key']; }, $earned_badges);

// Calculate streak and progress for locked badges
$current_streak = compute_consecutive_goal_days($mysqli, $user_id, $daily_goal, 30);
$today_total = get_today_total($mysqli, $user_id);

// Get total points
$user_points = get_user_points($mysqli, $user_id);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Badges - Hourglass</title>
    <link rel="stylesheet" href="assets/css/styles.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: linear-gradient(135deg, #ecf1f8 0%, #e8f0f7 100%);
            min-height: 100vh;
            padding-bottom: 2rem;
        }

        .mobile-wrapper {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            min-height: 100vh;
            box-shadow: 0 0 30px rgba(0,0,0,0.06);
            display: flex;
            flex-direction: column;
        }

        .status-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 1.2rem;
            font-size: 0.8rem;
            font-weight: 600;
            background: #f8fafb;
            border-bottom: 1px solid #f0f2f5;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.2rem;
            background: linear-gradient(135deg, #4cc1f2, #1b62a1);
            color: white;
        }

        .header-title {
            font-size: 1.2rem;
            font-weight: 700;
        }

        .points-display {
            background: rgba(255,255,255,0.2);
            padding: 0.6rem 1rem;
            border-radius: 10px;
            font-size: 0.9rem;
            font-weight: 700;
        }

        .container {
            flex: 1;
            padding: 1.2rem;
        }

        .stats-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: linear-gradient(135deg, rgba(76,193,242,0.1), rgba(27,98,161,0.05));
            border: 2px solid rgba(76,193,242,0.2);
            border-radius: 12px;
            padding: 1rem;
            text-align: center;
        }

        .stat-label {
            font-size: 0.8rem;
            color: #666;
            font-weight: 600;
            margin-bottom: 0.4rem;
        }

        .stat-value {
            font-size: 1.6rem;
            font-weight: 800;
            color: #1b62a1;
        }

        .badges-section {
            margin-bottom: 1rem;
        }

        .section-title {
            font-size: 0.95rem;
            font-weight: 700;
            color: #0b1c2c;
            margin-bottom: 1rem;
            padding-bottom: 0.8rem;
            border-bottom: 2px solid #e0e7f1;
        }

        .badges-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .badge-card {
            border-radius: 12px;
            padding: 1.2rem;
            text-align: center;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .badge-card.earned {
            background: linear-gradient(135deg, #fbbf24, #f59e0b);
            color: white;
            box-shadow: 0 8px 24px rgba(245, 158, 11, 0.3);
        }

        .badge-card.earned:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 32px rgba(245, 158, 11, 0.4);
        }

        .badge-card.locked {
            background: #f5f7fa;
            border: 2px solid #e0e7f1;
            color: #666;
        }

        .badge-card.nearly {
            background: linear-gradient(135deg, rgba(129, 188, 69, 0.1), rgba(129, 188, 69, 0.05));
            border: 2px solid rgba(129, 188, 69, 0.3);
            color: #4b5563;
        }

        .badge-icon {
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
        }

        .badge-title {
            font-size: 0.95rem;
            font-weight: 700;
            margin-bottom: 0.3rem;
        }

        .badge-description {
            font-size: 0.8rem;
            opacity: 0.9;
            margin-bottom: 0.6rem;
            line-height: 1.3;
        }

        .badge-points {
            font-size: 0.9rem;
            font-weight: 700;
        }

        .progress-indicator {
            font-size: 0.75rem;
            margin-top: 0.6rem;
            opacity: 0.85;
        }

        .progress-bar-small {
            width: 100%;
            height: 6px;
            background: rgba(0,0,0,0.1);
            border-radius: 3px;
            overflow: hidden;
            margin-top: 0.4rem;
        }

        .progress-fill-small {
            height: 100%;
            background: rgba(255,255,255,0.4);
            border-radius: 3px;
            transition: width 0.3s ease;
        }

        .earned-badge {
            display: flex;
            align-items: center;
            gap: 1rem;
            background: linear-gradient(135deg, #fbbf24, #f59e0b);
            color: white;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 0.8rem;
        }

        .earned-badge-icon {
            font-size: 2rem;
        }

        .earned-badge-content {
            flex: 1;
        }

        .earned-badge-title {
            font-weight: 700;
            font-size: 0.95rem;
        }

        .earned-badge-date {
            font-size: 0.8rem;
            opacity: 0.9;
        }

        .nav-bar {
            display: flex;
            border-top: 1px solid #e0e7f1;
            background: white;
            position: relative;
            margin-top: auto;
        }

        .nav-item {
            flex: 1;
            padding: 0.8rem;
            text-align: center;
            text-decoration: none;
            color: #666;
            font-size: 0.8rem;
            font-weight: 600;
            transition: all 0.2s ease;
            border-top: 3px solid transparent;
        }

        .nav-item.active {
            color: #4cc1f2;
            border-top-color: #4cc1f2;
        }

        .empty-state {
            text-align: center;
            padding: 2rem;
            color: #999;
        }

        .empty-state-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
        }

        @media (max-width: 600px) {
            .page-header {
                flex-direction: column;
                gap: 0.8rem;
            }

            .header-title {
                font-size: 1rem;
            }
        }
    </style>
</head>
<body>
    <div class="mobile-wrapper">
        <div class="status-bar">
            <div class="status-bar-left">9:41</div>
            <div class="status-bar-right">📶 🔋</div>
        </div>

        <div class="page-header">
            <div>
                <div class="header-title">🏆 Achievements</div>
            </div>
            <div class="points-display">⭐ <?php echo intval($user_points); ?> Points</div>
        </div>

        <div class="container">
            <!-- Stats Section -->
            <div class="stats-section">
                <div class="stat-card">
                    <div class="stat-label">Badges Earned</div>
                    <div class="stat-value"><?php echo count($earned_badges); ?>/4</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Current Streak</div>
                    <div class="stat-value"><?php echo intval($current_streak); ?></div>
                </div>
            </div>

            <!-- Earned Badges -->
            <?php if (!empty($earned_badges)): ?>
                <div class="badges-section">
                    <div class="section-title">✨ Earned Badges</div>
                    <?php foreach ($earned_badges as $badge): ?>
                        <div class="earned-badge">
                            <div class="earned-badge-icon">⭐</div>
                            <div class="earned-badge-content">
                                <div class="earned-badge-title"><?php echo htmlspecialchars($badge['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="earned-badge-date">Earned on <?php echo date('M d, Y', strtotime($badge['awarded_at'])); ?></div>
                            </div>
                            <div style="font-size: 0.9rem; font-weight: 700;">+<?php echo intval($badge['points']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- All Badges Grid -->
            <div class="badges-section">
                <div class="section-title">🎯 All Badges</div>
                <div class="badges-grid">
                    <?php 
                    $badge_icons = [
                        'hydration_starter' => '💧',
                        'daily_goal_achiever' => '🎯',
                        '7day_streak' => '🔥',
                        'perfect_month' => '👑'
                    ];

                    foreach ($all_badges as $badge): 
                        $is_earned = in_array($badge['key'], $earned_badge_keys);
                        $is_nearly = false;
                        $progress = 0;
                        $progress_text = '';

                        // Calculate progress for locked badges
                        if (!$is_earned) {
                            switch ($badge['key']) {
                                case 'hydration_starter':
                                    $progress = min(100, ($today_total / 1.0) * 100);
                                    $progress_text = number_format($today_total, 2) . 'L / 1.0L';
                                    if ($progress >= 75) $is_nearly = true;
                                    break;
                                case 'daily_goal_achiever':
                                    $progress = min(100, ($today_total / $daily_goal) * 100);
                                    $progress_text = number_format($today_total, 2) . 'L / ' . number_format($daily_goal, 1) . 'L';
                                    if ($progress >= 75) $is_nearly = true;
                                    break;
                                case '7day_streak':
                                    $progress = min(100, ($current_streak / 7) * 100);
                                    $progress_text = $current_streak . ' / 7 days';
                                    if ($current_streak >= 5) $is_nearly = true;
                                    break;
                                case 'perfect_month':
                                    $progress = min(100, ($current_streak / 30) * 100);
                                    $progress_text = $current_streak . ' / 30 days';
                                    if ($current_streak >= 20) $is_nearly = true;
                                    break;
                            }
                        }
                        
                        $card_class = 'badge-card ' . ($is_earned ? 'earned' : ($is_nearly ? 'nearly' : 'locked'));
                    ?>
                        <div class="<?php echo $card_class; ?>">
                            <div class="badge-icon"><?php echo isset($badge_icons[$badge['key']]) ? $badge_icons[$badge['key']] : '🎖️'; ?></div>
                            <div class="badge-title"><?php echo htmlspecialchars($badge['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="badge-description"><?php echo htmlspecialchars($badge['description'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="badge-points">+<?php echo intval($badge['points']); ?> pts</div>

                            <?php if (!$is_earned && $progress > 0): ?>
                                <div class="progress-indicator"><?php echo $progress_text; ?></div>
                                <div class="progress-bar-small">
                                    <div class="progress-fill-small" style="width: <?php echo intval($progress); ?>%"></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Info Section -->
            <div style="background: rgba(76,193,242,0.08); border-radius: 12px; padding: 1rem; border-left: 4px solid #4cc1f2; margin-top: 1.5rem;">
                <div style="font-weight: 700; color: #0b1c2c; margin-bottom: 0.5rem;">💡 How to Earn Badges</div>
                <ul style="list-style: none; padding: 0; margin: 0; font-size: 0.85rem; color: #666;">
                    <li style="margin-bottom: 0.4rem;">💧 <strong>Hydration Starter:</strong> Log 1L of water in a day</li>
                    <li style="margin-bottom: 0.4rem;">🎯 <strong>Daily Goal Achiever:</strong> Reach your daily hydration goal</li>
                    <li style="margin-bottom: 0.4rem;">🔥 <strong>7-Day Streak:</strong> Meet your goal 7 days in a row</li>
                    <li>👑 <strong>Perfect Month:</strong> Meet your goal 30 days in a row</li>
                </ul>
            </div>
        </div>

        <div style="padding: 1.5rem; text-align: center; border-top: 1px solid #e5e7eb;">
            <a href="dashboard.php" style="display: inline-block; background: linear-gradient(135deg, #4cc1f2, #3fa9d8); color: white; padding: 0.875rem 2rem; border-radius: 12px; text-decoration: none; font-weight: 600; font-size: 1rem; box-shadow: 0 4px 12px rgba(76, 193, 242, 0.3); transition: all 0.2s;">
                ← Back to Dashboard
            </a>
        </div>
    </div>
</body>
</html>
