<?php
session_start();
require 'db_connect.php';

// 1. Security Check: Only Super Admin can upload student lists
if (!isset($_SESSION['aid']) || $_SESSION['arole'] !== 'super') {
    die("Access Denied.");
}

if (isset($_POST['upload_csv'])) {
    $filename = $_FILES["student_file"]["tmp_name"];

    if ($_FILES["student_file"]["size"] > 0) {
        $file = fopen($filename, "r");
        
        // IMPORTANT: If your Excel has NO header (like the screenshot you sent), 
        // comment out or remove the line below. 
        // fgetcsv($file); 

        $count = 0;
        
        // Prepare the statement ONCE outside the loop for speed
        $stmt = $pdo->prepare("INSERT IGNORE INTO eligible_students (matric_no, fullname, status) VALUES (?, ?, 'yet')");

        while (($column = fgetcsv($file, 10000, ",")) !== FALSE) {
            // column[0] = Matric Number
            // column[1] = Full Name
            $matric = trim($column[0]);
            $name = trim($column[1]);

            // 2. EXECUTE the statement (This was missing in your code)
            if (!empty($matric)) {
                $stmt->execute([$matric, $name]);
                $count++; // 3. Increase the count for the success message
            }
        }
        
        fclose($file);
        
        // Redirect back to dashboard with the final count
        header("Location: admin.php?msg=$count Students Uploaded Successfully");
        exit;
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="style.css">
    <title>Import Students | VESA</title>
    <style>
        .import-box { max-width: 500px; margin: 50px auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 10px rgba(0,0,0,0.1); text-align: center; }
        input[type="file"] { margin: 20px 0; border: 1px dashed #3498db; padding: 20px; width: 80%; }
        .btn-upload { background: #2980b9; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: bold; }
    </style>
</head>
<body style="background:#f4f7f6; font-family: sans-serif;">
    <div class="import-box">
        <h2>Upload Voter List</h2>
        <p style="color:#666; font-size:14px;">Ensure your CSV has: <br><b>Column A: Matric No</b> | <b>Column B: Full Name</b></p>
        
        <form method="POST" enctype="multipart/form-data">
            <input type="file" name="student_file" accept=".csv" required>
            <br>
            <button type="submit" name="upload_csv" class="btn-upload">Start Import Process</button>
        </form>
        <br>
        <a href="admin.php" style="color:#3498db; text-decoration:none; font-size:13px;">← Back to Dashboard</a>
    </div>
</body>
</html>