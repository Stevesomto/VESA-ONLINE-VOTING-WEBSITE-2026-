    <?php
require 'db_connect.php';

// 1. Set your desired username and new password here
$admin_user = 'vesa_head';
$new_password = 'VESA_Admin_2026'; // Change this to whatever you want

$hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare("UPDATE admins SET password_hash = ? WHERE username = ?");
    $stmt->execute([$hashed_password, $admin_user]);
    
    echo "<h2>Success!</h2>";
    echo "Admin password has been reset. <br>";
    echo "New Password: <b>" . $new_password . "</b><br><br>";
    echo "<p style='color:red;'><b>IMPORTANT: Delete this file (admin_recovery.php) from your server right now for security!</b></p>";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>