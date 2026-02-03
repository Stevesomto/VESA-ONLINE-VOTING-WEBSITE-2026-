<?php
require 'db_connect.php';

// 1. Configuration
$actual_voters = 163; // Updated as per your request
$hierarchy = "'President', 'Vice President', 'Secretary General', 'Assistant Secretary General', 'Financial Secretary', 'Treasurer', 'Director of Welfare', 'Director of Socials (DOS)', 'Director of Games (DOG)', 'Public Relation Officer (PRO)'";

// 2. Fetch Data in Hierarchy Order
// Grouping logic: the candidate with the highest votes in each position is the winner
$query = "SELECT * FROM candidates 
          ORDER BY FIELD(position, $hierarchy), vote_count DESC";
$candidates = $pdo->query($query)->fetchAll();

// 3. Track winners for display (First candidate seen for each position is the winner)
$winners_tracker = [];
?>
<!DOCTYPE html>
<html>
<head>
    <title>Official Winnings Report | VESA</title>
    <style>
        body { font-family: 'Times New Roman', serif; padding: 40px; color: #000; line-height: 1.6; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #000; padding: 12px; text-align: left; }
        th { background-color: #f2f2f2; }
        .header { text-align: center; border-bottom: 3px double #000; padding-bottom: 10px; margin-bottom: 20px; }
        
        .winner-text { color: green; font-weight: bold; }
        .runner-up { color: #555; font-style: italic; }
        
        .turnout-box { margin-top: 30px; padding: 15px; border: 1px solid #000; font-weight: bold; background: #f9f9f9; }
        
        @media print { .no-print { display: none; } }
    </style>
</head>
<body onload="window.print()">

    <div class="header">
        <h1>VESA OFFICIAL ELECTION RESULTS</h1>
        <p><strong>Vocational Education Students' Association (VESA)</strong></p>
        <p>Date Generated: <?php echo date('F j, Y, g:i a'); ?></p>
    </div>
    
       <div class="turnout-box">
        Actual Voter Turnout: <?php echo $actual_voters; ?> students voted out of 268 registered voters.
    </div>

    <table>
        <thead>
            <tr>
                <th>Position</th>
                <th>Candidate Name</th>
                <th>Votes Received</th>
                <th>Result Status</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($candidates as $c): ?>
            <tr>
                <td><strong><?php echo $c['position']; ?></strong></td>
                <td><?php echo $c['name']; ?></td>
                <td style="text-align: center;"><?php echo $c['vote_count']; ?></td>
                <td>
                    <?php 
                    // Check if this is the first time we see this position in the sorted list
                    if (!isset($winners_tracker[$c['position']])) {
                        echo '<span class="winner-text">WINNER / ELECTED</span>';
                        $winners_tracker[$c['position']] = true;
                    } else {
                        echo '<span class="runner-up">Runner-up</span>';
                    }
                    ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

 
    
    <div style="margin-top: 60px; display:flex; justify-content: space-around; gap:20px;">
        <div style="text-align: center;">__________________________<br>Electoral Committee Chairman</div>
        <div style="text-align: center;">__________________________<br>Electoral Committee Secretary</div>
        <div style="text-align: center;">__________________________<br>VESA President</div> 
    </div>
    
    
    <br>
    <br>

    <hr>
    <footer>
    <?php include 'footer.php' ?>
</footer>
    
</body>
</html>
