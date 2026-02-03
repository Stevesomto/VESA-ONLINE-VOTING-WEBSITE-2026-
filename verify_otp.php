<?php
require 'db_connect.php';
session_start();

// Get email from URL (passed from forgot_password.php)
$email = $_GET['email'] ?? '';

if (isset($_POST['verify'])) {
    $otp = $_POST['otp'];
    $email = $_POST['email'];

    // Check if OTP matches and hasn't expired (15 mins)
    $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE email = ? AND otp_code = ? AND expires_at > NOW()");
    $stmt->execute([$email, $otp]);

    if ($stmt->fetch()) {
        // Success: Store permission in session and move to reset page
        $_SESSION['reset_email_verified'] = $email;
        header("Location: new_password.php");
        exit;
    } else {
        $error = "Invalid or expired OTP. Please try again.";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="style.css">
    <title>Verify OTP - VESA</title>
</head>
<body>
    <div class="container">
        <h2>Enter OTP Code</h2>
        <?php if(isset($error)) echo "<p style='color:red; text-align:center;'>$error</p>"; ?>
        
        <form method="POST">
            <p style="text-align:center;">A 6-digit code was sent to: <br><b><?php echo htmlspecialchars($email); ?></b></p>
            <input type="hidden" name="email" value="<?php echo htmlspecialchars($email); ?>">
            <input type="text" name="otp" placeholder="6-Digit OTP" maxlength="6" required style="text-align:center; font-size:20px; letter-spacing:5px;">
            <button name="verify">Verify & Continue</button>
        </form>
        <center><br><a href="forgot_password.php">Didn't get code? Resend</a></center>
    </div>
</body>
</html>