<?php
session_start();
require 'db_connect.php';

if (!isset($_SESSION['user_id']) || !isset($_POST['votes'])) {
    header("Location: vote.php?err=Please select candidates first");
    exit;
}


$selected_ids = $_POST['votes'];
$placeholders = implode(',', array_fill(0, count($selected_ids), '?'));

$stmt = $pdo->prepare("SELECT * FROM candidates WHERE id IN ($placeholders)");
$stmt->execute($selected_ids);
$choices = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Preview Your Choices</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" type="image/png" href="favion.jpg">
</head>
<body style="background:#f4f7f6; font-family: 'Roboto', sans-serif; padding:50px;">
    <div style="max-width:600px; margin:auto; background:white; padding:30px; border-radius:15px; box-shadow:0 4px 15px rgba(0,0,0,0.1);">
        <h2 style="text-align:center;">Preview Your Choices</h2>
        <hr>
        <?php foreach ($choices as $c): ?>
            <div style="display:flex; align-items:center; gap:20px; margin-bottom:15px; padding:10px; border-bottom:1px solid #eee;">
                <!-- <img src="uploads/<?php echo $c['image']; ?>" style="width:60px; height:60px; border-radius:50%; object-fit:cover;"> -->
                <div>
                    <strong><?php echo htmlspecialchars($c['name']); ?></strong><br>
                    <small style="color:#666;"> <b>Position:</b> <?php echo htmlspecialchars($c['position']); ?></small> 
                </div>
            </div>
        <?php endforeach; ?>

        <form action="submit_vote.php" method="POST">
            <?php foreach ($selected_ids as $id): ?>
                <input type="hidden" name="final_votes[]" value="<?php echo $id; ?>">
            <?php endforeach; ?>
            
            <div style="display:flex; gap:10px; margin-top:30px;">
                <a href="vote.php" style="flex:1; text-align:center; padding:15px; background:#ddd; color:black; text-decoration:none; border-radius:8px;">← Back to Ballot</a>
                <button type="submit" style="flex:2; padding:15px; background:#27ae60; color:white; border:none; border-radius:8px; font-weight:bold; cursor:pointer;">SUBMIT VOTE</button>
            </div>
        </form>
    </div>
</body>
</html>