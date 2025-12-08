<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/hydration_functions.php';

// Security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('X-XSS-Protection: 1; mode=block');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'User';

// Get awarded badges from session
$awarded_badges = [];
if (isset($_SESSION['awarded_badges'])) {
    $awarded_badges = $_SESSION['awarded_badges'];
    unset($_SESSION['awarded_badges']);
}

// Handle AJAX sync bottle request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sync_bottle'])) {
    // Fetch or create bottle status
    $bottle_stmt = $mysqli->prepare('SELECT battery_level, bluetooth_status, last_sync FROM bottle_status WHERE user_id = ? LIMIT 1');
    if ($bottle_stmt) {
        $bottle_stmt->bind_param('i', $user_id);
        $bottle_stmt->execute();
        $bottle_result = $bottle_stmt->get_result();
        $bottle = $bottle_result->fetch_assoc();
        $bottle_stmt->close();

        if (!$bottle) {
            // Create default bottle status if not exists
            $insert_stmt = $mysqli->prepare('INSERT INTO bottle_status (user_id, bottle_name, battery_level, bluetooth_status, last_sync) VALUES (?, ?, ?, ?, NOW())');
            if ($insert_stmt) {
                $bottle_name = 'Hourglass Bottle';
                $battery = 85;
                $status = 'connected';
                $insert_stmt->bind_param('isss', $user_id, $bottle_name, $battery, $status);
                $insert_stmt->execute();
                $insert_stmt->close();
                $bottle = [
                    'battery_level' => $battery,
                    'bluetooth_status' => $status,
                    'last_sync' => date('Y-m-d H:i:s')
                ];
            }
        } else {
            // Update last_sync to now
            $update_stmt = $mysqli->prepare('UPDATE bottle_status SET last_sync = NOW(), battery_level = ? WHERE user_id = ?');
            if ($update_stmt) {
                $new_battery = max(50, intval($bottle['battery_level']) - rand(0, 5));
                $update_stmt->bind_param('ii', $new_battery, $user_id);
                $update_stmt->execute();
                $update_stmt->close();
                $bottle['battery_level'] = $new_battery;
                $bottle['last_sync'] = date('Y-m-d H:i:s');
            }
        }

        // Simulate a water level stored in a per-user file so reminder page can poll it.
        $water_file = __DIR__ . '/bottle_water_' . intval($user_id) . '.txt';
        $water_level = 100;
        // If a refill request comes in, reset to 100
        if (isset($_POST['refill']) && $_POST['refill'] == '1') {
            @file_put_contents($water_file, '100');
            $water_level = 100;
        } else {
            if (file_exists($water_file)) {
                $wv = intval(@file_get_contents($water_file));
                // decrease a bit to simulate consumption
                $dec = rand(0, 3);
                $wv = max(0, $wv - $dec);
                $water_level = $wv;
                @file_put_contents($water_file, (string)$wv);
            } else {
                // initialize
                @file_put_contents($water_file, '100');
                $water_level = 100;
            }
        }

        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'success',
            'battery_level' => intval($bottle['battery_level'] ?? 85),
            'connection_status' => $bottle['bluetooth_status'] ?? 'connected',
            'last_sync' => $bottle['last_sync'] ?? 'now',
            'water_level' => intval($water_level),
        ]);
        exit;
    }
}

// Fetch user data
$stmt = $mysqli->prepare('SELECT id, name, email, created_at, goal FROM users WHERE id = ?');
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
} else {
    $user = null;
}

// User's daily goal (default 3.0L if not set)
$daily_goal = $user['goal'] ?? 3.0;

// Fetch today's total intake
$today = date('Y-m-d');
$stmt = $mysqli->prepare('SELECT SUM(amount) as total FROM hydration_logs WHERE user_id = ? AND DATE(timestamp) = ?');
$today_total = 0;
if ($stmt) {
    $stmt->bind_param('is', $user_id, $today);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $today_total = $row['total'] ?? 0;
    $stmt->close();
}

// Handle drink submission
$drink_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_drink'])) {
    $amount = floatval($_POST['amount'] ?? 0);
    
    if ($amount <= 0) {
        $drink_error = 'Amount must be greater than 0.';
    } else {
        $stmt = $mysqli->prepare('INSERT INTO hydration_logs (user_id, amount) VALUES (?, ?)');
        if ($stmt) {
            $stmt->bind_param('id', $user_id, $amount);
            if ($stmt->execute()) {
                $today_total += $amount;
                $drink_error = 'success'; // Signal success
                
                // Check for badge achievements
                $badge_result = process_badges_after_drink($mysqli, $user_id, $daily_goal);
                if (!empty($badge_result['awarded'])) {
                    $_SESSION['awarded_badges'] = $badge_result['awarded'];
                }
            } else {
                $drink_error = 'Could not log drink. Please try again.';
            }
            $stmt->close();
        } else {
            $drink_error = 'Database error. Please try again.';
        }
    }

    
}

// Handle reminder submission
$reminder_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_reminder'])) {
    $time = $_POST['reminder_time'] ?? '';
    $label = trim($_POST['reminder_label'] ?? 'Hydration Reminder');
    
    if (empty($time)) {
        $reminder_error = 'Please select a time.';
    } else {
        // Validate time format (HH:MM)
        if (!preg_match('/^\d{2}:\d{2}$/', $time)) {
            $reminder_error = 'Invalid time format.';
        } else {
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

// Fetch user's reminders for today
$user_reminders = [];
$stmt = $mysqli->prepare('SELECT id, time, label FROM reminders WHERE user_id = ? AND status = 1 ORDER BY time ASC LIMIT 5');
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $user_reminders[] = $row;
    }
    $stmt->close();
}
$reminder_count = count($user_reminders);

// Prepare 7-day data for charts (last 7 days, labels Mon..Sun relative)
$week_days = [];
$week_totals = [];
$start_date = date('Y-m-d', strtotime('-6 days'));
$stmt = $mysqli->prepare('SELECT DATE(timestamp) as day, SUM(amount) as total FROM hydration_logs WHERE user_id = ? AND DATE(timestamp) >= ? GROUP BY day ORDER BY day ASC');
if ($stmt) {
    $stmt->bind_param('is', $user_id, $start_date);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $rows[$r['day']] = floatval($r['total']);
    }
    $stmt->close();
}

// Fill week arrays
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $label = date('D', strtotime($d));
    $week_days[] = $label;
    $week_totals[] = isset($rows[$d]) ? $rows[$d] : 0;
}

$week_max = max($week_totals) ?: 1;

// Handle logout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout'])) {
    session_destroy();
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Hourglass | Dashboard</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="assets/css/styles.css" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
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

        .dashboard-header {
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

        .header-btn {
            background: none;
            border: none;
            font-size: 1.2rem;
            cursor: pointer;
            padding: 0.5rem;
        }

        .dashboard-content {
            flex: 1;
            overflow-y: auto;
            padding: 0 0 90px;
            background: #f5f7fb;
        }

        .dashboard-content::-webkit-scrollbar {
            width: 6px;
        }

        .dashboard-content::-webkit-scrollbar-track {
            background: transparent;
        }

        .dashboard-content::-webkit-scrollbar-thumb {
            background: #ddd;
            border-radius: 3px;
        }

        .dashboard-hero {
            padding: 1.2rem;
            display: flex;
            flex-direction: column;
            gap: 1.2rem;
        }

        .dashboard-main {
            padding: 0 1.2rem 1.2rem;
            display: flex;
            flex-direction: column;
            gap: 1.2rem;
        }

        .progress-section {
            background: linear-gradient(135deg, #4cc1f2, #1b62a1);
            color: white;
            padding: 2rem 1.5rem;
            text-align: center;
            border-radius: 20px;
            box-shadow: 0 18px 40px rgba(27, 98, 161, 0.25);
            min-height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 0.75rem;
        }

        .circular-progress {
            width: 160px;
            height: 160px;
            margin: 0 auto 1rem;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .circular-progress-bg {
            position: absolute;
            width: 100%;
            height: 100%;
            border-radius: 50%;
            border: 12px solid rgba(255, 255, 255, 0.2);
        }

        .circular-progress-fill {
            position: absolute;
            width: 100%;
            height: 100%;
            border-radius: 50%;
            border: 12px solid white;
            border-bottom-color: rgba(255, 255, 255, 0.2);
            border-left-color: rgba(255, 255, 255, 0.2);
            clip-path: polygon(50% 50%, 50% 0%, 100% 0%, 100% 50%, 100% 100%, 50% 100%, 0% 100%, 0% 50%);
        }

        .progress-text {
            position: relative;
            z-index: 2;
        }

        .progress-value {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0;
        }

        .progress-goal {
            font-size: 0.9rem;
            opacity: 0.9;
            margin: 0.25rem 0 0 0;
        }

        .progress-time {
            font-size: 0.85rem;
            opacity: 0.8;
            margin-top: 1rem;
        }

        .progress-status {
            font-size: 0.8rem;
            opacity: 0.85;
            margin-top: 0.5rem;
            display: flex;
            justify-content: center;
            gap: 1.5rem;
        }

        .status-item {
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        .status-icon-small {
            width: 16px;
            height: 16px;
        }

        .summary-section {
            padding: 1.5rem;
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.08);
            min-height: 100%;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .summary-title {
            font-size: 0.95rem;
            font-weight: 600;
            color: #0b1c2c;
            margin: 0 0 1rem 0;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 1rem;
        }

        .summary-item {
            text-align: center;
            padding: 0.75rem;
            background: #f8fafb;
            border-radius: 12px;
        }

        .summary-label {
            font-size: 0.75rem;
            color: #6b7a90;
            margin: 0 0 0.5rem 0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .summary-value {
            font-size: 1.1rem;
            font-weight: 700;
            color: #0b1c2c;
            margin: 0;
        }

        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 1.2rem;
        }

        .chart-box {
            background: #fff;
            border-radius: 20px;
            padding: 1.2rem;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.08);
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .chart-box {
            background: white;
            border-radius: 12px;
            padding: 1.25rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .chart-title {
            font-size: 0.95rem;
            font-weight: 600;
            color: #0b1c2c;
            margin: 0 0 1rem 0;
        }

        .chart-canvas-container {
            position: relative;
            height: 250px;
            width: 100%;
        }

        .chart-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #f0f2f5;
        }

        .chart-stat-item {
            text-align: center;
        }

        .chart-stat-label {
            font-size: 0.75rem;
            color: #6b7a90;
            margin: 0 0 0.5rem 0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .chart-stat-value {
            font-size: 1.1rem;
            font-weight: 700;
            color: #0b1c2c;
            margin: 0;
        }

        .action-buttons {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 1rem;
        }

        .action-btn {
            background: white;
            border: 1px solid #f0f2f5;
            border-radius: 12px;
            padding: 1rem 0.5rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.5rem;
        }

        .action-btn:hover {
            border-color: #4cc1f2;
            background: #f0f8ff;
        }

        .action-btn-icon {
            font-size: 1.5rem;
        }

        .action-btn-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: #0b1c2c;
        }

        /* FAB removed per user request */

        .bottom-nav {
            position: relative;
            margin: 0 auto;
            width: 100%;
            max-width: var(--hg-wrapper-max, 440px);
            display: flex;
            justify-content: space-around;
            align-items: center;
            background: white;
            border-top: 1px solid #f0f2f5;
            padding: 0.75rem 0;
            height: 70px;
        }

        .nav-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.3rem;
            cursor: pointer;
            text-decoration: none;
            color: #6b7a90;
            font-size: 0.7rem;
            transition: color 0.2s ease;
            font-weight: 600;
        }

        .nav-item.active {
            color: #4cc1f2;
        }

        .nav-item:hover {
            color: #4cc1f2;
        }

        .nav-icon {
            font-size: 1.5rem;
        }

        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal {
            background: white;
            border-radius: 20px;
            padding: 1.5rem;
            width: 90%;
            max-width: 380px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .modal-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: #0b1c2c;
            margin: 0;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6b7a90;
        }

        .modal-form {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .form-label {
            font-size: 0.9rem;
            font-weight: 600;
            color: #0b1c2c;
        }

        .form-input {
            padding: 0.75rem;
            border: 2px solid #e0e7f1;
            border-radius: 10px;
            font-size: 1rem;
            font-family: inherit;
            transition: border-color 0.2s ease;
        }

        .form-input:focus {
            outline: none;
            border-color: #4cc1f2;
            box-shadow: 0 0 0 4px rgba(76, 193, 242, 0.1);
        }

        .drink-presets {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .preset-btn {
            background: #f0f2f5;
            border: 2px solid transparent;
            border-radius: 10px;
            padding: 0.75rem;
            text-align: center;
            cursor: pointer;
            font-weight: 600;
            color: #0b1c2c;
            transition: all 0.2s ease;
        }

        .preset-btn:hover {
            border-color: #4cc1f2;
            background: #f0f8ff;
        }

        .preset-btn.active {
            background: #4cc1f2;
            color: white;
            border-color: #4cc1f2;
        }

        .modal-error {
            background: #fce8ee;
            color: #c2185b;
            padding: 0.75rem;
            border-radius: 8px;
            font-size: 0.9rem;
            margin-bottom: 1rem;
            display: none;
        }

        .modal-error.show {
            display: block;
        }

        .modal-success {
            background: rgba(76, 193, 242, 0.1);
            color: #1b62a1;
            padding: 0.75rem;
            border-radius: 8px;
            font-size: 0.9rem;
            margin-bottom: 1rem;
            display: none;
        }

        .modal-success.show {
            display: block;
        }

        .modal-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.75rem;
        }

        .modal-btn {
            padding: 0.75rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .modal-btn-primary {
            background: linear-gradient(135deg, #4cc1f2, #1b62a1);
            color: white;
        }

        .modal-btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(76, 193, 242, 0.3);
        }

        .modal-btn-secondary {
            background: #f0f2f5;
            color: #0b1c2c;
        }

        .modal-btn-secondary:hover {
            background: #e0e7f1;
        }

        .reminder-list {
            background: #f8fafb;
            border-radius: 10px;
            padding: 0.75rem;
            margin-bottom: 1rem;
            max-height: 150px;
            overflow-y: auto;
        }

        .reminder-list-empty {
            color: #6b7a90;
            text-align: center;
            padding: 1rem;
            font-size: 0.9rem;
        }

        .reminder-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem 0.75rem;
            background: white;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            border-left: 3px solid #4cc1f2;
        }

        .reminder-item:last-child {
            margin-bottom: 0;
        }

        .reminder-time {
            font-weight: 700;
            color: #0b1c2c;
            font-size: 0.95rem;
        }

        .reminder-label {
            color: #6b7a90;
            font-size: 0.8rem;
        }

        .reminder-delete {
            background: none;
            border: none;
            color: #c2185b;
            cursor: pointer;
            font-size: 0.9rem;
            padding: 0.25rem;
        }

        /* Temperature widget */
        .status-temp {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            margin-left: 0.6rem;
            font-weight: 700;
            color: #0b1c2c;
            background: rgba(255,255,255,0.06);
            padding: 0.25rem 0.5rem;
            border-radius: 10px;
            font-size: 0.85rem;
        }

        .status-temp.cold { color: #2563eb; background: rgba(96,165,250,0.08); }
        .status-temp.hot { color: #dc2626; background: rgba(252,165,165,0.06); }

        /* Toast notification for temperature warnings */
        .temp-toast {
            position: fixed;
            right: 16px;
            bottom: 90px;
            z-index: 2000;
            background: #fff;
            color: #0b1c2c;
            padding: 0.9rem 1rem;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(2,6,23,0.12);
            display: none;
            align-items: center;
            gap: 0.6rem;
            min-width: 220px;
        }

        .temp-toast.show { display: flex; }


        @media (max-width: 480px) {
            .mobile-wrapper {
                box-shadow: none;
            }
        }

        @media (min-width: 768px) {
            .dashboard-content {
                padding-bottom: 120px;
            }
            .progress-section {
                text-align: left;
                align-items: flex-start;
            }
        }

        @media (min-width: 1024px) {
            .dashboard-hero {
                flex-direction: row;
                align-items: stretch;
            }
            .dashboard-hero > section {
                flex: 1;
            }
            .dashboard-main {
                padding-left: 1.2rem;
                padding-right: 1.2rem;
            }
        }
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
                <span id="tempWidget" class="status-temp" aria-live="polite" title="Water temperature">
                    <span class="status-icon">🌡️</span>
                    <span id="tempValue">--°C</span>
                </span>
            </span>
        </div>

        <div class="dashboard-header">
            <h1 class="header-title">Home Dashboard</h1>
            <div class="header-icon">⌛</div>
        </div>

        <!-- Badge Notification Section -->
        <?php if (!empty($awarded_badges)): ?>
            <div style="padding: 1rem 1.2rem; background: linear-gradient(135deg, #fbbf24, #f59e0b);">
                <div style="text-align: center; color: white; margin-bottom: 1rem;">
                    <div style="font-weight: 700; font-size: 1.2rem; margin-bottom: 0.3rem;">🎉 ACHIEVEMENT UNLOCKED! 🎉</div>
                </div>
                <?php foreach ($awarded_badges as $badge): ?>
                    <div style="background: rgba(255,255,255,0.15); border-radius: 12px; padding: 1rem; margin-bottom: 0.8rem; color: white; backdrop-filter: blur(10px);">
                        <div style="font-weight: 700; font-size: 1rem; margin-bottom: 0.3rem;">⭐ <?php echo htmlspecialchars($badge['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div style="font-size: 0.9rem; margin-bottom: 0.5rem; opacity: 0.95;">
                            <?php echo htmlspecialchars($badge['description'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div style="font-weight: 700;">+<?php echo intval($badge['points']); ?> Points</div>
                    </div>
                <?php endforeach; ?>
                <a href="badges.php" style="display: inline-block; background: white; color: #f59e0b; padding: 0.7rem 1.2rem; border-radius: 8px; text-decoration: none; font-weight: 700; margin-top: 0.5rem; font-size: 0.9rem;">View All Badges →</a>
            </div>
        <?php endif; ?>

        <div class="dashboard-content">
            <div class="dashboard-hero">
                <section class="progress-section">
                    <div class="circular-progress">
                        <div class="circular-progress-bg"></div>
                        <div class="circular-progress-fill" style="transform: rotate(<?php echo ($today_total / $daily_goal) * 360; ?>deg)"></div>
                        <div class="progress-text">
                            <p class="progress-value"><?php echo number_format($today_total, 1); ?>L</p>
                            <p class="progress-goal"><?php echo number_format($daily_goal, 1); ?>L Goal</p>
                        </div>
                    </div>
                    <div class="progress-time"><span class="progress-time-text">--:--</span></div>
                    <div class="progress-status">
                        <div class="status-item">
                            <span class="status-icon-small">🔗</span>
                            <span>Connected</span>
                        </div>
                        <div class="status-item">
                            <span class="status-icon-small">🔋</span>
                            <span>85%</span>
                        </div>
                    </div>
                </section>

                <section class="summary-section">
                    <h3 class="summary-title">Today's Summary</h3>
                    <div class="summary-grid">
                        <div class="summary-item">
                            <p class="summary-label">Total Intake</p>
                            <p class="summary-value"><?php echo number_format($today_total, 1); ?>L</p>
                        </div>
                        <div class="summary-item">
                            <p class="summary-label">Remaining</p>
                            <p class="summary-value"><?php echo number_format(max(0, $daily_goal - $today_total), 1); ?>L</p>
                        </div>
                        <div class="summary-item">
                            <p class="summary-label">Reminders</p>
                            <p class="summary-value"><?php echo $reminder_count; ?></p>
                        </div>
                    </div>
                </section>
            </div>

            <div class="dashboard-main">
                <div class="charts-grid">
                    <div class="chart-box">
                        <h3 class="chart-title">7-Day Weekly Trend</h3>
                        <div class="chart-canvas-container">
                            <canvas id="weeklyChart"></canvas>
                        </div>
                        <div class="chart-stats">
                            <div class="chart-stat-item">
                                <p class="chart-stat-label">Weekly Average</p>
                                <p class="chart-stat-value"><?php echo number_format(array_sum($week_totals) / 7, 2); ?>L</p>
                            </div>
                            <div class="chart-stat-item">
                                <p class="chart-stat-label">Peak Day</p>
                                <p class="chart-stat-value"><?php echo number_format(max($week_totals), 1); ?>L</p>
                            </div>
                        </div>
                    </div>

                    <div class="chart-box">
                        <h3 class="chart-title">Today's Goal Progress</h3>
                        <div class="chart-canvas-container" style="height: 200px;">
                            <canvas id="goalChart"></canvas>
                        </div>
                        <div class="chart-stats">
                            <div class="chart-stat-item">
                                <p class="chart-stat-label">Completed</p>
                                <p class="chart-stat-value"><?php echo number_format(min(100, ($today_total / $daily_goal) * 100), 0); ?>%</p>
                            </div>
                            <div class="chart-stat-item">
                                <p class="chart-stat-label">Until Goal</p>
                                <p class="chart-stat-value"><?php echo number_format(max(0, $daily_goal - $today_total), 2); ?>L</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="action-buttons">
                    <button class="action-btn" onclick="openDrinkModal()">
                        <span class="action-btn-icon">💧</span>
                        <span class="action-btn-label">Add Drink</span>
                    </button>
                    <button class="action-btn" onclick="openReminderModal()">
                        <span class="action-btn-icon">🔔</span>
                        <span class="action-btn-label">Set Reminder</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="modal-overlay" id="drinkModal">
            <div class="modal">
                <div class="modal-header">
                    <h2 class="modal-title">Add Drink</h2>
                    <button class="modal-close" onclick="closeDrinkModal()">✕</button>
                </div>

                <form method="POST" class="modal-form" id="drinkForm">
                    <?php if ($drink_error === 'success'): ?>
                        <div class="modal-success show">✓ Drink logged successfully!</div>
                    <?php elseif ($drink_error): ?>
                        <div class="modal-error show"><?php echo htmlspecialchars($drink_error, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label class="form-label">Quick Select</label>
                        <div class="drink-presets">
                            <button type="button" class="preset-btn" onclick="setDrinkAmount(0.25, this)">250ml</button>
                            <button type="button" class="preset-btn" onclick="setDrinkAmount(0.5, this)">500ml</button>
                            <button type="button" class="preset-btn" onclick="setDrinkAmount(0.75, this)">750ml</button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="amount" class="form-label">Custom Amount (Liters)</label>
                        <input 
                            type="number" 
                            id="amount" 
                            name="amount" 
                            class="form-input" 
                            placeholder="e.g., 0.5" 
                            step="0.1" 
                            min="0" 
                            required 
                        />
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="modal-btn modal-btn-secondary" onclick="closeDrinkModal()">Cancel</button>
                        <button type="submit" name="add_drink" class="modal-btn modal-btn-primary">Add Drink</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal-overlay" id="reminderModal">
            <div class="modal">
                <div class="modal-header">
                    <h2 class="modal-title">Set Reminder</h2>
                    <button class="modal-close" onclick="closeReminderModal()">✕</button>
                </div>

                <form method="POST" class="modal-form" id="reminderForm">
                    <?php if ($reminder_error === 'success'): ?>
                        <div class="modal-success show">✓ Reminder set successfully!</div>
                    <?php elseif ($reminder_error): ?>
                        <div class="modal-error show"><?php echo htmlspecialchars($reminder_error, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label class="form-label">Your Reminders (<?php echo $reminder_count; ?>/5)</label>
                        <div class="reminder-list">
                            <?php if (empty($user_reminders)): ?>
                                <div class="reminder-list-empty">No reminders set yet</div>
                            <?php else: ?>
                                <?php foreach ($user_reminders as $reminder): ?>
                                    <div class="reminder-item">
                                        <div>
                                            <div class="reminder-time"><?php echo htmlspecialchars($reminder['time'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div class="reminder-label"><?php echo htmlspecialchars($reminder['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="reminderTime" class="form-label">Time</label>
                        <input 
                            type="time" 
                            id="reminderTime" 
                            name="reminder_time" 
                            class="form-input" 
                            required 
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
                            value="Hydration Reminder"
                        />
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="modal-btn modal-btn-secondary" onclick="closeReminderModal()">Cancel</button>
                        <button type="submit" name="add_reminder" class="modal-btn modal-btn-primary">Set Reminder</button>
                    </div>
                </form>
            </div>
        </div>

	<nav class="bottom-nav">
		<a href="dashboard.php" class="nav-item active">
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
		<a href="profile.php" class="nav-item">
			<span class="nav-icon">👤</span>
			<span>Profile</span>
		</a>
	</nav>
    </div>

    <script>
        // Modal functions
        function openDrinkModal() {
            document.getElementById('drinkModal').classList.add('active');
            document.getElementById('amount').focus();
        }

        function closeDrinkModal() {
            document.getElementById('drinkModal').classList.remove('active');
            document.getElementById('drinkForm').reset();
            // Clear preset active state
            document.querySelectorAll('.preset-btn').forEach(btn => btn.classList.remove('active'));
        }

        function openReminderModal() {
            document.getElementById('reminderModal').classList.add('active');
            document.getElementById('reminderTime').focus();
        }

        function closeReminderModal() {
            document.getElementById('reminderModal').classList.remove('active');
            document.getElementById('reminderForm').reset();
        }

        function setDrinkAmount(liters, btn) {
            document.getElementById('amount').value = liters;
            // Update preset button states
            document.querySelectorAll('.preset-btn').forEach(b => b.classList.remove('active'));
            if (btn && btn.classList) {
                btn.classList.add('active');
            }
        }

        // Close modal when clicking outside
        document.getElementById('drinkModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeDrinkModal();
            }
        });

        document.getElementById('reminderModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeReminderModal();
            }
        });

        // Handle form submission to show success and reload
        document.getElementById('drinkForm').addEventListener('submit', function(e) {
            // Form will submit normally; page reloads with updated data
        });

        document.getElementById('reminderForm').addEventListener('submit', function(e) {
            // Form will submit normally; page reloads with updated data
        });

        // Close modal after success message without reloading
        window.addEventListener('load', function() {
            const successMsg = document.querySelector('.modal-success.show');
            if (successMsg) {
                setTimeout(function() {
                    // Close modals and clear success without reloading
                    const drinkModal = document.getElementById('drinkModal');
                    if (drinkModal) drinkModal.classList.remove('active');
                    const reminderModal = document.getElementById('reminderModal');
                    if (reminderModal) reminderModal.classList.remove('active');
                    successMsg.classList.remove('show');
                }, 1500);
            }

            // Initialize charts
            initWeeklyChart();
            initGoalChart();
            // Start real-time bottle stream
            initBottleStream();
        });

        // Chart.js initialization
        function initWeeklyChart() {
            const ctx = document.getElementById('weeklyChart');
            if (!ctx) return;

            const weekDays = <?php echo json_encode($week_days); ?>;
            const weekTotals = <?php echo json_encode($week_totals); ?>;
            const dailyGoal = <?php echo $daily_goal; ?>;

            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: weekDays,
                    datasets: [
                        {
                            label: 'Hydration Intake (L)',
                            data: weekTotals,
                            backgroundColor: '#4cc1f2',
                            borderColor: '#1b62a1',
                            borderWidth: 2,
                            borderRadius: 8,
                            tension: 0.4
                        },
                        {
                            label: 'Daily Goal (L)',
                            data: Array(weekDays.length).fill(dailyGoal),
                            type: 'line',
                            borderColor: '#f59e0b',
                            borderWidth: 2,
                            borderDash: [5, 5],
                            fill: false,
                            pointBackgroundColor: '#f59e0b',
                            pointRadius: 4,
                            tension: 0.4
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            labels: {
                                font: { size: 12, weight: '500' },
                                color: '#6b7a90',
                                padding: 12
                            }
                        },
                        tooltip: {
                            backgroundColor: '#0b1c2c',
                            titleFont: { size: 13, weight: '600' },
                            bodyFont: { size: 12 },
                            padding: 10,
                            borderRadius: 8,
                            displayColors: true,
                            callbacks: {
                                label: function(context) {
                                    return context.dataset.label + ': ' + context.parsed.y.toFixed(2) + 'L';
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Liters'
                            },
                            ticks: {
                                font: { size: 11 },
                                color: '#6b7a90',
                                callback: function(value) {
                                    return value.toFixed(1) + 'L';
                                }
                            },
                            grid: {
                                color: '#f0f2f5',
                                drawBorder: false
                            }
                        },
                        x: {
                            ticks: {
                                font: { size: 11, weight: '600' },
                                color: '#6b7a90'
                            },
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });
        }

        function initGoalChart() {
            const ctx = document.getElementById('goalChart');
            if (!ctx) return;

            const todayTotal = <?php echo $today_total; ?>;
            const dailyGoal = <?php echo $daily_goal; ?>;
            const remaining = Math.max(0, dailyGoal - todayTotal);
            const percentage = Math.min(100, (todayTotal / dailyGoal) * 100);

            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: ['Completed', 'Remaining'],
                    datasets: [{
                        data: [todayTotal, remaining],
                        backgroundColor: [
                            '#4cc1f2',
                            '#e0e7f1'
                        ],
                        borderColor: 'white',
                        borderWidth: 3
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom',
                            labels: {
                                font: { size: 12, weight: '500' },
                                color: '#6b7a90',
                                padding: 15,
                                usePointStyle: true
                            }
                        },
                        tooltip: {
                            backgroundColor: '#0b1c2c',
                            titleFont: { size: 13, weight: '600' },
                            bodyFont: { size: 12 },
                            padding: 10,
                            borderRadius: 8,
                            callbacks: {
                                label: function(context) {
                                    return context.label + ': ' + context.parsed.toFixed(2) + 'L';
                                }
                            }
                        }
                    }
                }
            });
        }
    
    // Real-time bottle stream (SSE) for temperature and water level
    function initBottleStream() {
        if (!window.EventSource) return;

        // Ensure a toast container exists
        if (!document.getElementById('tempToast')) {
            const toast = document.createElement('div');
            toast.id = 'tempToast';
            toast.className = 'temp-toast';
            toast.innerHTML = '<strong id="toastTitle">Temperature</strong><span id="toastBody"></span>';
            document.body.appendChild(toast);
        }

        const tempValueEl = document.getElementById('tempValue');
        const tempWidget = document.getElementById('tempWidget');

        let lastState = 'ok';
        let es = null;
        let reconnectDelay = 1000;

        function showToast(title, body) {
            const t = document.getElementById('tempToast');
            if (!t) return;
            const titleEl = document.getElementById('toastTitle');
            const bodyEl = document.getElementById('toastBody');
            if (titleEl) titleEl.textContent = title;
            if (bodyEl) bodyEl.textContent = body;
            t.classList.add('show');
            setTimeout(() => t.classList.remove('show'), 4500);
        }

        function notifyBrowser(title, body) {
            if (!('Notification' in window)) return;
            if (Notification.permission === 'granted') {
                try { new Notification(title, { body }); } catch (e) {}
            } else if (Notification.permission !== 'denied') {
                Notification.requestPermission().then(function(permission) {
                    if (permission === 'granted') {
                        try { new Notification(title, { body }); } catch (e) {}
                    }
                });
            }
        }

        function connect() {
            try {
                es = new EventSource('bottle_stream.php');
            } catch (e) {
                // Retry later
                setTimeout(connect, reconnectDelay);
                reconnectDelay = Math.min(30000, reconnectDelay * 1.5);
                return;
            }

            es.onopen = function() {
                reconnectDelay = 1000;
            };

            es.onmessage = function(e) {
                try {
                    const payload = JSON.parse(e.data);
                    const t = parseFloat(payload.temperature);
                    const status = payload.temp_status || 'ok';
                    const minSafe = parseFloat(payload.temp_min_safe || 0);
                    const maxSafe = parseFloat(payload.temp_max_safe || 100);

                    if (tempValueEl) tempValueEl.textContent = t.toFixed(1) + '°C';
                    if (tempWidget) {
                        tempWidget.classList.remove('cold', 'hot');
                        if (status === 'cold') tempWidget.classList.add('cold');
                        if (status === 'hot') tempWidget.classList.add('hot');
                    }

                    // On transition from ok -> warning, notify user
                    if (status !== 'ok' && lastState === 'ok') {
                        const title = status === 'hot' ? 'Water Too Hot' : 'Water Too Cold';
                        const body = 'Current: ' + t.toFixed(1) + '°C (Safe ' + minSafe + '°C - ' + maxSafe + '°C)';
                        showToast(title, body);
                        notifyBrowser(title, body);
                    }

                    lastState = status;
                } catch (err) {
                    // ignore
                }
            };

            es.onerror = function() {
                try { es.close(); } catch (e) {}
                setTimeout(function() { reconnectDelay = Math.min(30000, reconnectDelay * 1.5); connect(); }, reconnectDelay);
            };
        }

        connect();
    }

    </script>
    <script src="assets/js/script.js"></script>
</body>
</html>
