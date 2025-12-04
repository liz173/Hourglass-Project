<?php
require 'config.php';

$result = $mysqli->query('SELECT id, email, name, password FROM users LIMIT 10');
if ($result) {
    echo "Users in database:\n";
    while($row = $result->fetch_assoc()) {
        echo "ID: " . $row['id'] . " | Email: " . $row['email'] . " | Name: " . $row['name'] . " | Pass hash length: " . strlen($row['password']) . "\n";
    }
} else {
    echo "Query error: " . $mysqli->error;
}
?>
