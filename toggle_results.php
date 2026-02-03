<?php
session_start();
require 'db_connect.php';

// Security check: Only admins can toggle
if (!isset($_SESSION['aid'])) {
    header("Location: admin.php");
    exit;
}

if (isset($_POST['toggle'])) {
    // 1. Get current status
    $stmt = $pdo->query("SELECT show_results FROM settings WHERE id = 1");
    $current = $stmt->fetch();
    
    // 2. Flip the value (if 1 make it 0, if 0 make it 1)
    $newVal = ($current['show_results'] == 1) ? 0 : 1;
    
    // 3. Update the database
    $update = $pdo->prepare("UPDATE settings SET show_results = ? WHERE id = 1");
    $update->execute([$newVal]);
    
    header("Location: admin.php?msg=Result visibility updated!");
    exit;
}