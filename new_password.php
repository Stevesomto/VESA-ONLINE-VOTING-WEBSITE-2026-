<?php
require 'db_connect.php';
session_start();

// Security: If they didn't verify OTP, kick them out
if (!isset($_SESSION['reset_email_verified'])) {
    header("Location: forgot_password.php");
    exit;
}

if (isset($_POST['update_pass'])) {
    $email = $_SESSION['reset_email_verified'];
    $new_pass = $_POST['pass'];
    $confirm_pass = $_POST['confirm_pass'];

    if ($new_pass === $confirm_pass) {
        $hashed_password = password_hash($new_pass, PASSWORD_DEFAULT);

        // Update the users table
        $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
        if ($stmt->execute([$hashed_password, $email])) {
            
            // Delete the OTP from the resets table so it can't be used again
            $pdo->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$email]);
            
            // Clear the session
            unset($_SESSION['reset_email_verified']);
            
            echo "<script>alert('Password updated! You can now login.'); window.location='index.php';</script>";
        }
    } else {
        $error = "Passwords do not match!";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="style.css">
    <title>New Password - VESA</title>
</head>
<body>
    <div class="container">
        <h2>Create New Password</h2>
        <?php if(isset($error)) echo "<p style='color:red; text-align:center;'>$error</p>"; ?>
        
        <form method="POST">
            <input type="password" name="pass" placeholder="Enter New Password" required minlength="6">
            <input type="password" name="confirm_pass" placeholder="Confirm New Password" required minlength="6">
            <button name="update_pass">Save New Password</button>
        </form>
    </div>
</body>
</html>
