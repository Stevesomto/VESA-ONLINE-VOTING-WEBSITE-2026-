<?php
require 'db_connect.php';

// The password you will use to login
$new_password = 'VESA_Admin_2026';
$hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

try {
    // This updates the database automatically with the correct math
    $stmt = $pdo->prepare("UPDATE admins SET password_hash = ? WHERE username = 'vesa_head'");
    $stmt->execute([$hashed_password]);
    
    echo "<h2>Success!</h2>";
    echo "The database has been updated with the correct secure hash.<br>";
    echo "You can now login at <a href='admin.php'>admin.php</a> using:<br>";
    echo "Username: <b>vesa_head</b><br>";
    echo "Password: <b>VESA_Admin_2026</b>";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>