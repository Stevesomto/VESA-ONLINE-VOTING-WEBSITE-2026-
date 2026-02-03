<?php
session_start();
require 'db_connect.php';

$settings = $pdo->query("SELECT show_results FROM settings WHERE id=1")->fetch();

if (!$settings['show_results']) {
    die("<h1 style='text-align:center; margin-top:50px;'>Results are not yet available. Check back later!</h1>");
}

$hierarchy = "'President', 'Vice President', 'Secretary General', 'Assistant Secretary General', 'Financial Secretary', 'Treasurer', 'Director of Welfare', 'Director of Sports/Games', 'Public Relation Officer (PRO)'";

/* --- 2. FETCH DATA IN HIERARCHY ORDER --- */
// This query sorts by position first (President down), then by highest votes within each position
$query = "SELECT * FROM candidates 
          ORDER BY FIELD(position, $hierarchy), vote_count DESC";
$candidates = $pdo->query($query)->fetchAll();

?>
<!DOCTYPE html>
<html>
<head>
    <title>Election Results</title>
    <style>
        body { 
            font-family: sans-serif; 
            background: #f4f7f6; 
            padding: 20px; 
        }

        .result-card { 
            background: white; 
            padding: 20px; 
            margin-bottom: 10px; 
            border-radius: 8px; 
            box-shadow: 0 2px 5px rgba(0,0,0,0.1); 
            display: flex;
            justify-content: space-between; 
        }
    </style>
</head>
<body>
    <h1 style="text-align:center;">VESA Election Results</h1>
    <?php foreach ($candidates as $c): ?>
        <div class="result-card">
            <span><strong><?php echo $c['name']; ?></strong> (<?php echo $c['position']; ?>)</span>
            <span style="color: #27ae60; font-weight: bold;"><?php echo $c['vote_count']; ?> Votes</span>
        </div>
    <?php endforeach; ?>
    <div style="text-align:center;">  ← <a href="index.php">Back to Home</a></div>
</body>
</html>