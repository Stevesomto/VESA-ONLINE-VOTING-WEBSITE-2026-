<?php
session_start();
require 'db_connect.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $_SESSION['arole'] == 'super') {
    if (isset($_POST['toggle_status'])) {
        $stmt = $pdo->prepare("UPDATE settings SET election_status = ? WHERE id = 1");
        $stmt->execute([$_POST['toggle_status']]);
    }
    
    if (isset($_POST['save_settings'])) {
        $stmt = $pdo->prepare("UPDATE settings SET election_start_time = ? WHERE id = 1");
        $stmt->execute([$_POST['start_time']]);
    }
    
    header("Location: admin.php?msg=Election Control Updated");
    exit;
}
?>