<?php
session_start();
require 'db_connect.php';

// Security: If they aren't logged in, redirect to login
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vote Confirmed | VESA</title>
    <style>
        body { 
            background: #f0f2f5; 
            font-family: 'Segoe UI', Arial, sans-serif; 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            min-height: 100vh; 
            margin: 0; 
            padding: 20px;
        }
        .success-card { 
            background: white; 
            padding: 40px; 
            border-radius: 20px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.1); 
            text-align: center; 
            max-width: 500px; 
            width: 100%;
        }
        .checkmark { font-size: 80px; color: #27ae60; margin-bottom: 20px; }
        h1 { color: #2c3e50; margin-bottom: 15px; font-size: 2rem; }
        p { color: #7f8c8d; font-size: 1.1rem; line-height: 1.6; margin-bottom: 30px; }

        .btn-logout { 
            display: inline-block; 
            padding: 15px 45px; 
            background: #e74c3c; 
            color: white; 
            text-decoration: none; 
            border-radius: 10px; 
            font-weight: bold; 
            transition: 0.3s;
            font-size: 1rem;
        }
        .btn-logout:hover { background: #c0392b; transform: scale(1.05); }
    </style>
</head>
<body>

    <div class="success-card">
        <div class="checkmark">✔</div>
        <h1>Vote Submitted!</h1>
        <p>You have casted your vote and exercised your franchise. Your vote has been collated. Thank you for participating in the VESA Election process! You can now logout.</p>
        
        <a href="logout.php" class="btn-logout">Logout & Close</a>
    </div>

</body>
</html>