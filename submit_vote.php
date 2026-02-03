<?php
session_start();
require 'db_connect.php';

/* --- 1. ACCESS CONTROL --- */
if (!isset($_SESSION['user_id']) || !isset($_POST['final_votes'])) {
    header("Location: vote.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$ip_address = $_SERVER['REMOTE_ADDR'];
$user_agent = $_SERVER['HTTP_USER_AGENT'];
$device_id = md5($user_agent . $ip_address); 

/* --- 2. NEW: ALREADY VOTED CHECK (USER ACCOUNT) --- */
// This checks the 'voted' column in your users table
$checkUser = $pdo->prepare("SELECT voted FROM users WHERE id = ?");
$checkUser->execute([$user_id]);
$user_status = $checkUser->fetch();

if ($user_status && $user_status['voted'] == 1) {
    die("<div style='text-align:center; padding:50px; font-family:sans-serif;'>
            <h1 style='color:#e74c3c;'>ACCESS DENIED</h1>
            <p style='font-size:1.2rem;'>Sorry, you have already cast your vote before!</p>
            <p>Multiple voting is strictly prohibited by VESA policy.</p>
            <hr style='width:50%; margin:20px auto; border:0; border-top:1px solid #eee;'>
            <a href='logout.php' style='color:blue; font-weight:bold;'>Click here to Logout</a>
         </div>");
}

/* --- 3. MULTI-ACCOUNT DETECTION (DEVICE SIGNATURE) --- */
$checkDevice = $pdo->prepare("
    SELECT user_id 
    FROM vote_log 
    WHERE device_id = ? 
    AND user_id != ? 
    AND vote_time > NOW() - INTERVAL 1 DAY 
    LIMIT 1
");
$checkDevice->execute([$device_id, $user_id]);

if ($checkDevice->fetch()) {
    die("<div style='text-align:center; padding:50px; font-family:sans-serif;'>
            <h1 style='color:red;'>SECURITY BLOCK</h1>
            <p>Multiple accounts detected on this device within the last 24 hours.</p>
            <a href='logout.php'>Logout</a>
         </div>");
}

/* --- 4. ATOMIC TRANSACTION & LOGGING --- */
try {
    $pdo->beginTransaction();

    // Increment vote count for candidates
    foreach ($_POST['final_votes'] as $candidate_id) {
        $stmt = $pdo->prepare("UPDATE candidates SET vote_count = vote_count + 1 WHERE id = ?");
        $stmt->execute([$candidate_id]);
    }

    // Mark user as voted in the 'users' table
    $updateUser = $pdo->prepare("UPDATE users SET voted = 1 WHERE id = ?");
    $updateUser->execute([$user_id]);

    // Record the device in the security log
    // This stops you from voting 2 times with different accounts!
    $logStmt = $pdo->prepare("INSERT INTO vote_log (user_id, device_id, ip_address, vote_time) VALUES (?, ?, ?, NOW())");
    $logStmt->execute([$user_id, $device_id, $ip_address]);

    $pdo->commit();
    header("Location: success.php");
    exit;

} catch (Exception $e) {
    $pdo->rollBack();
    die("Submission Error: " . $e->getMessage());
}
?>