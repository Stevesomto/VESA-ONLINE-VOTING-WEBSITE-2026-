<?php
session_start();
require 'db_connect.php';

if ($_SESSION['arole'] == 'super' && isset($_GET['name'])) {
    $user_to_delete = $_GET['name'];
    
    // Prevent deleting yourself!
    if($user_to_delete !== $_SESSION['aname']) {
        $stmt = $pdo->prepare("DELETE FROM admins WHERE username = ? AND role = 'editor'");
        $stmt->execute([$user_to_delete]);
    }
    header("Location: admin.php?msg=Admin removed");
    exit;
}