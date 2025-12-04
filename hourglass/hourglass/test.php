<?php
echo "PHP is working!<br>";
echo "Current path: " . __DIR__ . "<br>";
echo "Session status: " . (session_status() === PHP_SESSION_ACTIVE ? "Active" : "Not active") . "<br>";

// Try to include config
try {
    require_once __DIR__ . '/config.php';
    echo "Config loaded successfully<br>";
    
    // Test database
    $result = $mysqli->query("SELECT 1");
    echo "Database connection successful<br>";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "<br>";
}
?>
