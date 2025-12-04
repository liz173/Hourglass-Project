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

// fetch points for header display
$user_points = get_user_points($mysqli, $user_id);

// mark active page for navigation
$activePage = 'location';

// Ensure locations table exists
$createSql = "CREATE TABLE IF NOT EXISTS user_locations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) DEFAULT 'Home',
    address VARCHAR(255) DEFAULT '',
    lat DECIMAL(10,7) NULL,
    lng DECIMAL(10,7) NULL,
    is_primary TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_locations_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB";
$mysqli->query($createSql);

// ensure geofences table exists
$createGeofence = "CREATE TABLE IF NOT EXISTS user_geofences (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    location_id INT UNSIGNED NOT NULL,
    radius_m INT UNSIGNED NOT NULL DEFAULT 100,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_geofence_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_geofence_location FOREIGN KEY (location_id) REFERENCES user_locations(id) ON DELETE CASCADE
) ENGINE=InnoDB";
$mysqli->query($createGeofence);

$error = '';

// Handle add/update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_location'])) {
    $name = trim($_POST['name'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $lat = $_POST['lat'] !== '' ? floatval($_POST['lat']) : null;
    $lng = $_POST['lng'] !== '' ? floatval($_POST['lng']) : null;
    $edit_id = intval($_POST['edit_id'] ?? 0);
    $isAjax = isset($_POST['ajax']) && $_POST['ajax'] === '1';

    if ($name === '') $name = 'Home';

    if ($edit_id > 0) {
        // update and set created_at to now so we can show last-updated
        $ust = $mysqli->prepare('UPDATE user_locations SET name = ?, address = ?, lat = ?, lng = ?, created_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?');
        if ($ust) {
            $ust->bind_param('ssddii', $name, $address, $lat, $lng, $edit_id, $user_id);
            if ($ust->execute()) {
                $error = 'success';
            } else {
                $error = 'Could not update location.';
            }
            $ust->close();
        } else {
            $error = 'Database error.';
        }
    } else {
        // Before inserting, try to deduplicate: if a recent near-identical location exists, update it instead.
        $foundDup = null;
        if ($lat !== null && $lng !== null) {
            // tolerance ~50 meters (approx). 0.0005 deg ~ 55m
            $tol = 0.0005;
            $qs = $mysqli->prepare('SELECT id FROM user_locations WHERE user_id = ? AND ABS(lat - ?) < ? AND ABS(lng - ?) < ? ORDER BY created_at DESC LIMIT 1');
            if ($qs) {
                $qs->bind_param('idddd', $user_id, $lat, $tol, $lng, $tol);
                $qs->execute();
                $r = $qs->get_result();
                $foundDup = $r->fetch_assoc() ?: null;
                $qs->close();
            }
        }
        if (!$foundDup) {
            // fallback: exact name+address match
            if ($name !== '' || $address !== '') {
                $qs = $mysqli->prepare('SELECT id FROM user_locations WHERE user_id = ? AND name = ? AND address = ? ORDER BY created_at DESC LIMIT 1');
                if ($qs) {
                    $qs->bind_param('iss', $user_id, $name, $address);
                    $qs->execute();
                    $r = $qs->get_result();
                    $foundDup = $r->fetch_assoc() ?: null;
                    $qs->close();
                }
            }
        }

        if ($foundDup && isset($foundDup['id'])) {
            // update existing instead of inserting
            $dupId = intval($foundDup['id']);
            $ust = $mysqli->prepare('UPDATE user_locations SET name = ?, address = ?, lat = ?, lng = ?, created_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?');
            if ($ust) {
                $ust->bind_param('ssddii', $name, $address, $lat, $lng, $dupId, $user_id);
                if ($ust->execute()) {
                    $error = 'success';
                    $edit_id = $dupId;
                } else {
                    $error = 'Could not update existing similar location.';
                }
                $ust->close();
            } else {
                $error = 'Database error.';
            }
        } else {
            $st = $mysqli->prepare('INSERT INTO user_locations (user_id, name, address, lat, lng, is_primary) VALUES (?, ?, ?, ?, ?, 0)');
            if ($st) {
                $st->bind_param('issdd', $user_id, $name, $address, $lat, $lng);
                if ($st->execute()) {
                    $error = 'success';
                    $edit_id = $st->insert_id;
                } else {
                    $error = 'Could not save location.';
                }
                $st->close();
            } else {
                $error = 'Database error.';
            }
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        if ($error !== 'success') {
            echo json_encode(['success' => false, 'message' => $error]);
            exit;
        }
        // return the updated/inserted row
        $idToFetch = $edit_id;
        $fs = $mysqli->prepare('SELECT id, name, address, lat, lng, is_primary, created_at FROM user_locations WHERE id = ? AND user_id = ? LIMIT 1');
        if ($fs) {
            $fs->bind_param('ii', $idToFetch, $user_id);
            $fs->execute();
            $resf = $fs->get_result();
            $row = $resf->fetch_assoc();
            $fs->close();
            if ($row) {
                echo json_encode(['success' => true, 'location' => $row]);
                exit;
            }
        }
        // After saving, run retention cleanup to keep only recent 100 locations per user
        try {
            $cleanup = $mysqli->prepare('DELETE FROM user_locations WHERE user_id = ? AND id NOT IN (SELECT id FROM (SELECT id FROM user_locations WHERE user_id = ? ORDER BY created_at DESC LIMIT 100) tmp)');
            if ($cleanup) { $cleanup->bind_param('ii', $user_id, $user_id); $cleanup->execute(); $cleanup->close(); }
        } catch (Exception $e) {}

        echo json_encode(['success' => false, 'message' => 'Saved but could not fetch row.']);
        exit;
    }

    if ($error === 'success') {
        header('Location: location.php');
        exit;
    }
}

// Handle SOS alert (simple server-side acknowledge)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sos_alert'])) {
    // In a real app, you'd notify contacts / emergency services. Here we set a flash message.
    $_SESSION['flash_error'] = 'SOS alert triggered — perform your configured emergency actions.';
    if (isset($_POST['ajax']) && $_POST['ajax'] === '1') {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'SOS triggered']);
        exit;
    }
    header('Location: location.php');
    exit;
}

// Handle save geofence (ajax or form)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_geofence'])) {
    $locId = intval($_POST['location_id'] ?? 0);
    $radius = intval($_POST['radius_m'] ?? 100);
    if ($locId > 0 && $radius > 0) {
        // update if exists
        $up = $mysqli->prepare('SELECT id FROM user_geofences WHERE user_id = ? AND location_id = ? LIMIT 1');
        if ($up) {
            $up->bind_param('ii', $user_id, $locId);
            $up->execute();
            $resu = $up->get_result();
            $exists = $resu->fetch_assoc();
            $up->close();
            if ($exists) {
                $ust = $mysqli->prepare('UPDATE user_geofences SET radius_m = ?, created_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?');
                if ($ust) { $ust->bind_param('iii', $radius, $exists['id'], $user_id); $ust->execute(); $ust->close(); }
            } else {
                $ist = $mysqli->prepare('INSERT INTO user_geofences (user_id, location_id, radius_m) VALUES (?, ?, ?)');
                if ($ist) { $ist->bind_param('iii', $user_id, $locId, $radius); $ist->execute(); $ist->close(); }
            }
        }
    }
    if (isset($_POST['ajax']) && $_POST['ajax'] === '1') {
        header('Content-Type: application/json');
        // return the saved geofence
        $fs = $mysqli->prepare('SELECT id, location_id, radius_m, created_at FROM user_geofences WHERE user_id = ? AND location_id = ? LIMIT 1');
        $row = null;
        if ($fs) { $fs->bind_param('ii', $user_id, $locId); $fs->execute(); $rfs = $fs->get_result(); $row = $rfs->fetch_assoc(); $fs->close(); }
        echo json_encode(['success' => true, 'geofence' => $row]);
        exit;
    }
    header('Location: location.php');
    exit;
}

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_location'])) {
    $loc_id = intval($_POST['location_id'] ?? 0);
    if ($loc_id > 0) {
        $dst = $mysqli->prepare('DELETE FROM user_locations WHERE id = ? AND user_id = ?');
        if ($dst) {
            $dst->bind_param('ii', $loc_id, $user_id);
            $dst->execute();
            $dst->close();
        }
    }
    // If this was an AJAX request, return JSON so client can update UI without reload
    if (isset($_POST['ajax']) && $_POST['ajax'] === '1') {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'deleted_id' => $loc_id]);
        exit;
    }
    header('Location: location.php');
    exit;
}

// Handle set primary
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_primary'])) {
    $loc_id = intval($_POST['location_id'] ?? 0);
    if ($loc_id > 0) {
        $mysqli->begin_transaction();
        $mysqli->query('UPDATE user_locations SET is_primary = 0 WHERE user_id = ' . intval($user_id));
        $pst = $mysqli->prepare('UPDATE user_locations SET is_primary = 1 WHERE id = ? AND user_id = ?');
        if ($pst) {
            $pst->bind_param('ii', $loc_id, $user_id);
            $pst->execute();
            $pst->close();
        }
        $mysqli->commit();
    }
    header('Location: location.php');
    exit;
}

// Fetch locations (limit shown by default to keep history manageable)
$showAll = isset($_GET['all']) && $_GET['all'] === '1';
$locations = [];
$limit = 20;
$sqlBase = 'SELECT id, name, address, lat, lng, is_primary, created_at FROM user_locations WHERE user_id = ? ORDER BY is_primary DESC, created_at DESC';
// total count to determine if more exist
$cntSt = $mysqli->prepare('SELECT COUNT(*) as c FROM user_locations WHERE user_id = ?');
$totalCount = 0;
if ($cntSt) { $cntSt->bind_param('i', $user_id); $cntSt->execute(); $r = $cntSt->get_result(); $rowc = $r->fetch_assoc(); $totalCount = intval($rowc['c'] ?? 0); $cntSt->close(); }

if ($showAll) {
    $ls = $mysqli->prepare($sqlBase);
    if ($ls) { $ls->bind_param('i', $user_id); $ls->execute(); $res = $ls->get_result(); while ($r = $res->fetch_assoc()) $locations[] = $r; $ls->close(); }
} else {
    $ls = $mysqli->prepare($sqlBase . ' LIMIT ?');
    if ($ls) { $ls->bind_param('ii', $user_id, $limit); $ls->execute(); $res = $ls->get_result(); while ($r = $res->fetch_assoc()) $locations[] = $r; $ls->close(); }
}

// find primary location (if any)
$primary = null;
foreach ($locations as $l) {
    if ($l['is_primary']) { $primary = $l; break; }
}

// prepare last-updated display value (avoid undefined index warnings)
$last_updated_raw = $primary['created_at'] ?? null;
$last_updated_text = $last_updated_raw ? htmlspecialchars($last_updated_raw) : 'Never';
// primary details for initial render
$primary_name = $primary['name'] ?? null;
$primary_address = $primary['address'] ?? null;
$primary_lat = $primary['lat'] ?? null;
$primary_lng = $primary['lng'] ?? null;
$primary_is_primary = $primary['is_primary'] ?? 0;

// load geofence for the primary location if present
$geofence = null;
if ($primary) {
    $gf = $mysqli->prepare('SELECT id, radius_m, created_at FROM user_geofences WHERE user_id = ? AND location_id = ? LIMIT 1');
    if ($gf) {
        $gf->bind_param('ii', $user_id, $primary['id']);
        $gf->execute();
        $resg = $gf->get_result();
        $geofence = $resg->fetch_assoc() ?: null;
        $gf->close();
    }
}

$edit_id = intval($_GET['edit'] ?? 0);
$edit_name = '';
$edit_address = '';
$edit_lat = '';
$edit_lng = '';
if ($edit_id > 0) {
    $es = $mysqli->prepare('SELECT id, name, address, lat, lng FROM user_locations WHERE id = ? AND user_id = ? LIMIT 1');
    if ($es) {
        $es->bind_param('ii', $edit_id, $user_id);
        $es->execute();
        $er = $es->get_result();
        if ($er && $row = $er->fetch_assoc()) {
            $edit_name = $row['name'];
            $edit_address = $row['address'];
            $edit_lat = $row['lat'];
            $edit_lng = $row['lng'];
        }
        $es->close();
    }
}

// Helper to render a history item HTML (used by AJAX loader too)
function render_history_item($loc) {
    $id = intval($loc['id']);
    $name = htmlspecialchars($loc['name']);
    $address = htmlspecialchars($loc['address']);
    $lat = htmlspecialchars($loc['lat']);
    $lng = htmlspecialchars($loc['lng']);
    $is_primary = intval($loc['is_primary']);
    $created = htmlspecialchars($loc['created_at']);
    ob_start();
    ?>
    <div class="history-item" data-id="<?php echo $id;?>" data-name="<?php echo $name;?>" data-address="<?php echo $address;?>" data-lat="<?php echo $lat;?>" data-lng="<?php echo $lng;?>">
        <div class="history-main">
            <div class="history-name"><?php echo $name;?> <?php if ($is_primary): ?><span style="color:#1b62a1;font-weight:700">• Primary</span><?php endif; ?></div>
            <div class="history-address"><?php echo $address;?></div>
            <div class="history-coords"><?php echo ($lat && $lng) ? 'Coords: ' . $lat . ', ' . $lng : 'No coords'; ?></div>
            <div class="history-saved">Saved: <?php echo $created;?></div>
        </div>
        <div class="history-actions">
            <a href="#" class="small-btn edit-loc" data-id="<?php echo $id;?>">Edit</a>
            <form method="POST" class="delete-loc-form" data-id="<?php echo $id;?>" style="margin:0">
                <input type="hidden" name="location_id" value="<?php echo $id;?>">
                <button type="submit" name="delete_location" class="small-btn danger">Delete</button>
            </form>
            <?php if (!$is_primary): ?>
                <form method="POST" style="margin:0">
                    <input type="hidden" name="location_id" value="<?php echo $id;?>">
                    <button type="submit" name="set_primary" class="small-btn">Set as primary</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

// AJAX endpoint to fetch more locations
if (isset($_GET['fetch_locations']) && (isset($_GET['ajax']) && $_GET['ajax'] === '1')) {
    $offset = intval($_GET['offset'] ?? 0);
    $limit = 20;
    $out = ['success'=>false,'html'=>'','nextOffset'=>$offset,'hasMore'=>false];
    $q = $mysqli->prepare('SELECT id, name, address, lat, lng, is_primary, created_at FROM user_locations WHERE user_id = ? ORDER BY is_primary DESC, created_at DESC LIMIT ? OFFSET ?');
    if ($q) {
        $q->bind_param('iii', $user_id, $limit, $offset);
        $q->execute();
        $res = $q->get_result();
        $cnt = 0;
        while ($r = $res->fetch_assoc()) {
            $out['html'] .= render_history_item($r);
            $cnt++;
        }
        $q->close();
        $out['success'] = true;
        $out['nextOffset'] = $offset + $cnt;
        $out['hasMore'] = ($totalCount > $out['nextOffset']);
    }
    header('Content-Type: application/json');
    echo json_encode($out);
    exit;
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Hourglass | Find My Bottle</title>
    <link rel="stylesheet" href="assets/css/styles.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        body { font-family: Inter, system-ui, sans-serif; background:#f2f4f7; margin:0; }
        .mobile-wrapper{ max-width:var(--hg-wrapper-max, 440px); width:100%; margin:0 auto; background:#fff; height:100vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 0 30px rgba(0,0,0,0.06) }
        .status-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 1.2rem;
            font-size: 0.8rem;
            font-weight: 600;
            background: #f8fafb;
            border-bottom: 1px solid #f0f2f5;
            flex: 0 0 auto;
        }

        .status-bar-left { color: #0b1c2c; }
        .status-bar-right { display: flex; gap: 0.5rem; }
        .status-icon { width: 14px; height: 14px; display: inline-block; }

        .page-header { display:flex; justify-content:space-between; align-items:center; padding:1rem 1.2rem; background:#f8fafb; border-bottom:1px solid #f0f2f5; flex: 0 0 auto }
        .header-title { font-size:0.95rem; font-weight:600; color:#0b1c2c; margin:0 }
        .header-icon { width:32px; height:32px; border-radius:8px; background:linear-gradient(135deg,#4cc1f2,#1b62a1); display:flex; align-items:center; justify-content:center; color:white; font-size:0.95rem }
        .map-area { background:#e9ecef; height:58vh; position:relative; display:flex; align-items:center; justify-content:center; border-bottom-left-radius:12px; border-bottom-right-radius:12px; overflow:hidden }
        .map-placeholder { width:100%; height:100%; background:linear-gradient(180deg,#eef2f6,#dfe7ee); }
        .marker { position:absolute; transform:translateY(-8px); display:flex; flex-direction:column; align-items:center; }
        .marker-pin { width:56px; height:56px; border-radius:50%; background:linear-gradient(135deg,#6ad1ff,#1b62a1); display:flex; align-items:center; justify-content:center; color:#fff; box-shadow:0 6px 18px rgba(27,98,161,0.18) }
        .marker-label { margin-top:8px; background:rgba(255,255,255,0.95); padding:6px 10px; border-radius:999px; font-size:0.85rem; color:#0b1c2c; box-shadow:0 6px 16px rgba(0,0,0,0.06) }
        .last-updated { position:absolute; left:50%; transform:translateX(-50%); bottom:98px; background:#fff; padding:6px 10px; border-radius:10px; font-size:0.8rem; box-shadow:0 8px 28px rgba(0,0,0,0.08) }
        .location-card { position:absolute; left:16px; bottom:150px; right:16px; background:#fff; border-radius:14px; padding:14px; box-shadow:0 12px 30px rgba(2,6,23,0.09); font-size:0.95rem }
        .location-card .location-row { display:flex; align-items:center; justify-content:space-between; gap:8px }
        .loc-name { font-weight:700; color:#0b1c2c }
        .loc-badge { background:linear-gradient(135deg,#4cc1f2,#1b62a1); color:#fff; padding:4px 8px; border-radius:999px; font-size:0.75rem; font-weight:700 }
        .loc-address { color:#6b7a90; margin-top:6px }
        .loc-coords { color:#94a3b8; margin-top:6px; font-size:0.85rem }
        /* More options menu (styled to match design) */
        .more-menu { position:fixed; left:0; top:0; width:240px; background:#fff; border-radius:12px; box-shadow:0 12px 30px rgba(2,6,23,0.15); display:none; z-index:99999; border:1px solid rgba(2,6,23,0.04); overflow:hidden }
        .more-menu::before { content:''; position:absolute; width:12px; height:12px; background:#fff; transform:rotate(45deg); right:28px; top:-6px; box-shadow:-6px -6px 12px rgba(2,6,23,0.04); }
        .more-menu ul { list-style:none; margin:0; padding:6px 0 }
        .more-menu li { padding:12px 14px; cursor:pointer; display:flex; align-items:center; gap:12px; font-weight:700; color:#0b1c2c }
        .more-menu li .mi { width:28px; height:28px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px; background:rgba(14,76,122,0.04); font-size:14px }
        .more-menu li:hover { background:#fbfdff }
        .more-menu li.critical { color:#c2185b }
        .more-menu li.critical .mi { background:rgba(194,24,91,0.08); color:#c2185b }
        .more-menu li + li { border-top:1px solid #eef2f6 }
        .more-menu li.geofence-on { background: #eaf7ff; color: #176fb3; border-radius:8px }
        .more-menu li.geofence-on .mi { background: rgba(30,120,200,0.12); color: #176fb3 }
        /* Control bar: in-flow pill with two actions */
        .control-bar { position:relative; margin:0.6rem auto; width:100%; max-width:var(--hg-wrapper-max, 440px); display:flex; gap:1rem; padding:10px; box-sizing:border-box; align-items:center; justify-content:center }
        .control-bar .btn { flex:0 1 auto; padding:0.95rem 1.4rem; border-radius:28px; font-weight:800; border:none; font-size:1rem }
        .control-bar .btn.btn-primary { flex:1 1 auto; background:linear-gradient(135deg,#2ec0ff,#2e8bff); color:#fff; box-shadow:0 12px 30px rgba(46,139,255,0.18) }
        .control-bar .btn.btn-outline { background:#fff; color:#0b1c2c; font-weight:800; border:1px solid #e6eef7; box-shadow:0 8px 24px rgba(2,6,23,0.04); transition:all 0.15s ease }
        .control-bar .btn.btn-outline:hover { background:#f8fbff; transform:translateY(-2px); box-shadow:0 14px 36px rgba(2,6,23,0.06) }
        /* Make the Update Location button more prominent */
        #updateLocBtn { padding-left:1.25rem; padding-right:1.25rem; font-weight:900; letter-spacing:0.2px }

        /* Navigator styles are centralized in assets/css/styles.css - page-level duplicates removed */

        /* Location summary panel (fills space above fixed navigator) */
        .location-summary { max-width:var(--hg-wrapper-max, 440px); margin:0.6rem auto; background:#fff; border-radius:12px; padding:12px; box-shadow:0 12px 30px rgba(2,6,23,0.06); display:flex; gap:12px; align-items:flex-start; min-height:110px }
        .location-summary .ls-left, .location-summary .ls-right { flex:1 }
        .location-summary .ls-title { font-weight:800; color:#0b1c2c; margin-bottom:6px }
        .location-summary .ls-name { font-weight:700; font-size:1rem; color:#0b1c2c }
        .location-summary .ls-address, .location-summary .ls-coords, .location-summary .ls-updated { color:#6b7a90; font-size:0.9rem; margin-top:4px }
        .location-summary .ls-actions { margin-top:10px; display:flex; gap:8px }
        .location-summary .small-btn { padding:8px 12px; border-radius:10px; border:1px solid #e0e7f1; background:#fff; color:#0b1c2c; font-weight:700 }
        .ls-right .status-row { display:flex; justify-content:space-between; align-items:center }
        .status-label { color:#6b7a90; font-weight:700 }
        .status-value { font-weight:800; color:#0b1c2c }
        .progress { height:8px; background:#eef6ff; border-radius:999px; overflow:hidden; margin-top:6px }
        .progress-fill { height:100%; background:linear-gradient(90deg,#2ecc71,#1b9b4a); border-radius:999px }
        .progress-fill.water { background:linear-gradient(90deg,#2e86ff,#1b62a1) }
        .gf-row { display:flex; justify-content:space-between; margin-top:10px; color:#6b7a90; font-weight:700 }

        /* Info floating button and popup */
        .info-button { position: absolute; right: 18px; bottom: 100px; width:48px; height:48px; border-radius:50%; background:#1778d4; color:#fff; display:flex; align-items:center; justify-content:center; font-size:18px; border:none; box-shadow:0 12px 30px rgba(23,120,212,0.18); cursor:pointer; z-index:99998 }
        .info-button:active { transform:translateY(1px) }
        .info-popup { position:fixed; width:320px; max-width:92vw; background:#fff; border-radius:12px; box-shadow:0 18px 40px rgba(2,6,23,0.18); padding:14px; z-index:99999; border:1px solid rgba(2,6,23,0.05) }
        .info-popup .ip-header { display:flex; justify-content:space-between; align-items:center; gap:12px }
        .ip-title { font-weight:800; color:#0b1c2c }
        .ip-sub { color:#6b7a90; font-size:0.9rem }
        .ip-row { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-top:10px }
        .ip-label { color:#6b7a90; font-size:0.85rem }
        .bar { height:8px; border-radius:999px; background:#e6f3ff; overflow:hidden }
        .bar-fill { height:100%; border-radius:999px }
        .close-x { background:transparent; border:none; font-size:18px; cursor:pointer; color:#6b7a90 }

        /* Location history / manage UI improvements */
        .manage-header { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:1rem }
        .back-btn { padding:8px 12px; border-radius:10px; border:1px solid #e6eef7; background:#fff; color:#0b1c2c; text-decoration:none; font-weight:700 }
        .history-list { display:flex; flex-direction:column; gap:10px }
        .history-item { display:flex; justify-content:space-between; gap:12px; padding:12px; border-radius:10px; background:#fff; border:1px solid #eef2f6; align-items:flex-start }
        .history-main { flex:1 }
        .history-name { font-weight:800; color:#0b1c2c; margin-bottom:6px }
        .history-address { color:#6b7a90; font-size:0.95rem; margin-bottom:6px }
        .history-coords { color:#94a3b8; font-size:0.85rem; margin-bottom:6px }
        .history-saved { color:#94a3b8; font-size:0.8rem }
        .history-actions { display:flex; flex-direction:column; gap:6px; align-items:flex-end }
        .small-btn { padding:6px 10px; border-radius:8px; border:1px solid #e0e7f1; background:#fff; color:#0b1c2c; text-decoration:none; font-weight:700 }
        .small-btn.danger { border-color:#f5c6cb; color:#c2185b }

        /* Ensure page-content scrolls properly */
        .page-content {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto !important;
            overflow-x: hidden;
            -webkit-overflow-scrolling: touch;
            padding-bottom: 110px;
        }
    </style>

    <script>
        window.addEventListener('load', function(){
            const pc = document.querySelector('.page-content');
            if (pc) {
                const isScrollable = pc.scrollHeight > pc.clientHeight;
                console.log('Page content debug:', {
                    hasNoScroll: pc.classList.contains('no-scroll'),
                    scrollHeight: pc.scrollHeight,
                    clientHeight: pc.clientHeight,
                    isScrollable: isScrollable,
                    overflow: window.getComputedStyle(pc).overflow
                });
            }
        });
    </script>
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
            <h1 class="header-title">Find My Bottle</h1>
            <div style="display:flex;align-items:center;gap:8px;">
                <div class="header-icon" title="Location">📍</div>
            </div>
        </div>

        <div class="page-content" style="flex: 1 1 auto; min-height: 0; overflow-y: auto !important; overflow-x: hidden; -webkit-overflow-scrolling: touch; padding-bottom: 110px;">
        <?php if (!isset($_GET['manage'])): ?>
            <div class="map-summary-grid hg-stackable-grid">
                <div class="map-column hg-grid-primary">
                    <div class="map-area">
                        <div id="map" style="width:100%;height:100%"></div>
                        <button id="infoBtn" class="info-button" aria-label="Show bottle details">i</button>
                        <div class="last-updated" id="lastUpdated">Last updated: <?php echo $last_updated_text; ?></div>

                        <div class="location-card" id="locationDetails" aria-live="polite">
                            <div class="location-row">
                                <div class="loc-name" id="locName"><?php echo $primary_name ? htmlspecialchars($primary_name) : '<em>No primary set</em>'; ?></div>
                                <?php if ($primary_is_primary): ?>
                                    <div class="loc-badge">Primary</div>
                                <?php endif; ?>
                            </div>
                            <div class="loc-address" id="locAddress"><?php echo $primary_address ? htmlspecialchars($primary_address) : ''; ?></div>
                            <div class="loc-coords" id="locCoords"><?php echo ($primary_lat && $primary_lng) ? 'Coords: ' . htmlspecialchars($primary_lat) . ', ' . htmlspecialchars($primary_lng) : ''; ?></div>
                            <div style="margin-top:8px;display:flex;gap:8px;align-items:center;justify-content:space-between">
                                <div style="display:flex;gap:8px;align-items:center">
                                    <!-- Manage removed per user request -->
                                    <button type="button" class="more-toggle btn btn-outline" style="padding:6px 10px;border-radius:8px">More</button>
                                </div>
                                <div style="text-align:right">
                                    <span style="font-size:0.85rem;color:#6b7a90">Last: <?php echo $last_updated_text; ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="more-menu" id="moreMenu" role="menu" aria-hidden="true">
                            <ul>
                                <li id="shareLocation"><span class="mi">🔗</span><span>Share Location</span></li>
                                <li id="sosAlert" class="critical"><span class="mi">❗</span><span>SOS Alert</span></li>
                                <li id="setGeofence" <?php echo $geofence ? 'class="geofence-on" data-radius="' . intval($geofence['radius_m']) . '"' : ''; ?>><span class="mi">📍</span><span><?php echo $geofence ? 'Geofence On' : 'Set Geofence'; ?></span></li>
                            </ul>
                        </div>
                    </div>

                    <div class="control-bar">
                        <button type="button" class="more-toggle btn btn-primary" aria-label="More Options">More Options</button>
                        <button id="updateLocBtn" class="btn btn-outline">Update Location</button>
                    </div>
                </div>

                <!-- Summary panel that occupies the space above the navigator -->
                <div class="summary-column hg-grid-secondary">
                    <div class="location-summary">
                        <div class="ls-left">
                            <div class="ls-title">Location Details</div>
                            <div class="ls-name"><?php echo $primary_name ? htmlspecialchars($primary_name) : '<em>No primary set</em>'; ?></div>
                            <div class="ls-address"><?php echo $primary_address ? htmlspecialchars($primary_address) : ''; ?></div>
                            <div class="ls-coords"><?php echo ($primary_lat && $primary_lng) ? 'Coords: ' . htmlspecialchars($primary_lat) . ', ' . htmlspecialchars($primary_lng) : 'Coordinates not available'; ?></div>
                            <div class="ls-updated">Last updated: <?php echo $last_updated_text; ?></div>
                            <div class="ls-actions">
                                <!-- Manage removed per user request -->
                                <button id="shareBtn" class="small-btn">Share</button>
                            </div>
                        </div>

                        <div class="ls-right">
                            <div class="ls-title">Bottle Status</div>
                            <div class="status-row">
                                <div class="status-label">Battery</div>
                                <div class="status-value">87%</div>
                            </div>
                            <div class="progress"><div class="progress-fill" style="width:87%"></div></div>

                            <div class="status-row" style="margin-top:8px">
                                <div class="status-label">Water</div>
                                <div class="status-value">850ml</div>
                            </div>
                            <div class="progress"><div class="progress-fill water" style="width:85%"></div></div>

                            <div class="gf-row">
                                <div class="status-label">Geofence</div>
                                <div class="status-value"><?php echo $geofence ? intval($geofence['radius_m']) . ' m' : 'Off'; ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
            <script>
                // primary data from server
                const primaryId = <?php echo $primary ? intval($primary['id']) : 'null'; ?>;
                const primaryName = <?php echo json_encode($primary['name'] ?? null); ?>;
                const primaryAddress = <?php echo json_encode($primary['address'] ?? null); ?>;
                const primaryLat = <?php echo $primary && $primary['lat'] !== null ? json_encode((float)$primary['lat']) : 'null'; ?>;
                const primaryLng = <?php echo $primary && $primary['lng'] !== null ? json_encode((float)$primary['lng']) : 'null'; ?>;
                const primaryUpdated = <?php echo json_encode($primary['created_at'] ?? null); ?>;
                const primaryRaw = <?php echo json_encode($primary ?? null); ?>;

                // Initialize map
                (function(){
                    const defaultCenter = [14.5995, 120.9842]; // Manila fallback
                    const center = (primaryLat !== null && primaryLng !== null) ? [primaryLat, primaryLng] : defaultCenter;
                    const map = L.map('map', { zoomControl: true }).setView(center, primaryLat !== null ? 15 : 12);
                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        maxZoom: 19,
                        attribution: '&copy; OpenStreetMap contributors'
                    }).addTo(map);

                    const markerIcon = L.divIcon({
                        className: 'hourglass-marker',
                        html: '<div style="width:40px;height:40px;border-radius:50%;background:linear-gradient(135deg,#6ad1ff,#1b62a1);display:flex;align-items:center;justify-content:center;color:#fff;font-size:18px">📍</div>',
                        iconSize: [40,40],
                        iconAnchor: [20,40]
                    });

                    let marker = L.marker(center, { icon: markerIcon, draggable: false }).addTo(map);
                    marker.bindPopup(primaryName || 'Primary Location').openPopup();

                    function setLastUpdated(ts) {
                        const el = document.getElementById('lastUpdated');
                        if (!el) return;
                        el.textContent = ts ? ('Last updated: ' + ts) : 'Last updated: Just now';
                    }

                    function setLocationDetails(loc) {
                        const nameEl = document.getElementById('locName');
                        const addrEl = document.getElementById('locAddress');
                        const coordsEl = document.getElementById('locCoords');
                        if (!nameEl) return;
                        if (!loc) {
                            nameEl.innerHTML = '<em>No primary set</em>';
                            if (addrEl) addrEl.textContent = '';
                            if (coordsEl) coordsEl.textContent = '';
                            return;
                        }
                        nameEl.textContent = loc.name || 'Primary Location';
                        if (addrEl) addrEl.textContent = loc.address || '';
                        if (coordsEl) coordsEl.textContent = (loc.lat && loc.lng) ? ('Coords: ' + parseFloat(loc.lat).toFixed(6) + ', ' + parseFloat(loc.lng).toFixed(6)) : '';
                        setLastUpdated(loc.created_at || primaryUpdated || null);
                    }

                    setLastUpdated(primaryUpdated);
                    setLocationDetails(primaryRaw);

                    // More options menu handling (attach to all toggles)
                    const moreToggles = Array.from(document.querySelectorAll('.more-toggle'));
                    const moreMenu = document.getElementById('moreMenu');
                    if (moreToggles.length && moreMenu) {
                        // Move the menu element to the document body so it's not clipped
                        // by any transformed/overflowing container (maps often create those).
                        try { document.body.appendChild(moreMenu); } catch (e) {}
                        moreToggles.forEach(function(btn){
                            btn.addEventListener('click', function(e){
                                e.stopPropagation();
                                const shown = moreMenu.style.display === 'block';
                                if (shown) {
                                    moreMenu.style.display = 'none';
                                    moreMenu.setAttribute('aria-hidden', 'true');
                                    return;
                                }
                                // position the menu near the clicked button
                                moreMenu.style.display = 'block';
                                moreMenu.setAttribute('aria-hidden', 'false');
                                const btnRect = e.currentTarget.getBoundingClientRect();
                                const menuRect = moreMenu.getBoundingClientRect();
                                const left = Math.max(12, btnRect.right - menuRect.width + window.scrollX);
                                const top = Math.max(12, btnRect.top + window.scrollY - menuRect.height - 8);
                                moreMenu.style.left = left + 'px';
                                moreMenu.style.top = top + 'px';
                            });
                        });

                        // hide when clicking outside (consider clicks inside toggle elements)
                        document.addEventListener('click', function(e){
                            const clickedInsideToggle = moreToggles.some(t => t.contains(e.target));
                            if (!moreMenu.contains(e.target) && !clickedInsideToggle) {
                                moreMenu.style.display = 'none';
                                moreMenu.setAttribute('aria-hidden', 'true');
                            }
                        });
                    }

                    // Share Location
                    document.getElementById('shareLocation')?.addEventListener('click', function(){
                        const text = primaryLat && primaryLng ? `https://maps.google.com/?q=${primaryLat},${primaryLng}` : window.location.href;
                        if (navigator.clipboard && window.isSecureContext) {
                            navigator.clipboard.writeText(text).then(()=> alert('Location copied to clipboard'));
                        } else {
                            prompt('Copy this link', text);
                        }
                    });

                    // wire the in-page Share button (summary panel) to the same behavior
                    document.getElementById('shareBtn')?.addEventListener('click', function(){
                        const el = document.getElementById('shareLocation');
                        if (el) el.click();
                    });

                    // SOS Alert
                    document.getElementById('sosAlert')?.addEventListener('click', function(){
                        if (!confirm('Trigger SOS alert? This will notify your configured contacts.')) return;
                        const fd = new FormData(); fd.append('sos_alert','1'); fd.append('ajax','1');
                        fetch('location.php', { method:'POST', body:fd }).then(r=>r.json()).then(j=>{ alert(j.message || 'SOS triggered'); }).catch(()=>alert('Failed to send SOS'));
                    });

                    // Set Geofence (toggle visual 'On' state on success)
                    document.getElementById('setGeofence')?.addEventListener('click', function(){
                        if (!primaryId) { alert('No primary location set.'); return; }
                        const current = this;
                        const existingRadius = parseInt(current.getAttribute('data-radius') || '<?php echo $geofence ? intval($geofence['radius_m']) : 0; ?>', 10) || 0;
                        const val = prompt('Enter geofence radius in meters (e.g. 100):', existingRadius || '<?php echo $geofence ? intval($geofence['radius_m']) : 100; ?>');
                        if (!val) return;
                        const radius = parseInt(val,10);
                        if (isNaN(radius) || radius <= 0) { alert('Invalid radius'); return; }
                        const fd = new FormData(); fd.append('save_geofence','1'); fd.append('ajax','1'); fd.append('location_id', primaryId); fd.append('radius_m', radius);
                        fetch('location.php',{ method:'POST', body:fd }).then(r=>r.json()).then(j=>{
                            if (j && j.success) {
                                // update UI: mark as on and show radius
                                current.classList.add('geofence-on');
                                current.setAttribute('data-radius', radius);
                                current.innerHTML = '<span class="mi">📍</span><span>Geofence On</span>';
                                alert('Geofence saved');
                            } else {
                                alert('Could not save geofence');
                            }
                        }).catch(()=>alert('Could not save geofence'));
                    });

                    // Info button + popup for bottle details
                    (function(){
                        // create popup element and append to body so it's not clipped
                        const popup = document.createElement('div');
                        popup.id = 'infoPopup';
                        popup.className = 'info-popup';
                        popup.style.display = 'none';
                        popup.setAttribute('aria-hidden','true');
                        document.body.appendChild(popup);

                        function renderPopup(loc){
                            const lat = loc && loc.lat ? parseFloat(loc.lat).toFixed(6) : '—';
                            const lng = loc && loc.lng ? parseFloat(loc.lng).toFixed(6) : '—';
                            const updated = loc && loc.created_at ? loc.created_at : (primaryUpdated || 'Just now');
                            // Placeholder sensor values — replace with real values when available
                            const batteryPct = (loc && loc.battery_pct) ? loc.battery_pct : 87;
                            const waterLevel = (loc && loc.water_ml) ? loc.water_ml : 850;
                            const temp = (loc && loc.temp_c) ? loc.temp_c : 8;

                            popup.innerHTML = `
                                <div class="ip-header">
                                    <div>
                                        <div class="ip-title">Hourglass Bottle</div>
                                        <div class="ip-sub">Pro V2 · Connected</div>
                                    </div>
                                    <button class="close-x" aria-label="Close">×</button>
                                </div>
                                <div class="ip-row">
                                    <div class="ip-label">Battery:</div>
                                    <div style="flex:1;margin-left:12px">
                                        <div class="bar"><div class="bar-fill" style="width:${batteryPct}%;background:linear-gradient(90deg,#2ecc71,#1b9b4a)"></div></div>
                                    </div>
                                    <div style="width:36px;text-align:right;font-weight:700;color:#0b1c2c">${batteryPct}%</div>
                                </div>
                                <div class="ip-row">
                                    <div class="ip-label">Water Level:</div>
                                    <div style="flex:1;margin-left:12px">
                                        <div class="bar"><div class="bar-fill" style="width:${Math.min(100, (waterLevel/1000)*100)}%;background:linear-gradient(90deg,#2e86ff,#1b62a1)"></div></div>
                                    </div>
                                    <div style="width:56px;text-align:right;font-weight:700;color:#0b1c2c">${waterLevel}ml</div>
                                </div>
                                <div class="ip-row">
                                    <div class="ip-label">Temperature:</div>
                                    <div style="flex:1;margin-left:12px;color:#0b1c2c;font-weight:700">${temp}°C</div>
                                </div>
                                <div style="margin-top:10px;color:#94a3b8;font-size:0.9rem">Coordinates: ${lat}, ${lng}</div>
                                <div style="margin-top:6px;color:#94a3b8;font-size:0.85rem">Last updated: ${updated}</div>
                            `;

                            // close handler
                            popup.querySelector('.close-x')?.addEventListener('click', function(){ hidePopup(); });
                        }

                        function showPopupNearBtn(btn){
                            const btnRect = btn.getBoundingClientRect();
                            popup.style.display = 'block';
                            popup.setAttribute('aria-hidden','false');
                            // render current primary data
                            renderPopup(primaryRaw || {});
                            // position above the button by default
                            const px = Math.min(window.innerWidth - 12 - popup.offsetWidth, Math.max(12, btnRect.right - popup.offsetWidth + window.scrollX));
                            const py = Math.max(12, btnRect.top + window.scrollY - popup.offsetHeight - 12);
                            popup.style.left = px + 'px';
                            popup.style.top = py + 'px';
                        }

                        function hidePopup(){
                            popup.style.display = 'none';
                            popup.setAttribute('aria-hidden','true');
                        }

                        const infoBtn = document.getElementById('infoBtn');
                        if (infoBtn) {
                            infoBtn.addEventListener('click', function(e){
                                e.stopPropagation();
                                const isShown = popup.style.display === 'block';
                                if (isShown) { hidePopup(); return; }
                                showPopupNearBtn(infoBtn);
                            });
                            // hide on outside click
                            document.addEventListener('click', function(ev){
                                const popupEl = document.getElementById('infoPopup');
                                if (popupEl && popupEl.style.display === 'block' && !popupEl.contains(ev.target) && !infoBtn.contains(ev.target)) {
                                    hidePopup();
                                }
                            });
                            // reposition on resize/scroll
                            window.addEventListener('resize', function(){ if (document.getElementById('infoPopup')?.style.display === 'block') showPopupNearBtn(infoBtn); });
                            window.addEventListener('scroll', function(){ if (document.getElementById('infoPopup')?.style.display === 'block') showPopupNearBtn(infoBtn); });
                        }
                    })();

                    // Update Location button -> use geolocation then AJAX-save and update marker
                    const updateBtn = document.getElementById('updateLocBtn');
                    updateBtn.addEventListener('click', function(){
                        const btn = this;
                        if (!navigator.geolocation) { alert('Geolocation not supported'); return; }
                        if (!primaryId) { alert('No primary location set. Use More Options to add one first.'); return; }
                        btn.disabled = true; btn.textContent = 'Updating...';
                        navigator.geolocation.getCurrentPosition(function(pos){
                            const lat = pos.coords.latitude; const lng = pos.coords.longitude;
                            const fd = new FormData();
                            fd.append('save_location','1');
                            fd.append('ajax','1');
                            fd.append('edit_id', primaryId);
                            fd.append('name', primaryName);
                            fd.append('address', primaryAddress);
                            fd.append('lat', lat);
                            fd.append('lng', lng);

                            fetch('location.php', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
                                if (!data || !data.success) {
                                    alert('Update failed: ' + (data?.message || 'unknown'));
                                    btn.disabled = false; btn.textContent = 'Update Location';
                                    return;
                                }
                                const loc = data.location;
                                marker.setLatLng([parseFloat(loc.lat), parseFloat(loc.lng)]);
                                marker.setPopupContent(loc.name || 'Primary Location');
                                map.setView([parseFloat(loc.lat), parseFloat(loc.lng)], 15);
                                setLocationDetails(loc);
                                btn.disabled = false; btn.textContent = 'Updated';
                                setTimeout(()=>{ btn.textContent = 'Update Location'; }, 1200);
                            }).catch(err => {
                                alert('Update failed');
                                btn.disabled = false; btn.textContent = 'Update Location';
                            });
                        }, function(err){
                            alert('Could not get location: ' + err.message);
                            btn.disabled = false; btn.textContent = 'Update Location';
                        }, { enableHighAccuracy: true, timeout: 10000 });
                    });

                    // Update primary from GPS inside manage view
                    const updatePrimaryBtn = document.getElementById('updatePrimaryGPS');
                    if (updatePrimaryBtn) {
                        updatePrimaryBtn.addEventListener('click', function(){
                            const btn = this;
                            if (!navigator.geolocation) { alert('Geolocation not supported'); return; }
                            if (!primaryId) { alert('No primary location set. Add one first.'); return; }
                            btn.disabled = true; btn.textContent = 'Updating...';
                            navigator.geolocation.getCurrentPosition(function(pos){
                                const lat = pos.coords.latitude; const lng = pos.coords.longitude;
                                const fd = new FormData();
                                fd.append('save_location','1');
                                fd.append('ajax','1');
                                fd.append('edit_id', primaryId);
                                fd.append('name', primaryName || 'Primary Location');
                                fd.append('address', primaryAddress || '');
                                fd.append('lat', lat);
                                fd.append('lng', lng);

                                fetch('location.php', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
                                    if (!data || !data.success) {
                                        alert('Update failed: ' + (data?.message || 'unknown'));
                                        btn.disabled = false; btn.textContent = 'Update primary from GPS';
                                        return;
                                    }
                                    const loc = data.location;
                                    // update marker and details if map present
                                    try {
                                        marker.setLatLng([parseFloat(loc.lat), parseFloat(loc.lng)]);
                                        marker.setPopupContent(loc.name || 'Primary Location');
                                        map.setView([parseFloat(loc.lat), parseFloat(loc.lng)], 15);
                                    } catch(e) {}
                                    setLocationDetails(loc);
                                    btn.disabled = false; btn.textContent = 'Updated';
                                    setTimeout(()=>{ btn.textContent = 'Update primary from GPS'; }, 1200);
                                }).catch(err => {
                                    alert('Update failed');
                                    btn.disabled = false; btn.textContent = 'Update primary from GPS';
                                });
                            }, function(err){
                                alert('Could not get location: ' + err.message);
                                btn.disabled = false; btn.textContent = 'Update primary from GPS';
                            }, { enableHighAccuracy: true, timeout: 10000 });
                        });
                    }
                })();
            </script>
            <script src="assets/js/script.js"></script>

        <?php else: ?>
            <!-- Manage UI (previous manage UI) -->
            <div style="padding:1rem">
                <?php if ($error === 'success'): ?>
                    <div style="background:rgba(76,193,242,0.08); padding:0.8rem; border-radius:10px; color:#1b62a1; margin-bottom:1rem">Saved.</div>
                <?php elseif ($error): ?>
                    <div style="background:#fce8ee; padding:0.8rem; border-radius:10px; color:#c2185b; margin-bottom:1rem"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <div class="manage-header">
                    <div>
                        <h3 style="margin:0 0 0.6rem 0">Bottle location details</h3>
                        <div style="background:#fff;border:1px solid #eef2f6;padding:0.8rem;border-radius:10px;margin-bottom:0.8rem">
                            <div style="display:flex;justify-content:space-between;align-items:center">
                                <div>
                                    <div style="font-weight:700"><?php echo $primary ? htmlspecialchars($primary['name']) : '<em>No primary location set</em>'; ?></div>
                                    <div style="color:#6b7a90;font-size:0.9rem"><?php echo $primary ? htmlspecialchars($primary['address']) : ''; ?></div>
                                </div>
                                <div style="text-align:right">
                                    <div style="font-size:0.85rem;color:#6b7a90"><?php echo $primary ? 'Last updated: ' . htmlspecialchars($primary['created_at']) : ''; ?></div>
                                    <?php if ($primary): ?>
                                        <form method="POST" style="margin-top:8px">
                                            <input type="hidden" name="edit_id" value="<?php echo $primary['id']; ?>">
                                            <button type="button" id="updatePrimaryGPS" class="btn btn-outline" style="padding:6px 10px;border-radius:8px">Update primary from GPS</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div style="text-align:right">
                        <!-- Back button removed; navigator available at bottom -->
                    </div>
                </div>

                <h3 style="margin:0 0 0.6rem 0">Location history</h3>
                <?php if (!empty($locations)): ?>
                    <div style="font-size:0.9rem;color:#6b7a90;margin-bottom:0.6rem">
                        <?php if (!($showAll ?? false)): ?>
                            Showing latest 20 locations
                        <?php else: ?>
                            Showing all locations
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if (empty($locations)): ?>
                    <div style="color:#6b7a90;padding:1rem 0">No saved locations yet.</div>
                <?php else: ?>
                    <div class="history-list" id="historyList">
                    <?php foreach ($locations as $loc): ?>
                        <?php echo render_history_item($loc); ?>
                    <?php endforeach; ?>
                    </div>
                    <?php if (!$showAll && $totalCount > count($locations)): ?>
                        <div style="text-align:center;margin-top:12px">
                            <button id="loadMoreBtn" data-offset="<?php echo count($locations); ?>" class="small-btn">Load more</button>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <div style="margin-top:1rem" class="add-location">
                    <h3 style="margin:0 0 0.6rem 0" id="formTitle"><?php echo $edit_id ? 'Edit Location' : 'Add Location'; ?></h3>
                    <form method="POST" id="locationForm">
                        <input type="hidden" name="edit_id" id="editIdInput" value="<?php echo $edit_id; ?>">
                        <div style="margin-bottom:0.6rem"><input id="locNameInput" name="name" class="form-input" placeholder="Name (Home, Work)" value="<?php echo htmlspecialchars($edit_name); ?>"></div>
                        <div style="margin-bottom:0.6rem"><input id="locAddressInput" name="address" class="form-input" placeholder="Address" value="<?php echo htmlspecialchars($edit_address); ?>"></div>
                        <div style="display:flex;gap:0.6rem;margin-bottom:0.6rem" class="form-row">
                            <input id="locLatInput" class="form-input" name="lat" placeholder="Latitude" value="<?php echo htmlspecialchars($edit_lat); ?>">
                            <input id="locLngInput" class="form-input" name="lng" placeholder="Longitude" value="<?php echo htmlspecialchars($edit_lng); ?>">
                        </div>
                        <div style="display:flex;gap:0.6rem;align-items:center">
                            <button type="button" id="useMyLocationManage" style="padding:8px;border-radius:8px;border:1px solid #e0e7f1;background:#fff">Use my location</button>
                            <button type="submit" id="saveLocationBtn" name="save_location" style="padding:8px;border-radius:8px;background:linear-gradient(135deg,#4cc1f2,#1b62a1);color:#fff;border:none"><?php echo $edit_id ? 'Update' : 'Save'; ?></button>
                        </div>
                    </form>
                </div>
            </div>

            <script>
                document.getElementById('useMyLocationManage')?.addEventListener('click', function(){
                    const btn = this; btn.textContent = 'Getting...';
                    if (!navigator.geolocation) { alert('Geolocation not supported'); btn.textContent = 'Use my location'; return; }
                    navigator.geolocation.getCurrentPosition(function(pos){
                        document.querySelector('input[name="lat"]').value = pos.coords.latitude.toFixed(6);
                        document.querySelector('input[name="lng"]').value = pos.coords.longitude.toFixed(6);
                        btn.textContent = 'Use my location';
                    }, function(err){ alert('Could not get location: '+err.message); btn.textContent = 'Use my location'; }, { enableHighAccuracy:true, timeout:8000 });
                });
            </script>

            <script>
                // Handle Edit in-place and AJAX Delete for manage view
                (function(){
                    // Prefill form when Edit clicked
                    document.querySelectorAll('.edit-loc').forEach(function(el){
                        el.addEventListener('click', function(e){
                            e.preventDefault();
                            const id = this.getAttribute('data-id');
                            const item = this.closest('.history-item');
                            if (!item) return;
                            const name = item.getAttribute('data-name') || '';
                            const address = item.getAttribute('data-address') || '';
                            const lat = item.getAttribute('data-lat') || '';
                            const lng = item.getAttribute('data-lng') || '';
                            // fill form
                            document.getElementById('locNameInput').value = name;
                            document.getElementById('locAddressInput').value = address;
                            document.getElementById('locLatInput').value = lat;
                            document.getElementById('locLngInput').value = lng;
                            document.getElementById('editIdInput').value = id;
                            // update form title and button
                            const title = document.getElementById('formTitle'); if (title) title.textContent = 'Edit Location';
                            const btn = document.getElementById('saveLocationBtn'); if (btn) btn.textContent = 'Update';
                            // scroll to form
                            document.getElementById('locationForm')?.scrollIntoView({behavior:'smooth', block:'center'});
                        });
                    });

                    // AJAX delete
                    document.querySelectorAll('.delete-loc-form').forEach(function(frm){
                        frm.addEventListener('submit', function(e){
                            e.preventDefault();
                            if (!confirm('Delete this location?')) return;
                            const form = this;
                            const fd = new FormData(form);
                            fd.append('ajax','1');
                            fetch('location.php', { method: 'POST', body: fd }).then(r => r.json()).then(j => {
                                if (j && j.success) {
                                    // remove the item from DOM
                                    const id = form.getAttribute('data-id');
                                    const el = document.querySelector('.history-item[data-id="' + id + '"]');
                                    if (el) el.remove();
                                } else {
                                    alert('Could not delete location');
                                }
                            }).catch(()=> alert('Delete failed'));
                        });
                    });
                })();
            </script>

            </div>
        <?php endif; ?>

        <!-- Shared bottom navigator (renders on both map and manage views) -->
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
        // Additional debug info and live sensor hookup
        window.addEventListener('DOMContentLoaded', function(){
            // SSE removed from this page; temperature UI moved to dashboard bottom pill.

            const pc = document.querySelector('.page-content');
            const isManageMode = !pc || pc.classList && pc.classList.contains('no-scroll') ? false : true;
            const url = new URL(window.location);
            const hasManageParam = url.searchParams.has('manage');
            console.log('Location Page Debug:', {
                manageParam: hasManageParam,
                noScrollClass: !!(pc && pc.classList && pc.classList.contains('no-scroll')),
                shouldScroll: isManageMode,
                contentHeight: pc ? pc.scrollHeight : 0,
                viewportHeight: pc ? pc.clientHeight : 0,
                canScroll: pc ? (pc.scrollHeight > pc.clientHeight) : false
            });
        });
    </script>
</body>
</html>
