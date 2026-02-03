<?php
session_start();
require 'db_connect.php';

// Only Super Admin can create new admins
if (!isset($_SESSION['aid']) || $_SESSION['arole'] !== 'super') {
    die("Access Denied.");
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $new_user = trim($_POST['username']);
    $new_pass = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role = 'editor'; // Default role for staff

    try {
        $stmt = $pdo->prepare("INSERT INTO admins (username, password_hash, role) VALUES (?, ?, ?)");
        $stmt->execute([$new_user, $new_pass, $role]);
        header("Location: admin.php?msg=New Admin Created Successfully");
    } catch (PDOException $e) {
        header("Location: admin.php?msg=Error: Username might already exist");
    }
    exit;
}