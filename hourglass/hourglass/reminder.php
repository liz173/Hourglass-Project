<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/hydration_functions.php';
require_once __DIR__ . '/hydration_functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'User';

// fetch points for header
$user_points = get_user_points($mysqli, $user_id);

// fetch points for header
$user_points = get_user_points($mysqli, $user_id);

// mark active page for navigation
$activePage = 'reminder';

// Handle reminder toggle (enable/disable)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_reminder'])) {
    $reminder_id = intval($_POST['reminder_id'] ?? 0);
    $new_status = ($_POST['status'] ?? '0') === '1' ? 1 : 0;
    if ($reminder_id > 0) {
        $ustmt = $mysqli->prepare('UPDATE reminders SET status = ? WHERE id = ? AND user_id = ?');
        if ($ustmt) {
            $ustmt->bind_param('iii', $new_status, $reminder_id, $user_id);
            $ustmt->execute();
            $ustmt->close();
        }
    }
    
}

// Handle reminder deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_reminder'])) {
    $reminder_id = intval($_POST['reminder_id'] ?? 0);
    if ($reminder_id > 0) {
        $dstmt = $mysqli->prepare('DELETE FROM reminders WHERE id = ? AND user_id = ?');
        if ($dstmt) {
            $dstmt->bind_param('ii', $reminder_id, $user_id);
            $dstmt->execute();
            $dstmt->close();
            // Redirect to avoid form resubmission
            header('Location: reminder.php');
            exit;
        }
    }
}

// Handle bulk reminder deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_selected'])) {
    $ids = $_POST['delete_selected'];
    if (is_array($ids) && !empty($ids)) {
        // Sanitize IDs
        $ids = array_map('intval', $ids);
        $ids = array_filter($ids, fn($id) => $id > 0);
        
        if (!empty($ids)) {
            // Build placeholders for prepared statement
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $types = str_repeat('i', count($ids));
            
            $dstmt = $mysqli->prepare("DELETE FROM reminders WHERE id IN ($placeholders) AND user_id = ?");
            if ($dstmt) {
                // Bind IDs and user_id
                $bind_params = array_merge($ids, [$user_id]);
                array_unshift($bind_params, $types . 'i');
                call_user_func_array([$dstmt, 'bind_param'], $bind_params);
                $dstmt->execute();
                $dstmt->close();
            }
        }
    }
    // Redirect to avoid form resubmission
    header('Location: reminder.php');
    exit;
}

// Handle reminder creation
$reminder_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_reminder'])) {
    $time = $_POST['reminder_time'] ?? '';
    $label = trim($_POST['reminder_label'] ?? 'Hydration Reminder');
    $edit_id = intval($_POST['edit_id'] ?? 0);
    
    if (empty($time)) {
        $reminder_error = 'Please select a time.';
    } elseif (!preg_match('/^\d{2}:\d{2}$/', $time)) {
        $reminder_error = 'Invalid time format.';
    } else {
        if ($edit_id > 0) {
            // Update existing reminder
            $ustmt = $mysqli->prepare('UPDATE reminders SET time = ?, label = ? WHERE id = ? AND user_id = ?');
            if ($ustmt) {
                $ustmt->bind_param('ssii', $time, $label, $edit_id, $user_id);
                if ($ustmt->execute()) {
                    $reminder_error = 'success';
                } else {
                    $reminder_error = 'Could not update reminder. Please try again.';
                }
                $ustmt->close();
            } else {
                $reminder_error = 'Database error. Please try again.';
            }
        } else {
            // Insert new reminder
            $stmt = $mysqli->prepare('INSERT INTO reminders (user_id, time, label, status) VALUES (?, ?, ?, 1)');
            if ($stmt) {
                $stmt->bind_param('iss', $user_id, $time, $label);
                if ($stmt->execute()) {
                    $reminder_error = 'success';
                } else {
                    $reminder_error = 'Could not set reminder. Please try again.';
                }
                $stmt->close();
            } else {
                $reminder_error = 'Database error. Please try again.';
            }
        }
    }
}

// Fetch all user reminders
$reminders = [];
$stmt = $mysqli->prepare('SELECT id, time, label, status FROM reminders WHERE user_id = ? ORDER BY time ASC');
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $reminders[] = $row;
    }
    $stmt->close();
}
$reminder_count = count(array_filter($reminders, fn($r) => $r['status'] == 1));

// If editing, load reminder to prefill the form
$edit_id = intval($_GET['edit'] ?? 0);
$edit_time = '';
$edit_label = 'Hydration Reminder';
if ($edit_id > 0) {
    $est = $mysqli->prepare('SELECT id, time, label FROM reminders WHERE id = ? AND user_id = ? LIMIT 1');
    if ($est) {
        $est->bind_param('ii', $edit_id, $user_id);
        $est->execute();
        $er = $est->get_result();
        if ($er && $row = $er->fetch_assoc()) {
            $edit_time = $row['time'];
            $edit_label = $row['label'];
        }
        $est->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Hourglass | Reminders</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="assets/css/styles.css" />
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            background: #f8fafb;
            font-family: 'Inter', -apple-system, system-ui, sans-serif;
        }

        .mobile-wrapper {
            max-width: var(--hg-wrapper-max, 440px);
            width: 100%;
            margin: 0 auto;
            background: #fff;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            position: relative;
            box-shadow: 0 0 30px rgba(0, 0, 0, 0.1);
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

        .status-bar-left { color: #0b1c2c; }
        .status-bar-right { display: flex; gap: 0.5rem; }
        .status-icon { width: 14px; height: 14px; display: inline-block; }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 1.2rem;
            background: #f8fafb;
            border-bottom: 1px solid #f0f2f5;
        }

        .header-title {
            font-size: 0.95rem;
            font-weight: 600;
            color: #0b1c2c;
            margin: 0;
        }

        .header-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: linear-gradient(135deg, #4cc1f2, #1b62a1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.9rem;
        }

        .page-content {
            flex: 1;
            overflow-y: auto;
            padding-bottom: 16px;
        }

        .page-content::-webkit-scrollbar {
            width: 6px;
        }

        .page-content::-webkit-scrollbar-track {
            background: transparent;
        }

        .page-content::-webkit-scrollbar-thumb {
            background: #ddd;
            border-radius: 3px;
        }

        .page-section {
            padding: 1.5rem 1.2rem;
        }

        /* Bottle monitor card styles (compact) */
        #bottleMonitor { padding:0.85rem; border-radius:12px; background: linear-gradient(180deg,#fbfdff,#f6fbff); box-shadow:0 6px 18px rgba(11,28,44,0.04); border:1px solid #eef6fb; margin-bottom:0.9rem }
        #bottleMonitor h3 { margin:0 0 0.5rem 0; font-size:0.95rem }
        .bottle-main { display:flex; gap:0.75rem; align-items:center }
        .bottle-info { display:flex; flex-direction:column; min-width:0 }
        .bottle-level { font-weight:800; font-size:1.35rem }
        .bottle-progress { width:140px; height:10px; background:#eef6fb; border-radius:8px; overflow:hidden; margin-top:6px }
        .bottle-fill { height:100%; width:0%; background:linear-gradient(90deg,#34d399,#10b981); transition:width 600ms ease, background 300ms }
        .bottle-fill.warn { background:linear-gradient(90deg,#fb923c,#f97316) }
        .bottle-fill.alert { background:linear-gradient(90deg,#f87171,#ef4444) }
        .bottle-controls { margin-left:auto; display:flex; flex-direction:column; gap:0.4rem; align-items:flex-end }
        .small-text { font-size:0.75rem; color:#6b7a90 }
        .inline-field { display:flex; align-items:center; gap:0.75rem; min-height:44px }
        .inline-field input[type="checkbox"] { width:20px; height:20px; cursor:pointer }
        .btn-compact { padding:0.6rem 0.9rem; font-size:0.9rem; border-radius:10px }
        .advanced-toggle { font-size:0.85rem; color:#1b62a1; background:none; border:none; padding:0; cursor:pointer }
        .advanced-panel { display:none; margin-top:0.85rem; gap:0.75rem; align-items:stretch; flex-wrap:wrap }
        .advanced-panel.open { display:flex }
        @media (max-width: 480px) {
            .advanced-panel { flex-direction:column; align-items:stretch }
            .advanced-panel label { width:100% !important; min-width:unset }
        }

        .section-title {
            font-size: 0.95rem;
            font-weight: 600;
            color: #0b1c2c;
            margin: 0 0 1rem 0;
        }

        .alert {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            font-size: 0.9rem;
        }

        .alert-success {
            background: rgba(76, 193, 242, 0.1);
            color: #1b62a1;
            border: 1px solid #4cc1f2;
        }

        .alert-error {
            background: #fce8ee;
            color: #c2185b;
            border: 1px solid #c2185b;
        }

        .reminder-list {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .reminder-card {
            background: white;
            border: 1px solid #e0e7f1;
            border-radius: 12px;
            padding: 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .reminder-info {
            display: flex;
            flex-direction: column;
            gap: 0.3rem;
        }

        .reminder-time {
            font-size: 1.1rem;
            font-weight: 700;
            color: #0b1c2c;
        }

        .reminder-label {
            font-size: 0.85rem;
            color: #6b7a90;
        }

        .reminder-delete {
            background: none;
            border: none;
            color: #c2185b;
            cursor: pointer;
            font-size: 1.2rem;
            padding: 0.5rem;
            transition: color 0.2s ease;
        }

        .reminder-delete:hover {
            color: #e91e63;
        }

        /* Toggle switch styles - mobile touch optimized */
        .toggle-switch {
            display: inline-block;
            vertical-align: middle;
        }

        .toggle-switch input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-switch .switch {
            width: 52px;
            height: 32px;
            background: #eef2f6;
            border-radius: 20px;
            display: inline-block;
            position: relative;
            transition: background 0.18s ease;
            box-shadow: inset 0 0 0 1px rgba(0,0,0,0.03);
            min-width: 52px;
        }

        .toggle-switch .switch::after {
            content: '';
            width: 20px;
            height: 20px;
            background: #fff;
            border-radius: 50%;
            position: absolute;
            top: 3px;
            left: 3px;
            transition: transform 0.18s ease, left 0.18s ease;
            box-shadow: 0 2px 6px rgba(0,0,0,0.12);
        }

        .toggle-switch input:checked + .switch {
            background: linear-gradient(135deg, #4cc1f2, #1b62a1);
        }

        .toggle-switch input:checked + .switch::after {
            transform: translateX(22px);
        }

        .empty-state {
            text-align: center;
            padding: 2rem 1rem;
            color: #6b7a90;
        }

        .empty-state-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
        }

        .empty-state-text {
            font-size: 0.95rem;
            margin: 0;
        }

        .add-reminder-form {
            background: linear-gradient(180deg, #fbfdff, #f6fbff);
            border-radius: 12px;
            padding: 1.6rem;
            margin-top: 1.5rem;
            border: 1px solid #eef6fb;
            box-shadow: 0 6px 18px rgba(11,28,44,0.04);
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .form-group:last-child {
            margin-bottom: 0;
        }

        .form-label {
            font-size: 0.9rem;
            font-weight: 600;
            color: #0b1c2c;
        }

        .form-input {
            padding: 0.95rem 1rem;
            border: 1px solid #e6eef7;
            border-radius: 12px;
            font-size: 1rem;
            font-family: inherit;
            transition: border-color 0.2s ease;
            min-height: 44px;
        }

        .form-input:focus {
            outline: none;
            border-color: #4cc1f2;
            box-shadow: 0 0 0 4px rgba(76, 193, 242, 0.1);
        }

        .form-actions {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            margin-top: 1rem;
        }

        .form-actions .row {
            display:flex; gap:0.75rem;
        }

        .primary-full { width:100%; display:block }

        .btn {
            padding: 0.9rem 1rem;
            border: none;
            border-radius: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.14s ease;
            font-size: 0.95rem;
        }

        .btn-primary {
            background: linear-gradient(135deg, #3fc0f0, #1b62a1);
            color: white;
            box-shadow: 0 10px 22px rgba(27,98,161,0.18);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(76, 193, 242, 0.3);
        }

        .btn-secondary {
            background: white;
            color: #0b1c2c;
            border: 1px solid #e0e7f1;
        }

        .btn-secondary:hover {
            background: #f8fafb;
            border-color: #4cc1f2;
        }

        /* Refill CTA specific styling (pills like screenshot) - mobile optimized */
        .refill-cta {
            background: linear-gradient(135deg,#3fc0f0,#1b62a1);
            color: #fff;
            padding: 0.9rem 1.4rem;
            border-radius: 28px;
            font-weight: 800;
            box-shadow: 0 12px 24px rgba(27,98,161,0.14);
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            min-height: 44px;
            font-size: 0.95rem;
        }
        .refill-cta:active { transform: translateY(1px); }

        /* Tighter reminder-card controls (matches compact UI) */
        .reminder-card { padding: 0.85rem; }
        .toggle-switch .switch { width:52px; height:30px }
        .toggle-switch .switch::after { width:24px; height:24px; top:3px; left:3px }

        /* Circular delete/edit buttons similar to screenshot */
        .reminder-edit { background: none; padding:0.45rem; border-radius:8px }
        .reminder-delete { background: linear-gradient(135deg,#2b9df0,#1b62a1); color:#fff; border:none; width:40px; height:40px; display:flex; align-items:center; justify-content:center; border-radius:10px; font-size:1rem }
        .reminder-delete:hover { opacity:0.95 }

        /* small button style used for Back/Cancel */
        .btn-small { padding: 0.85rem 1rem; border-radius: 10px; font-weight:700 }

        /* Navigator styles are provided centrally in assets/css/styles.css */
    </style>
</head>
<body>
    <div class="mobile-wrapper">
        <div class="status-bar">
            <span class="status-bar-left">9:41</span>
            <span class="status-bar-right">
                <span class="status-icon">📶</span>
                <span class="status-icon">📡</span>
                <span class="status-icon">🔋</span>
            </span>
        </div>

        <div class="page-header">
            <h1 class="header-title">Reminders</h1>
            <div style="display:flex;align-items:center;gap:8px;">
                <div class="header-icon">🔔</div>
            </div>
        </div>

        <div class="page-content">
            <div class="page-section">
                <?php if ($reminder_error === 'success'): ?>
                    <div class="alert alert-success">✓ Reminder added successfully!</div>
                <?php elseif (!empty($reminder_error)): ?>
                    <div class="alert alert-error"><?php echo htmlspecialchars($reminder_error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>

                <!-- Removed per-user request: header points/temp moved to dashboard bottom. -->

                <h2 class="section-title">Reminders <span style="font-weight:500; color:#6b7a90; font-size:0.9rem;">(<?php echo $reminder_count; ?> active)</span></h2>

                <!-- Navigator / filters -->
                <div style="display:flex; gap:0.5rem; align-items:center; margin:0 0 1rem 0;">
                    <div style="display:flex; gap:0.5rem;">
                        <button class="btn btn-secondary" id="filterAll" type="button">All</button>
                        <button class="btn btn-secondary" id="filterActive" type="button">Active</button>
                        <button class="btn btn-secondary" id="filterInactive" type="button">Inactive</button>
                    </div>
                    <div style="margin-left:auto; display:flex; gap:0.5rem; align-items:center;">
                        <label style="font-size:0.9rem; color:#6b7a90; display:flex; gap:0.4rem; align-items:center;">
                            <input type="checkbox" id="selectAll" />
                            Select all
                        </label>
                        <form id="bulkForm" method="POST" style="margin:0;">
                            <input type="hidden" name="_bulk_action" value="delete" />
                            <button id="deleteSelectedBtn" type="button" class="btn btn-secondary" style="display:none; background:#fff; border:1px solid #f1c0c8; color:#c2185b;">Delete Selected</button>
                        </form>
                    </div>
                </div>

                <!-- Bottle Monitor: compact layout with advanced toggle -->
                <div class="add-reminder-form" id="bottleMonitor">
                    <div style="display:flex; align-items:center; gap:0.75rem; justify-content:space-between;">
                        <div style="display:flex; gap:0.75rem; align-items:center; min-width:0;">
                            <div class="bottle-level" id="bottleLevelDisplay">--%</div>
                            <div class="bottle-progress" aria-hidden="true">
                                <div id="bottleFill" class="bottle-fill" style="width:0%"></div>
                            </div>
                        </div>

                        <div class="bottle-controls">
                            <button id="refillBtn" type="button" class="btn refill-cta btn-compact">Refill</button>
                        </div>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:8px;">
                        <div id="bottleLastUpdated" class="small-text">--:--</div>
                        <button id="bottleAdvancedToggle" class="advanced-toggle" aria-expanded="false" aria-label="Show advanced">▾</button>
                    </div>

                    <div id="bottleAdvancedPanel" class="advanced-panel">
                        <div style="flex:1; min-width:140px;">
                            <label class="inline-field">
                                <input type="checkbox" id="enableRefill" aria-label="Enable automatic refill reminders" />
                                <span style="font-size:0.9rem; color:#0b1c2c;">Enable reminders</span>
                            </label>
                            <div class="small-text" style="margin-top:4px; margin-left:26px;">Get notified when low</div>
                        </div>

                        <div style="width:130px; display:flex; flex-direction:column; gap:4px;">
                            <label style="font-size:0.78rem; color:#6b7a90; font-weight:600;">Threshold (%)</label>
                            <input id="thresholdInput" class="form-input" type="number" min="0" max="100" value="10" placeholder="10" aria-label="Alert threshold percentage - alert when bottle drops below this percentage" />
                            <div class="small-text">Alert at this %</div>
                        </div>

                        <div style="width:130px; display:flex; flex-direction:column; gap:4px;">
                            <label style="font-size:0.78rem; color:#6b7a90; font-weight:600;">Repeat (min)</label>
                            <input id="repeatMinutes" class="form-input" type="number" min="1" value="5" placeholder="5" aria-label="Repeat notification interval in minutes - how often to resend the reminder" />
                            <div class="small-text">How often to repeat</div>
                        </div>
                    </div>
                </div>

                <?php if (empty($reminders)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">🔔</div>
                        <p class="empty-state-text">No reminders set yet. Create one to get started!</p>
                    </div>
                <?php else: ?>
                    <div class="reminder-list" id="reminderList">
                        <?php foreach ($reminders as $reminder): ?>
                            <div class="reminder-card" data-id="<?php echo $reminder['id']; ?>" data-status="<?php echo $reminder['status'] ? '1' : '0'; ?>" data-time="<?php echo htmlspecialchars($reminder['time'], ENT_QUOTES, 'UTF-8'); ?>" data-label="<?php echo htmlspecialchars($reminder['label'], ENT_QUOTES, 'UTF-8'); ?>">
                                <div style="display:flex; align-items:center; gap:0.8rem;">
                                    <input type="checkbox" class="reminder-checkbox" data-id="<?php echo $reminder['id']; ?>" style="width:18px; height:18px;" />
                                    <div style="opacity:0.6; font-size:1.2rem;">⋮⋮</div>
                                    <div class="reminder-info">
                                        <div class="reminder-time"><?php echo htmlspecialchars($reminder['time'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="reminder-label"><?php echo htmlspecialchars($reminder['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div style="font-size:0.8rem; color:#9ca9ba; margin-top:4px;">Every Day • 250 ml</div>
                                    </div>
                                </div>
                                <div style="display:flex; align-items:center; gap:0.5rem;">
                                    <form method="POST" style="display:inline; margin:0;" class="toggle-form">
                                        <input type="hidden" name="reminder_id" value="<?php echo $reminder['id']; ?>">
                                        <input type="hidden" name="status" value="0">
                                        <input type="hidden" name="toggle_reminder" value="1">
                                        <label class="toggle-switch" aria-label="Toggle reminder">
                                            <input type="checkbox" name="status" value="1" <?php echo $reminder['status'] ? 'checked' : ''; ?> onchange="this.form.submit()" />
                                            <span class="switch" title="Toggle reminder"></span>
                                        </label>
                                    </form>
                                    <a href="reminder.php?edit=<?php echo $reminder['id']; ?>" title="Edit" class="reminder-edit" data-id="<?php echo $reminder['id']; ?>" style="color:#6b7a90; font-size:1.1rem; text-decoration:none;">✎</a>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="reminder_id" value="<?php echo $reminder['id']; ?>">
                                        <button type="submit" name="delete_reminder" class="reminder-delete" onclick="return confirm('Delete this reminder?');">✕</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                    <div class="add-reminder-form" id="addReminderForm">
                    <h3 class="section-title" id="formTitle"><?php echo $edit_id ? 'Edit Reminder' : 'Add New Reminder'; ?></h3>
                    <form method="POST" action="reminder.php" id="reminderForm">
                        <input type="hidden" name="edit_id" id="edit_id" value="<?php echo $edit_id; ?>">
                        <div class="form-group">
                            <label for="reminderTime" class="form-label">Time</label>
                            <input 
                                type="time" 
                                id="reminderTime" 
                                name="reminder_time" 
                                class="form-input" 
                                required 
                                value="<?php echo htmlspecialchars($edit_time, ENT_QUOTES, 'UTF-8'); ?>"
                            />
                        </div>

                        <div class="form-group">
                            <label for="reminderLabel" class="form-label">Label</label>
                            <input 
                                type="text" 
                                id="reminderLabel" 
                                name="reminder_label" 
                                class="form-input" 
                                placeholder="e.g., Drink water" 
                                value="<?php echo htmlspecialchars($edit_label, ENT_QUOTES, 'UTF-8'); ?>"
                            />
                        </div>

                        <div class="form-actions">
                            <div class="row">
                                <a href="dashboard.php" class="btn btn-secondary btn-small" style="text-align: center; text-decoration: none; display: flex; align-items: center; justify-content: center;">Back</a>
                                <button type="button" id="cancelEdit" class="btn btn-secondary btn-small" style="display:none;">Cancel</button>
                            </div>
                            <div>
                                <button type="submit" name="add_reminder" class="btn btn-primary primary-full" id="submitReminderBtn"><?php echo $edit_id ? 'Update Reminder' : 'Add Reminder'; ?></button>
                            </div>
                        </div>
                    </form>
                </div>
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
        </div>
    <script>
        // Selection, filtering and bulk-delete handlers
        (function(){
            const reminderList = document.getElementById('reminderList');
            const checkboxes = () => document.querySelectorAll('.reminder-checkbox');
            const selectAll = document.getElementById('selectAll');
            const deleteBtn = document.getElementById('deleteSelectedBtn');
            const bulkForm = document.getElementById('bulkForm');

            function updateBulkUI() {
                const checked = Array.from(checkboxes()).filter(cb => cb.checked);
                if (checked.length > 0) {
                    deleteBtn.style.display = '';
                    deleteBtn.textContent = `Delete Selected (${checked.length})`;
                } else {
                    deleteBtn.style.display = 'none';
                }
            }

            // Wire checkbox change
            document.addEventListener('change', function(e){
                if (e.target && e.target.classList && e.target.classList.contains('reminder-checkbox')) {
                    updateBulkUI();
                }
            });

            // Select all toggles visible items
            selectAll && selectAll.addEventListener('change', function(e){
                const visibleCbs = Array.from(document.querySelectorAll('#reminderList .reminder-card'))
                    .filter(card => card.offsetParent !== null)
                    .map(card => card.querySelector('.reminder-checkbox'))
                    .filter(Boolean);
                visibleCbs.forEach(cb => cb.checked = selectAll.checked);
                updateBulkUI();
            });

            // Filters
            const btnAll = document.getElementById('filterAll');
            const btnActive = document.getElementById('filterActive');
            const btnInactive = document.getElementById('filterInactive');

            function clearFilterActive() {
                [btnAll, btnActive, btnInactive].forEach(b => b.classList.remove('nav-item','active'));
            }

            function applyFilter(status) {
                document.querySelectorAll('#reminderList .reminder-card').forEach(card => {
                    if (status === null) {
                        card.style.display = '';
                    } else {
                        card.style.display = (card.getAttribute('data-status') === String(status)) ? '' : 'none';
                    }
                });
                // Uncheck selectAll when filtering
                if (selectAll) { selectAll.checked = false; }
                updateBulkUI();
            }

            btnAll && btnAll.addEventListener('click', function(){ applyFilter(null); });
            btnActive && btnActive.addEventListener('click', function(){ applyFilter(1); });
            btnInactive && btnInactive.addEventListener('click', function(){ applyFilter(0); });

            // Bulk delete
            deleteBtn && deleteBtn.addEventListener('click', function(){
                const checked = Array.from(checkboxes()).filter(cb => cb.checked).map(cb => cb.getAttribute('data-id'));
                if (checked.length === 0) return;
                // Clear old inputs
                Array.from(bulkForm.querySelectorAll('input[name="delete_selected[]"]')).forEach(n => n.remove());
                // Add inputs
                checked.forEach(id => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden';
                    inp.name = 'delete_selected[]';
                    inp.value = id;
                    bulkForm.appendChild(inp);
                });
                // Disable button to prevent double submits
                deleteBtn.disabled = true;
                deleteBtn.textContent = 'Deleting...';
                bulkForm.submit();
            });

            // initial
            updateBulkUI();

            // Edit handlers: prefill add form without reload
            const editLinks = document.querySelectorAll('.reminder-edit');
            const formTitle = document.getElementById('formTitle');
            const reminderForm = document.getElementById('reminderForm');
            const editIdInput = document.getElementById('edit_id');
            const reminderTimeInput = document.getElementById('reminderTime');
            const reminderLabelInput = document.getElementById('reminderLabel');
            const submitBtn = document.getElementById('submitReminderBtn');
            const cancelBtn = document.getElementById('cancelEdit');

            function enterEditMode(id, time, label){
                if (!reminderForm) return;
                editIdInput.value = id || '';
                if (reminderTimeInput) reminderTimeInput.value = time || '';
                if (reminderLabelInput) reminderLabelInput.value = label || '';
                if (formTitle) formTitle.textContent = 'Edit Reminder';
                if (submitBtn) submitBtn.textContent = 'Update Reminder';
                if (cancelBtn) cancelBtn.style.display = '';
                // scroll into view
                reminderForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }

            function exitEditMode(){
                if (!reminderForm) return;
                editIdInput.value = '';
                if (reminderTimeInput) reminderTimeInput.value = '';
                if (reminderLabelInput) reminderLabelInput.value = '';
                if (formTitle) formTitle.textContent = 'Add New Reminder';
                if (submitBtn) submitBtn.textContent = 'Add Reminder';
                if (cancelBtn) cancelBtn.style.display = 'none';
            }

            editLinks.forEach(a => {
                a.addEventListener('click', function(e){
                    // prefer client-side edit to avoid reload; still keep href as fallback
                    e.preventDefault();
                    const card = this.closest('.reminder-card');
                    if (!card) return window.location.href = this.href;
                    const id = card.getAttribute('data-id');
                    const time = card.getAttribute('data-time');
                    const label = card.getAttribute('data-label');
                    enterEditMode(id, time, label);
                });
            });

            cancelBtn && cancelBtn.addEventListener('click', function(){
                exitEditMode();
            });
        })();
    </script>
    <script>
        (function(){
            // Bottle monitor: poll water level and send notifications
            const bottleUrl = 'dashboard.php'; // endpoint expects POST with sync_bottle=1
            const display = document.getElementById('bottleLevelDisplay');
            const bottleFill = document.getElementById('bottleFill');
            const lastUpdated = document.getElementById('bottleLastUpdated');
            const enableRefill = document.getElementById('enableRefill');
            const thresholdInput = document.getElementById('thresholdInput');
            const repeatInput = document.getElementById('repeatMinutes');
            const refillBtn = document.getElementById('refillBtn');
            const advToggle = document.getElementById('bottleAdvancedToggle');
            const advPanel = document.getElementById('bottleAdvancedPanel');

            // Advanced panel toggle: persist open/closed state
            if (advToggle && advPanel) {
                try {
                    const saved = localStorage.getItem('hg_bottle_advanced');
                    if (saved === '1') advPanel.classList.add('open');
                    advToggle.textContent = advPanel.classList.contains('open') ? 'Advanced ▴' : 'Advanced ▾';
                } catch(e) {}
                advToggle.addEventListener('click', function(){
                    const opened = advPanel.classList.toggle('open');
                    advToggle.textContent = opened ? 'Advanced ▴' : 'Advanced ▾';
                    try { localStorage.setItem('hg_bottle_advanced', opened ? '1' : '0'); } catch(e) {}
                });
            }

            if (!display || !bottleFill) return; // page may not have monitor UI
            console.debug && console.debug('Bottle monitor mounted', { display, bottleFill, refillBtn, advToggle });

            // Load saved preferences
            try {
                const savedEnabled = localStorage.getItem('hg_refill_enabled');
                if (savedEnabled !== null) enableRefill.checked = savedEnabled === '1';
                const savedThreshold = localStorage.getItem('hg_refill_threshold');
                if (savedThreshold !== null) thresholdInput.value = savedThreshold;
                const savedRepeat = localStorage.getItem('hg_refill_repeat');
                if (savedRepeat !== null) repeatInput.value = savedRepeat;
            } catch(e) { /* localStorage may be unavailable */ }

            function savePrefs(){
                try {
                    localStorage.setItem('hg_refill_enabled', enableRefill.checked ? '1' : '0');
                    localStorage.setItem('hg_refill_threshold', String(thresholdInput.value));
                    localStorage.setItem('hg_refill_repeat', String(repeatInput.value));
                } catch(e) {}
            }

            enableRefill.addEventListener('change', savePrefs);
            thresholdInput.addEventListener('change', savePrefs);
            repeatInput.addEventListener('change', savePrefs);

            let lastWaterLevel = null;
            let repeatTimer = null;

            function setLevelUI(lvl){
                display.textContent = lvl + '%';
                bottleFill.style.width = Math.max(0, Math.min(100, lvl)) + '%';
                bottleFill.classList.remove('warn','alert');
                if (lvl <= 10) bottleFill.classList.add('alert');
                else if (lvl <= 30) bottleFill.classList.add('warn');
            }

            function notify(text){
                if (window.Notification && Notification.permission === 'granted'){
                    try { new Notification(text); }
                    catch(e){ alert(text); }
                } else if (window.Notification && Notification.permission !== 'denied'){
                    Notification.requestPermission().then(p => { if (p === 'granted') new Notification(text); else alert(text); });
                } else {
                    alert(text);
                }
            }

            async function fetchLevel(postRefill = false){
                try{
                    const form = new URLSearchParams();
                    form.append('sync_bottle', '1');
                    if (postRefill) form.append('refill', '1');
                    const res = await fetch(bottleUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: form.toString() });
                    if (!res.ok) return null;
                    const j = await res.json();
                    return j;
                }catch(e){ console.error('fetchLevel', e); return null; }
            }

            function scheduleRepeatNotification(message, minutes){
                if (repeatTimer) clearInterval(repeatTimer);
                const ms = Math.max(1, parseInt(minutes || 5, 10)) * 60 * 1000;
                repeatTimer = setInterval(() => { notify(message); }, ms);
            }

            async function pollOnce(){
                const j = await fetchLevel(false);
                if (!j) return;
                const lvl = parseInt(j.water_level ?? -1, 10);
                if (isNaN(lvl) || lvl < 0) return;
                setLevelUI(lvl);
                lastUpdated.textContent = 'Updated: ' + new Date().toLocaleTimeString();

                const thresh = Math.max(0, Math.min(100, parseInt(thresholdInput.value || '10', 10)));
                if (lastWaterLevel === null) lastWaterLevel = lvl;

                // If level is at or below threshold, trigger notification
                if (lvl <= thresh) {
                    const message = 'Your water bottle is empty!';
                    if (enableRefill && enableRefill.checked) {
                        notify(message);
                        // schedule repeat notifications until refilled
                        scheduleRepeatNotification(message, parseInt(repeatInput.value || '5', 10));
                    } else {
                        // single notification if not enabled for repeat
                        notify(message);
                    }
                } else {
                    // If water level rose above threshold and we had repeat timer, clear it
                    if (repeatTimer && lvl > thresh) {
                        clearInterval(repeatTimer);
                        repeatTimer = null;
                    }
                }

                lastWaterLevel = lvl;
            }

            // Initial poll and then interval polling every 20s
            document.addEventListener('DOMContentLoaded', function(){
                // If Notification API is available, request permission on first use
                if (window.Notification && Notification.permission === 'default') {
                    Notification.requestPermission();
                }

                // Update last-updated display initially (keeps format compact)
                if (lastUpdated) lastUpdated.textContent = new Date().toLocaleTimeString();

                // start polling
                pollOnce();
                setInterval(pollOnce, 20 * 1000);
            });

            // Refill button: POST refill to endpoint and update display
            if (refillBtn) refillBtn.addEventListener('click', async function(){
                refillBtn.disabled = true; refillBtn.textContent = 'Refilling...';
                const j = await fetchLevel(true);
                if (j && typeof j.water_level !== 'undefined') {
                    setLevelUI(parseInt(j.water_level,10));
                    lastUpdated.textContent = 'Updated: ' + new Date().toLocaleTimeString();
                    notify('Bottle refilled.');
                    if (repeatTimer) { clearInterval(repeatTimer); repeatTimer = null; }
                } else {
                    alert('Refill failed.');
                }
                refillBtn.disabled = false; refillBtn.textContent = 'Refill Bottle';
            });
        })();
    </script>
    <script src="assets/js/script.js"></script>
</body>
</html>
