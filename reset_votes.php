<?php
session_start();
require 'db_connect.php';

// Only allow the Super Admin to wipe the data
if (isset($_SESSION['aid']) && $_SESSION['arole'] == 'super') {
    
    try {
        // 1. Wipe the security logs (removes device/IP history)
        $pdo->query("TRUNCATE TABLE vote_log");
        
        // 2. Set all candidate vote counts back to zero
        $pdo->query("UPDATE candidates SET vote_count = 0");
        
        // 3. CRITICAL: Reset the 'voted' flag for every registered student
        // This is what fixes your "Voted" and "Yet to Vote" numbers
        $pdo->query("UPDATE users SET voted = 0");

        header("Location: admin.php?msg=Election data has been fully wiped and reset.");
        exit;
        
    } catch (PDOException $e) {
        header("Location: admin.php?msg=Error: " . $e->getMessage());
        exit;
    }

} else {
    // For someone else who is not a super admin
    header("Location: admin.php?msg=Unauthorized access.");
    exit;
}
?>