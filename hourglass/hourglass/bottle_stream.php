<?php
require_once __DIR__ . '/config.php';

// Require user session
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo "Access denied\n";
    exit;
}

$user_id = intval($_SESSION['user_id']);

// Allow other requests to use the session while this stream runs
session_write_close();

// Long-running script
set_time_limit(0);
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');

function sendEvent($data) {
    echo "data: " . json_encode($data) . "\n\n";
    @ob_flush();
    @flush();
}

$temp_file = __DIR__ . '/bottle_temp_' . $user_id . '.txt';
$water_file = __DIR__ . '/bottle_water_' . $user_id . '.txt';

// initial send
while (true) {
    // read/calculate temperature
    if (file_exists($temp_file)) {
        $tv = floatval(@file_get_contents($temp_file));
    } else {
        $tv = 22.0;
    }
    // simulate small drift
    $drift = (rand(-25,25) / 10.0);
    $tv = round($tv + $drift, 1);
    $tv = max(-10.0, min(90.0, $tv));
    @file_put_contents($temp_file, (string)$tv);

    // water level
    if (file_exists($water_file)) {
        $wv = intval(@file_get_contents($water_file));
    } else {
        $wv = 100;
        @file_put_contents($water_file, '100');
    }

    $temp_status = 'ok';
    if ($tv <= floatval(BOTTLE_TEMP_MIN_SAFE)) $temp_status = 'cold';
    if ($tv >= floatval(BOTTLE_TEMP_MAX_SAFE)) $temp_status = 'hot';

    $payload = [
        'temperature' => $tv,
        'temp_status' => $temp_status,
        'temp_min_safe' => floatval(BOTTLE_TEMP_MIN_SAFE),
        'temp_max_safe' => floatval(BOTTLE_TEMP_MAX_SAFE),
        'water_level' => $wv,
        'timestamp' => date('c')
    ];

    sendEvent($payload);

    // Sleep then continue
    sleep(3);
}

?>
