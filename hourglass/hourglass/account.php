<?php
require_once __DIR__ . '/config.php';

// Require login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'User';

$success = '';
$errors = [];

// Fetch user
$stmt = $mysqli->prepare('SELECT id, name, email, goal, password FROM users WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
$stmt->close();

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $goal = trim($_POST['goal'] ?? '');

    if ($name === '') {
        $errors[] = 'Name is required.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }

    if (empty($errors)) {
        $up = $mysqli->prepare('UPDATE users SET name = ?, email = ?, goal = ? WHERE id = ?');
        $up->bind_param('sssi', $name, $email, $goal, $user_id);
        if ($up->execute()) {
            $success = 'Profile updated successfully.';
            $_SESSION['user_name'] = $name;
            // refresh local copy
            $user['name'] = $name;
            $user['email'] = $email;
            $user['goal'] = $goal;
        } else {
            $errors[] = 'Failed to update profile. Please try again.';
        }
        $up->close();
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    $old = $_POST['old_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($old === '' || $new === '' || $confirm === '') {
        $errors[] = 'Please fill all password fields.';
    } elseif ($new !== $confirm) {
        $errors[] = 'New password and confirmation do not match.';
    } elseif (!password_verify($old, $user['password'])) {
        $errors[] = 'Current password is incorrect.';
    } else {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $up = $mysqli->prepare('UPDATE users SET password = ? WHERE id = ?');
        $up->bind_param('si', $hash, $user_id);
        if ($up->execute()) {
            $success = 'Password changed successfully.';
        } else {
            $errors[] = 'Failed to change password. Please try again.';
        }
        $up->close();
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Account Settings</title>
    <link rel="stylesheet" href="assets/css/styles.css" />
    <style>
        body { font-family: Inter, system-ui, sans-serif; background:#f2f4f7; margin:0 }
        .mobile-wrapper{ max-width:var(--hg-wrapper-max, 440px); width:100%; margin:0 auto; background:#fff; min-height:100vh; box-shadow:0 0 30px rgba(0,0,0,0.06); display:flex; flex-direction:column }
        .status-bar { display:flex; justify-content:space-between; align-items:center; padding:0.75rem 1.2rem; font-size:0.8rem; font-weight:600; background:#f8fafb; border-bottom:1px solid #f0f2f5 }
        .page-header { display:flex; justify-content:space-between; align-items:center; padding:1rem 1.2rem; background:#f8fafb; border-bottom:1px solid #f0f2f5 }
        .header-title { font-size:0.95rem; font-weight:600; color:#0b1c2c; margin:0 }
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

        /* (back button removed) */

        /* bottom-nav and nav-item styles are centralized in assets/css/styles.css */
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
            <h1 class="header-title" style="margin:0">Account &amp; Security</h1>
        </div>

        <div class="container">
            <?php if (!empty($success)): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
            <?php if (!empty($errors)): ?><div class="alert alert-error"><?php foreach ($errors as $e) echo '<div>' . htmlspecialchars($e) . '</div>'; ?></div><?php endif; ?>

            <div class="card" style="margin-bottom:14px">
                <h3 style="margin-top:0">Edit Profile</h3>
                <form method="post">
                    <input type="hidden" name="action" value="update_profile" />
                    <div class="field">
                        <label for="name">Name</label>
                        <input id="name" name="name" value="<?php echo htmlspecialchars($user['name'] ?? ''); ?>" />
                    </div>
                    <div class="field">
                        <label for="email">Email</label>
                        <input id="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" />
                    </div>
                    <div class="field">
                        <label for="goal">Daily Water Goal (ml)</label>
                        <input id="goal" name="goal" value="<?php echo htmlspecialchars($user['goal'] ?? ''); ?>" />
                    </div>
                    <div style="display:flex;gap:8px">
                        <button class="btn" type="submit">Save</button>
                        <a href="profile.php" class="btn-secondary" style="display:inline-flex;align-items:center;justify-content:center;padding:10px 14px;border-radius:10px;text-decoration:none">Cancel</a>
                    </div>
                </form>
            </div>

            <div class="card">
                <h3 style="margin-top:0">Change Password</h3>
                <form method="post">
                    <input type="hidden" name="action" value="change_password" />
                    <div class="field">
                        <label for="old_password">Current Password</label>
                        <input id="old_password" name="old_password" type="password" />
                    </div>
                    <div class="field">
                        <label for="new_password">New Password</label>
                        <input id="new_password" name="new_password" type="password" />
                    </div>
                    <div class="field">
                        <label for="confirm_password">Confirm New Password</label>
                        <input id="confirm_password" name="confirm_password" type="password" />
                    </div>
                    <div style="display:flex;gap:8px">
                        <button class="btn" type="submit">Change Password</button>
                        <a href="profile.php" class="btn-secondary" style="display:inline-flex;align-items:center;justify-content:center;padding:10px 14px;border-radius:10px;text-decoration:none">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

	<nav class="bottom-nav">
		<a href="dashboard.php" class="nav-item">
			<span class="nav-icon">🏠</span>
			<span>Home</span>
		</a>
		<a href="reminder.php" class="nav-item">
			<span class="nav-icon">🔔</span>
			<span>Reminders</span>
		</a>
		<a href="location.php" class="nav-item">
			<span class="nav-icon">📍</span>
			<span>Location</span>
		</a>
		<a href="profile.php" class="nav-item active">
			<span class="nav-icon">👤</span>
			<span>Profile</span>
		</a>
	</nav>
    <script src="assets/js/script.js"></script>
</body>
</html>
