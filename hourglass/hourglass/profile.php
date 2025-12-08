<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/hydration_functions.php';

// Require login
if (!isset($_SESSION['user_id'])) {
	header('Location: login.php');
	exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'User';

// mark active page for navigation
$activePage = 'profile';

$success = '';
$errors = [];

// Fetch user
$stmt = $mysqli->prepare('SELECT id, name, email, goal FROM users WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
$stmt->close();

// Get badges and points
$user_points = get_user_points($mysqli, $user_id);
$earned_badges = get_user_badges($mysqli, $user_id);
$daily_goal = floatval($user['goal'] ?? 3.0);
$current_streak = compute_consecutive_goal_days($mysqli, $user_id, $daily_goal, 30);
$today_total = get_today_total($mysqli, $user_id);

// Note: profile update and password change are handled on `account.php`

?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width,initial-scale=1" />
	<title>Hourglass | Profile</title>
	<link rel="stylesheet" href="assets/css/styles.css" />
	<style>
		body { font-family: Inter, system-ui, sans-serif; background:#f2f4f7; margin:0 }
		.mobile-wrapper{ max-width:var(--hg-wrapper-max, 440px); width:100%; margin:0 auto; background:#fff; min-height:100vh; box-shadow:0 0 30px rgba(0,0,0,0.06); display:flex; flex-direction:column }
		.status-bar { display:flex; justify-content:space-between; align-items:center; padding:0.75rem 1.2rem; font-size:0.8rem; font-weight:600; background:#f8fafb; border-bottom:1px solid #f0f2f5 }
		.status-bar-left { color:#0b1c2c }
		.status-bar-right { display:flex; gap:0.5rem }
		.page-header { display:flex; justify-content:space-between; align-items:center; padding:1rem 1.2rem; background:#f8fafb; border-bottom:1px solid #f0f2f5 }
		.header-title { font-size:0.95rem; font-weight:600; color:#0b1c2c; margin:0 }
		.header-icon { width:32px; height:32px; border-radius:8px; background:linear-gradient(135deg,#4cc1f2,#1b62a1); display:flex; align-items:center; justify-content:center; color:white; font-size:0.95rem }
		.container { padding:1rem }
		.card { background:#fff; border-radius:12px; padding:16px; box-shadow:0 12px 30px rgba(2,6,23,0.06) }
		.field { margin-bottom:12px }
		.field label { display:block; font-weight:700; margin-bottom:6px }
		.field input { width:100%; padding:10px; border:1px solid #e6eef7; border-radius:8px }
		.row { display:flex; gap:12px }
		.small { max-width:160px }
		.btn { padding:10px 14px; border-radius:10px; border:none; background:linear-gradient(135deg,#4cc1f2,#1b62a1); color:#fff; font-weight:700 }
		.btn-secondary { background:#fff; border:1px solid #e6eef7; color:#0b1c2c }
		.alert { padding:10px 12px; border-radius:8px; margin-bottom:12px }
		.alert-success { background:#ecfdf5; color:#065f46 }
		.alert-error { background:#fff1f2; color:#9f1239 }
		/* Navigator styles are provided centrally in assets/css/styles.css */

		/* Profile specific styles */
		.profile-card { background: linear-gradient(180deg,#eaf6fb,#f3fcff); border-radius:12px; padding:22px 16px; display:flex; flex-direction:column; align-items:center }
		.avatar-wrap { width:96px; height:96px; border-radius:999px; background:#fdeff2; display:flex; align-items:center; justify-content:center; margin-bottom:10px }
		.avatar { width:72px; height:72px; border-radius:999px; background:#fff; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:28px; color:#0b1c2c }
		.profile-name { font-weight:800; font-size:18px; margin-top:6px; color:#0b1c2c }
		.edit-pencil { border:none; background:transparent; margin-left:8px; cursor:pointer; color:#6b7a90 }
		.settings-card { background:#fff; border-radius:12px; padding:6px; box-shadow:0 12px 30px rgba(2,6,23,0.04); margin-top:6px }
		.setting-row { display:flex; justify-content:space-between; align-items:center; padding:14px; border-bottom:1px solid #eef2f6; text-decoration:none; color:inherit }
		.setting-row:last-child { border-bottom:0 }
		.setting-left { display:flex; gap:12px; align-items:center }
		.setting-icon { width:36px; height:36px; display:inline-flex; align-items:center; justify-content:center; background:rgba(14,76,122,0.04); border-radius:8px }
		.setting-right { display:flex; align-items:center; gap:8px; color:#6b7a90 }
		.chev { font-size:20px; color:#c4d3df }
		.badge { background:#eef9ff; color:#176fb3; padding:6px 10px; border-radius:999px; font-weight:700; font-size:12px }
		.logout-btn { display:block; width:100%; text-align:center; padding:12px; border-radius:12px; background:#e85b6b; color:#fff; font-weight:800; text-decoration:none }
		
		/* Badges Section */
		.badges-section { margin-top:16px; background:#fff; border-radius:12px; padding:16px; box-shadow:0 12px 30px rgba(2,6,23,0.04) }
		.badges-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:12px }
		.badges-title { font-weight:700; font-size:16px; color:#0b1c2c }
		.points-badge { background:linear-gradient(135deg,#fbbf24,#f59e0b); color:#fff; padding:6px 12px; border-radius:999px; font-weight:700; font-size:13px }
		.badges-stats { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:14px }
		.stat-box { background:linear-gradient(135deg,rgba(76,193,242,0.1),rgba(27,98,161,0.05)); border:2px solid rgba(76,193,242,0.2); border-radius:10px; padding:12px; text-align:center }
		.stat-label { font-size:11px; color:#6b7a90; font-weight:600; margin-bottom:4px }
		.stat-value { font-size:20px; font-weight:800; color:#1b62a1 }
		.badges-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:10px; margin-bottom:12px }
		.badge-card { border-radius:10px; padding:12px; text-align:center; position:relative }
		.badge-card.earned { background:linear-gradient(135deg,#fbbf24,#f59e0b); color:#fff }
		.badge-card.locked { background:#f5f7fa; border:2px solid #e0e7f1; color:#666 }
		.badge-card.nearly { background:linear-gradient(135deg,rgba(129,188,69,0.1),rgba(129,188,69,0.05)); border:2px solid rgba(129,188,69,0.3); color:#4b5563 }
		.badge-icon { font-size:32px; margin-bottom:6px }
		.badge-title { font-size:12px; font-weight:700; margin-bottom:3px }
		.badge-points { font-size:11px; font-weight:600 }
		.progress-bar-small { width:100%; height:4px; background:rgba(0,0,0,0.1); border-radius:2px; overflow:hidden; margin-top:6px }
		.progress-fill-small { height:100%; background:rgba(255,255,255,0.4); border-radius:2px }
		.view-all-link { display:inline-block; margin-top:10px; color:#4cc1f2; font-weight:700; font-size:13px; text-decoration:none }
	</style>
</head>
<body>
	<div class="mobile-wrapper">
		<div class="status-bar">
			<span class="status-bar-left"><span class="status-time">--:--</span></span>
			<span class="status-bar-right">
				<span class="status-icon">📶</span>
				<span class="status-icon">📡</span>
				<span class="status-icon">🔋</span>
			</span>
		</div>

		<div class="page-header">
			<h1 class="header-title">Profile</h1>
			<div class="header-icon">👤</div>
		</div>

		<div class="container">
			<?php if (!empty($success)): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
			<?php if (!empty($errors)): ?><div class="alert alert-error"><?php foreach ($errors as $e) echo '<div>' . htmlspecialchars($e) . '</div>'; ?></div><?php endif; ?>

			<div class="profile-top" style="margin-bottom:14px">
				<div class="profile-card">
					<div class="avatar-wrap">
						<div class="avatar"><?php echo strtoupper(substr($user['name'] ?? 'U',0,1)); ?></div>
					</div>
					<div class="profile-name"><?php echo htmlspecialchars($user['name'] ?? ''); ?> <button id="editName" class="edit-pencil" aria-label="Edit name">✎</button></div>
				</div>
			</div>

			<div class="settings-card">
				<a href="#" class="setting-row">
					<span class="setting-left"><span class="setting-icon">💧</span><span>Daily Water Goal</span></span>
					<span class="setting-right"> <span class="chev">›</span></span>
				</a>

				<a href="#" class="setting-row">
					<span class="setting-left"><span class="setting-icon">⚖️</span><span>Weight</span></span>
					<span class="setting-right">75 kg <span class="chev">›</span></span>
				</a>

				<a href="#" class="setting-row">
					<span class="setting-left"><span class="setting-icon">📈</span><span>Activity Level</span></span>
					<span class="setting-right">Moderate <span class="chev">›</span></span>
				</a>

				<a href="#" class="setting-row">
					<span class="setting-left"><span class="setting-icon">🔵</span><span>Bottle Connection</span></span>
					<span class="setting-right"><span class="badge">Connected</span> <span class="chev">›</span></span>
				</a>

				<a href="#" class="setting-row">
					<span class="setting-left"><span class="setting-icon">🔔</span><span>Notification Settings</span></span>
					<span class="setting-right"><span class="chev">›</span></span>
				</a>

				<!-- Theme Settings removed -->

				<a href="account.php" class="setting-row">
					<span class="setting-left"><span class="setting-icon">🔒</span><span>Account &amp; Security</span></span>
					<span class="setting-right"><span class="chev">›</span></span>
				</a>
			</div>

			<!-- Badges Section -->
			<div class="badges-section">
				<div class="badges-header">
					<div class="badges-title">🏆 Achievements</div>
					<div class="points-badge">⭐ <?php echo intval($user_points); ?> pts</div>
				</div>
				
				<div class="badges-stats">
					<div class="stat-box">
						<div class="stat-label">Badges Earned</div>
						<div class="stat-value"><?php echo count($earned_badges); ?>/4</div>
					</div>
					<div class="stat-box">
						<div class="stat-label">Current Streak</div>
						<div class="stat-value"><?php echo intval($current_streak); ?></div>
					</div>
				</div>

				<div class="badges-grid">
					<?php
					$badge_icons = [
						'hydration_starter' => '💧',
						'daily_goal_achiever' => '🎯',
						'7day_streak' => '🔥',
						'perfect_month' => '👑'
					];
					
					$all_badges = [
						['key' => 'hydration_starter', 'title' => 'Hydration Starter', 'points' => 10],
						['key' => 'daily_goal_achiever', 'title' => 'Daily Goal', 'points' => 25],
						['key' => '7day_streak', 'title' => '7-Day Streak', 'points' => 75],
						['key' => 'perfect_month', 'title' => 'Perfect Month', 'points' => 300]
					];
					
					$earned_keys = array_map(function($b) { return $b['key']; }, $earned_badges);
					
					foreach ($all_badges as $badge):
						$is_earned = in_array($badge['key'], $earned_keys);
						$is_nearly = false;
						$progress = 0;
						
						if (!$is_earned) {
							switch ($badge['key']) {
								case 'hydration_starter':
									$progress = min(100, ($today_total / 1.0) * 100);
									if ($progress >= 75) $is_nearly = true;
									break;
								case 'daily_goal_achiever':
									$progress = min(100, ($today_total / $daily_goal) * 100);
									if ($progress >= 75) $is_nearly = true;
									break;
								case '7day_streak':
									$progress = min(100, ($current_streak / 7) * 100);
									if ($current_streak >= 5) $is_nearly = true;
									break;
								case 'perfect_month':
									$progress = min(100, ($current_streak / 30) * 100);
									if ($current_streak >= 20) $is_nearly = true;
									break;
							}
						}
						
						$card_class = 'badge-card ' . ($is_earned ? 'earned' : ($is_nearly ? 'nearly' : 'locked'));
					?>
						<div class="<?php echo $card_class; ?>">
							<div class="badge-icon"><?php echo $badge_icons[$badge['key']]; ?></div>
							<div class="badge-title"><?php echo htmlspecialchars($badge['title'], ENT_QUOTES, 'UTF-8'); ?></div>
							<div class="badge-points">+<?php echo $badge['points']; ?> pts</div>
							<?php if (!$is_earned && $progress > 0): ?>
								<div class="progress-bar-small">
									<div class="progress-fill-small" style="width:<?php echo intval($progress); ?>%"></div>
								</div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
				
				<div style="text-align:center">
					<a href="badges.php" class="view-all-link">View All Badges →</a>
				</div>
			</div>

			<div style="margin-top:16px">
				<a href="logout.php" class="logout-btn">Log Out</a>
			</div>


		<!-- Account & Security section removed per request -->
	</div>
</div>

	<nav class="bottom-nav">
		<a href="dashboard.php" class="<?php echo ($activePage === 'dashboard' ? 'nav-item active' : 'nav-item'); ?>">
			<span class="nav-icon">🏠</span>
			<span>Home</span>
		</a>
		<a href="reminder.php" class="<?php echo ($activePage === 'reminder' ? 'nav-item active' : 'nav-item'); ?>">
			<span class="nav-icon">🔔</span>
			<span>Reminders</span>
		</a>
		<a href="location.php" class="<?php echo ($activePage === 'location' ? 'nav-item active' : 'nav-item'); ?>">
			<span class="nav-icon">📍</span>
			<span>Location</span>
		</a>
		<a href="profile.php" class="<?php echo ($activePage === 'profile' ? 'nav-item active' : 'nav-item'); ?>">
			<span class="nav-icon">👤</span>
			<span>Profile</span>
		</a>
	</nav>	<script src="assets/js/script.js"></script>
</body>
</html>
