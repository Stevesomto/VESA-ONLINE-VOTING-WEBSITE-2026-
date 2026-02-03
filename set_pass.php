<?php
require 'db_connect.php';

// We are forcing the password to be 'stephen2026'
$password = 'stephen2026';
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

try {
    // This clears the admin table and puts in your new login
    $pdo->query("TRUNCATE TABLE admins");
    $stmt = $pdo->prepare("INSERT INTO admins (username, password_hash, role) VALUES ('vesa_head', ?, 'super')");
    $stmt->execute([$hashed_password]);
    
    echo "<h1>Success!</h1>";
    echo "<p>Your password is now: <b>$password</b></p>";
    echo "<p><a href='admin.php'>Click here to Login</a></p>";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>