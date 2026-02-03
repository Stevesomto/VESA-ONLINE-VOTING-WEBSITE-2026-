<?php
session_start();
require 'db_connect.php';

// 1. Security Check: Only logged-in admins can process candidates
if (!isset($_SESSION['aid'])) {
    die("Unauthorized access. Please login as an admin.");
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Sanitize inputs
    $name = trim($_POST['name']);
    $pos  = trim($_POST['position']); // Now receiving the value from your dropdown
    $dept = trim($_POST['department']);
    
    // 2. Handle Image Upload
    $target_dir = "uploads/";
    
    // Create the uploads folder if it doesn't exist
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    // Give the image a unique name using time() to prevent overwriting
    $file_extension = strtolower(pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION));
    $file_name = time() . '_' . preg_replace("/[^a-zA-Z0-9]/", "", $name) . "." . $file_extension;
    $target_file = $target_dir . $file_name;

    // Check if file is an actual image
    $check = getimagesize($_FILES["image"]["tmp_name"]);
    if($check === false) {
        die("Error: File is not a valid image.");
    }

    // Restrict file types for security
    $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
    if (!in_array($file_extension, $allowed_types)) {
        die("Error: Only JPG, JPEG, PNG & GIF files are allowed.");
    }

    // 3. Move file and save to Database
    if (move_uploaded_file($_FILES["image"]["tmp_name"], $target_file)) {
        try {
            // We use prepared statements to prevent SQL injection
            $sql = "INSERT INTO candidates (name, position, department, image_path, vote_count) 
                    VALUES (?, ?, ?, ?, 0)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$name, $pos, $dept, $target_file]);

            // Success! Redirect back to dashboard with a clear message
            header("Location: admin.php?msg=Candidate " . urlencode($name) . " has been added to the ballot.");
            exit;

        } catch (PDOException $e) {
            // If database fails, delete the uploaded image so we don't have "ghost" files
            if (file_exists($target_file)) { unlink($target_file); }
            die("Database Error: " . $e->getMessage());
        }
    } else {
        die("Error: There was a problem moving the uploaded file to the $target_dir folder. Check folder permissions.");
    }
} else {
    // If someone tries to access this file directly without posting a form
    header("Location: admin.php");
    exit;
}
?>