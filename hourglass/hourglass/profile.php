<?php
require_once __DIR__ . '/config.php';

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
	</nav>

	<script src="assets/js/script.js"></script>
</body>
</html>
