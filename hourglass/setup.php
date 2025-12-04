<?php
/**
 * Setup script for Hourglass Database
 * This script helps you configure your database connection
 */

echo "=== Hourglass Database Setup ===\n\n";

// Try to connect with no password
echo "Attempting to connect to MySQL without password...\n";
$mysqli = @new mysqli('localhost', 'root', '');

if ($mysqli->connect_error) {
    echo "❌ Connection failed (no password): " . $mysqli->connect_error . "\n";
    
    // Try common XAMPP passwords
    $passwords = ['password', 'root', 'xampp', '123456'];
    
    foreach ($passwords as $pass) {
        echo "\nTrying password: '$pass'...\n";
        $mysqli = @new mysqli('localhost', 'root', $pass);
        
        if (!$mysqli->connect_error) {
            echo "✅ Connected successfully with password: '$pass'\n";
            echo "\nUpdate your config.php with:\n";
            echo "\$db_pass = '$pass';\n";
            break;
        }
    }
} else {
    echo "✅ Connected successfully (no password required)\n";
    echo "Your config.php is correct!\n";
}

if (!$mysqli->connect_error) {
    echo "\n--- Creating Database ---\n";
    
    // Read and execute schema
    $schema = file_get_contents(__DIR__ . '/hourglass_schema.sql');
    
    // Execute each statement
    $statements = array_filter(array_map('trim', explode(';', $schema)));
    
    foreach ($statements as $statement) {
        if (!empty($statement)) {
            if ($mysqli->query($statement)) {
                echo "✅ " . substr($statement, 0, 50) . "...\n";
            } else {
                echo "⚠️  " . substr($statement, 0, 50) . "...\n";
                echo "   Error: " . $mysqli->error . "\n";
            }
        }
    }
    
    echo "\n✅ Setup complete!\n";
    $mysqli->close();
}
?>
