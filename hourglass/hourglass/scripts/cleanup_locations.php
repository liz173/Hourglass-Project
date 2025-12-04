<?php
// CLI / web script to cleanup old location rows, keeping only N most recent per user.
// Usage (CLI): php scripts/cleanup_locations.php
// Usage (web): visit scripts/cleanup_locations.php (not recommended without auth)

require_once __DIR__ . '/../config.php';

$keep = 100;

// Get list of user ids
$res = $mysqli->query('SELECT DISTINCT user_id FROM user_locations');
$users = [];
while ($r = $res->fetch_assoc()) $users[] = intval($r['user_id']);

foreach ($users as $uid) {
    $stmt = $mysqli->prepare('DELETE FROM user_locations WHERE user_id = ? AND id NOT IN (SELECT id FROM (SELECT id FROM user_locations WHERE user_id = ? ORDER BY created_at DESC LIMIT ?) tmp)');
    if ($stmt) {
        $stmt->bind_param('iii', $uid, $uid, $keep);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        echo "User $uid: removed $affected rows\n";
        $stmt->close();
    }
}

echo "Cleanup complete. Kept $keep most recent per user.\n";
