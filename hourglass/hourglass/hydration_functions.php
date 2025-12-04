<?php
// Helper functions for hydration, badges and points
require_once __DIR__ . '/config.php';

function get_today_total($mysqli, $user_id) {
    $today = date('Y-m-d');
    $stmt = $mysqli->prepare('SELECT SUM(amount) as total FROM hydration_logs WHERE user_id = ? AND DATE(timestamp) = ?');
    $total = 0;
    if ($stmt) {
        $stmt->bind_param('is', $user_id, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $total = floatval($row['total'] ?? 0);
        $stmt->close();
    }
    return $total;
}

function get_user_points($mysqli, $user_id) {
    $points = 0;
    // Ensure the 'points' column exists to avoid SQL errors on older databases
    try {
        $colCheck = $mysqli->query("SHOW COLUMNS FROM `users` LIKE 'points'");
        if (!$colCheck || $colCheck->num_rows === 0) {
            return 0; // column doesn't exist yet
        }
    } catch (Exception $e) {
        return 0;
    }

    $stmt = $mysqli->prepare('SELECT points FROM users WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $points = intval($row['points'] ?? 0);
        $stmt->close();
    }
    return $points;
}

function get_user_badges($mysqli, $user_id) {
    $list = [];
    $stmt = $mysqli->prepare('SELECT b.key, b.title, b.description, b.points, ub.awarded_at FROM user_badges ub JOIN badges b ON ub.badge_id = b.id WHERE ub.user_id = ? ORDER BY ub.awarded_at DESC');
    if ($stmt) {
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $list[] = $r;
        }
        $stmt->close();
    }
    return $list;
}

function user_has_badge($mysqli, $user_id, $badge_key) {
    $stmt = $mysqli->prepare('SELECT 1 FROM user_badges ub JOIN badges b ON ub.badge_id = b.id WHERE ub.user_id = ? AND b.key = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('is', $user_id, $badge_key);
        $stmt->execute();
        $res = $stmt->get_result();
        $has = $res->fetch_assoc() ? true : false;
        $stmt->close();
        return $has;
    }
    return false;
}

function award_badge($mysqli, $user_id, $badge_key) {
    // Fetch badge
    $stmt = $mysqli->prepare('SELECT id, title, description, points FROM badges WHERE `key` = ? LIMIT 1');
    if (!$stmt) return null;
    $stmt->bind_param('s', $badge_key);
    $stmt->execute();
    $res = $stmt->get_result();
    $badge = $res->fetch_assoc();
    $stmt->close();
    if (!$badge) return null;

    // Insert into user_badges if not exists
    $insert = $mysqli->prepare('INSERT IGNORE INTO user_badges (user_id, badge_id) VALUES (?, ?)');
    if ($insert) {
        $insert->bind_param('ii', $user_id, $badge['id']);
        $insert->execute();
        $affected = $insert->affected_rows;
        $insert->close();

        if ($affected > 0) {
            // add points to user
            $upd = $mysqli->prepare('UPDATE users SET points = points + ? WHERE id = ?');
            if ($upd) {
                $upd->bind_param('ii', $badge['points'], $user_id);
                $upd->execute();
                $upd->close();
            }
            $badge['awarded'] = true;
            return $badge;
        }
    }
    return null; // already had or failed
}

function compute_consecutive_goal_days($mysqli, $user_id, $daily_goal, $max_days = 30) {
    // Count backward from yesterday? We include today as needed by caller
    $count = 0;
    for ($i = 0; $i < $max_days; $i++) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $stmt = $mysqli->prepare('SELECT SUM(amount) as total FROM hydration_logs WHERE user_id = ? AND DATE(timestamp) = ?');
        if ($stmt) {
            $stmt->bind_param('is', $user_id, $d);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res->fetch_assoc();
            $total = floatval($row['total'] ?? 0);
            $stmt->close();
            if ($total >= floatval($daily_goal)) {
                $count++;
            } else {
                break;
            }
        } else {
            break;
        }
    }
    return $count;
}

function process_badges_after_drink($mysqli, $user_id, $daily_goal) {
    $awarded = [];
    $today_total = get_today_total($mysqli, $user_id);

    // 1L starter
    if ($today_total >= 1.0 && !user_has_badge($mysqli, $user_id, 'hydration_starter')) {
        $b = award_badge($mysqli, $user_id, 'hydration_starter');
        if ($b) $awarded[] = $b;
    }

    // Daily goal achiever
    if ($today_total >= floatval($daily_goal) && !user_has_badge($mysqli, $user_id, 'daily_goal_achiever')) {
        $b = award_badge($mysqli, $user_id, 'daily_goal_achiever');
        if ($b) $awarded[] = $b;
    }

    // Streaks (counting today as part of streak)
    $streak = compute_consecutive_goal_days($mysqli, $user_id, $daily_goal, 30);
    if ($streak >= 7 && !user_has_badge($mysqli, $user_id, '7day_streak')) {
        $b = award_badge($mysqli, $user_id, '7day_streak');
        if ($b) $awarded[] = $b;
    }
    if ($streak >= 30 && !user_has_badge($mysqli, $user_id, 'perfect_month')) {
        $b = award_badge($mysqli, $user_id, 'perfect_month');
        if ($b) $awarded[] = $b;
    }

    // return updated totals and awarded items
    $points = get_user_points($mysqli, $user_id);
    return [
        'today_total' => $today_total,
        'points' => $points,
        'awarded' => $awarded,
        'streak' => $streak
    ];
}

?>
