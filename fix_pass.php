<?php
require 'db_connect.php';
$new_pass = password_hash('admin123', PASSWORD_DEFAULT);
$stmt = $pdo->prepare("UPDATE admins SET password_hash = ? WHERE username = 'vesa_head'");
if($stmt->execute([$new_pass])) {
    echo "Password successfully reset to: admin123";
} else {
    echo "Error updating password.";
}
?>