<?php
require 'db_connect.php';
$msg = "";

if (isset($_POST['send_otp'])) {
    $email = $_POST['email'];
    
    // 1. Check if the email exists in the users table
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if ($user) {
        // 2. Generate a random 6-digit number
        $otp = rand(100000, 999999);
        
        // 3. Set expiration time (15 minutes from now)
        $expires = date("Y-m-d H:i:s", strtotime("+10 minutes"));

        // 4. Save/Update OTP in the password_resets table
        // We use REPLACE so it overwrites any old OTP requests for this email
        $stmt = $pdo->prepare("REPLACE INTO password_resets (email, otp_code, expires_at) VALUES (?, ?, ?)");
        $stmt->execute([$email, $otp, $expires]);

        // --- EMAIL LOGIC ---
        // On Localhost, we show it in an alert because computers don't send real emails easily.
        // On HarmonWeb, you would use the mail() function.
        
        echo "<script>
            alert('VESA RECOVERY: Your OTP code is $otp. It expires in 10 minutes.');
            window.location.href='verify_otp.php?email=$email';
        </script>";
        
        /* UNCOMMENT THIS PART ON HARMONWEB:
        $subject = "VESA Password Recovery";
        $message = "Your 6-digit OTP code is: " . $otp;
        $headers = "From: noreply@yourdomain.com";
        mail($email, $subject, $message, $headers);
        */

    } else {
        $msg = "<b style='color:red;'>Error: This email is not registered with VESA.</b>";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="style.css">
    <title>Forgot Password - VESA</title>

    <style>
        .container{
            margin: 10% auto 50px;  
            width: 85%;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2 style="text-align:center;">Password Recovery</h2>
        <p style="text-align:center;">Enter your registered email to receive a 6-digit OTP code <br> <b style="text-align: center;">The OTP will be displayed on your screen</b></p>
        
        <p style="text-align:center;"><?php echo $msg; ?></p>
        
        <form method="POST">
            <input type="email" name="email" placeholder="Enter Registered Email" required>
            <button name="send_otp">Generate OTP</button>
        </form>
        
        <center>
            <br>
            ← <a href="index.php">Back to Login</a>
        </center>
    </div>
    <!-- <footer>
        <?php include 'footer.php' ?>
    </footer> -->
</body>
</html>