<?php
session_start();
require 'db_connect.php';
date_default_timezone_set('Africa/Lagos');


$settings = $pdo->query("SELECT * FROM settings WHERE id = 1")->fetch();
$now = date('Y-m-d H:i:s');
$start_time = $settings['election_start_time'];

// Remove the 'election_status' part to make it 100% automatic
$can_view_ballot = ($now >= $start_time);

if (!$can_view_ballot) {
    echo "<div style='text-align:center; padding:100px; font-family:sans-serif;'>
            <h1 style='color:#2c3e50;'>Election Not Started</h1>
            <p style='font-size:1.2rem; color:#7f8c8d;'>Candidates will appear here once the election is officially opened by the Admin.</p>";
    
        // echo "<p style='color:red;'>Debug Info: Status is " . $settings['election_status'] . " | Server Time: " . date('H:i:s') . "</p>";
    if ($start_time) {
        echo "<p>Scheduled to start: <b>" . date('M d, Y - h:i A', strtotime($start_time)) . "</b></p>";
        
        // --- AUTO-REFRESH SCRIPT ADDED BELOW ---
        echo "
        <script>
            setInterval(function() {
                let now = new Date().getTime();
                // We format the PHP start_time so JavaScript understands it perfectly
                let startTime = new Date('" . date('Y-m-d\TH:i:s', strtotime($start_time)) . "').getTime();
                
                if (now >= startTime) {
                    location.reload(); // Refreshes the page to show candidates
                }
            }, 1000);
        </script>";
    }
    
    echo "<br><a href='index.php' style='color:#3498db;'>← Back to Login</a></div>";
    exit; // This stops the candidates from loading!
}


/* --- 1. SECURITY & ACCESS CONTROL --- */
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

/* --- 2. CONFIGURATION: POSITION HIERARCHY --- */
// Updated to your specific order
$hierarchy = "'President', 'Vice President', 'Secretary General', 'Assistant Secretary General', 'Financial Secretary', 'Treasurer', 'Director of Welfare', 'Director of Socials (DOS)', 'Director of Games (DOG)', 'Public Relation Officer (PRO)'";

/* --- 3. DATA FETCHING --- */
// Fetch candidates sorted by the defined hierarchy, then by name
$stmt = $pdo->query("SELECT * FROM candidates ORDER BY FIELD(position, $hierarchy), name ASC");
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

$grouped = [];
foreach ($results as $row) {
    $grouped[$row['position']][] = $row;
}

// Fetch total votes per position for percentage calculation
$posTotalsStmt = $pdo->query("SELECT position, SUM(vote_count) as total FROM candidates GROUP BY position");
$posTotals = $posTotalsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Fetch leaders for the sidebar display
$leaders = $pdo->query("SELECT name, vote_count, position FROM candidates WHERE vote_count > 0 ORDER BY vote_count DESC LIMIT 15")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VESA Official Ballot</title>
    <link rel="icon" type="image/png" href="favion.jpg">
    
    <style>
        /* --- ROOT & BASE STYLES --- */
        body { 
            background: #f0f2f5; 
            font-family: 'Segoe UI', 'Roboto', Helvetica, Arial, sans-serif; 
            margin: 0; 
            padding: 20px; 
            display: flex; 
            flex-direction: row; 
            justify-content: center; 
            gap: 40px; 
        }

        /* --- MAIN CONTENT AREA --- */
        .ballot-container { 
            flex: 3; 
            max-width: 850px; 
            background: #ffffff; 
            padding: 40px; 
            border-radius: 15px; 
            box-shadow: 0 4px 20px rgba(0,0,0,0.08); 
        }

        .ballot-header { 
            text-align: center; 
            margin-bottom: 30px; 
        }
        .ballot-header h1 { 
            color: #2c3e50; 
            margin: 0; 
            font-size: 2.5rem; 
        }
        .ballot-header p { 
            color: #e74c3c; 
            font-weight: bold; 
            font-size: 1.2rem; 
            margin: 10px auto 5px; 
        }

        /* --- CANDIDATE GRID SYSTEM --- */
        .pos-header { 
            background: #f8f9fa; 
            color: #2c3e50;
            padding: 15px; 
            border-radius: 8px;
            margin: 40px 0 20px 0; 
            font-weight: bolder; 
            border-left: 6px solid #27ae60; 
            text-transform: uppercase; 
            font-size: 1.3rem;
        }

        .grid { 
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); 
            gap: 25px; 
        }

        .card { 
            background: #ffffff; 
            border: 2px solid #eeeeee; 
            padding: 25px; 
            border-radius: 15px; 
            text-align: center; 
            cursor: pointer; 
            position: relative; 
            transition: all 0.3s ease; 
        }

        /* Fixed the hover style so text remains visible */
        .card:hover { 
            border-color: #27ae60; 
            transform: translateY(-5px); 
            background: #f9fdfa; 
        }

        .card.selected { 
            border-color: #27ae60; 
            background: #f0fff4; 
            box-shadow: 0 5px 15px rgba(39, 174, 96, 0.2); 
        }

        .tick { 
            position: absolute; 
            top: 15px; 
            right: 15px; 
            width: 30px; 
            height: 30px; 
            background: #27ae60; 
            color: #fff; 
            border-radius: 50%; 
            display: none; 
            align-items: center; 
            justify-content: center; 
            font-weight: bold; 
            z-index: 2;
        }
        .card.selected .tick { 
            display: flex; 
        }

        .cand-img { 
            width: 120px; 
            height: 120px; 
            border-radius: 50%; 
            object-fit: cover; 
            margin-bottom: 15px; 
            border: 3px solid #fff; 
            box-shadow: 0 3px 10px rgba(0,0,0,0.1); 
            background: #f9f9f9; 
        }

        .cand-name { 
            font-weight: bold; 
            color: #2c3e50; 
            font-size: 1.2rem; 
            display: block; 
        }

        .cand-dept { 
            color: #7f8c8d; 
            font-size: 0.9rem; 
            margin-top: 5px; 
            font-style: italic; 
        }

        /* --- SIDEBAR & RESULTS --- */
        .out-sidebar { 
            flex: 1; 
            max-width: 320px; 
        }

        .sidebar { 
            background: #2c3e50; 
            color: #ffffff; 
            padding: 25px; 
            border-radius: 15px; 
            position: sticky;
            top: 20px; 
        }

        .sidebar h3 { 
            color: #ffd700; 
            border-bottom: 1px solid #3e4f5f; 
            padding-bottom: 10px; 
            margin-top: 0; 
        }
        
        .leader-item { 
            margin-bottom: 20px; 
        }

        .leader-info { 
            display: flex;
            justify-content: space-between; 
            align-items: baseline; 
        }

        .leader-item small { 
            color: #bdc3c7; 
            display: block; 
            margin-top: 2px; 
        }
        
        .progress-bg { 
            width: 100%; 
            background: #1a252f; 
            height: 10px; 
            border-radius: 10px; 
            margin-top: 8px; 
            overflow: hidden; 
        }

        .progress-bar { 
            background: #27ae60; 
            height: 100%; 
            transition: width 0.6s ease; 
        }

        .logout-btn { 
            background: #e74c3c; 
            margin-bottom: 20px; 
            border-radius: 8px; 
            padding: 15px; 
            text-align: center; 
            transition: background 0.3s; 
        }

        .logout-btn a { 
            text-decoration: none; 
            color: #ffffff; 
            font-weight: bold; 
            display: block; 
        }

        .logout-btn:hover { 
            background: #c0392b; 
        }

        .submit-btn { 
            width: 100%; 
            padding: 20px; 
            background: #27ae60; 
            color: #fff; 
            border: none; 
            border-radius: 12px; 
            font-size: 22px; 
            font-weight: bold; 
            cursor: pointer; 
            margin-top: 50px; 
            transition: 0.3s; 
        }

        .submit-btn:hover { 
            background: #219150; 
            box-shadow: 0 4px 15px rgba(39,174,96,0.3); 
        }

        /* --- RESPONSIVE --- */
        @media (max-width: 992px) {
            body { flex-direction: column; padding: 15px; }
            .out-sidebar { max-width: 100%; width: 100%; order: 2;}
            .ballot-container { width: 100%; order: 1; padding: 20px; }
            .sidebar { position: relative; top: 0; }
        }
    </style>
</head>
<body>

    <main class="ballot-container">
        <header class="ballot-header">
            <h1>VESA OFFICIAL BALLOT</h1>
            <p>Choose your leaders and Vote wisely</p>
            <small style="color: #95a5a6;">Secret Balloting (Anonymity)</small>
        </header>

        <form action="preview_vote.php" method="POST">
            <?php foreach ($grouped as $position => $candidates): ?>
                
                <section class="position-group">
                    <div class="pos-header"><?php echo htmlspecialchars($position); ?></div>
                    
                    <div class="grid">
                        <?php foreach ($candidates as $c): ?>
                            <div class="card" onclick="toggleVote(this, '<?php echo addslashes($position); ?>')">
                                <div class="tick">✓</div>
                                
                                <img src="<?php echo htmlspecialchars($c['image_path']); ?>" 
                                     class="cand-img" 
                                     alt="Candidate Photo"
                                     onerror="this.src='default-avatar.png'">
                                
                                <span class="cand-name"><?php echo htmlspecialchars($c['name']); ?></span>
                                <span class="cand-dept"><?php echo htmlspecialchars($c['department']); ?></span>
                                
                                <input type="checkbox" name="votes[]" value="<?php echo $c['id']; ?>" 
                                       data-group="<?php echo htmlspecialchars($position); ?>" style="display:none;">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

            <?php endforeach; ?>
            
            <button type="submit" class="submit-btn">Review & Preview Vote</button>
        </form>
    </main>

    <aside class="out-sidebar">
        <div class="logout-btn">
            <a href="logout.php">Logout Account</a>
        </div>
        
        <div class="sidebar">
            <h3>Live Standings (%)</h3>
            
            <?php if(empty($leaders)): ?>
                <p style="font-size: 0.9rem; color: #bdc3c7;">Awaiting first votes...</p>
            <?php else: ?>
                <?php foreach ($leaders as $l): 
                    $totalForPos = $posTotals[$l['position']] ?? 1;
                    $pct = ($l['vote_count'] / $totalForPos) * 100;
                ?>
                <div class="leader-item">
                    <div class="leader-info">
                        <strong style="color:#ffd700;"><?php echo htmlspecialchars($l['name']); ?></strong>
                        <span style="color: #27ae60; font-weight: bold;"><?php echo number_format($pct, 1); ?>%</span>
                    </div>
                    <small><?php echo htmlspecialchars($l['position']); ?></small>
                    <div class="progress-bg">
                        <div class="progress-bar" style="width: <?php echo $pct; ?>%;"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </aside>

    <script>
    function toggleVote(card, pos) {
        let checkbox = card.querySelector('input');
        let wasChecked = checkbox.checked;

        // Reset all selections in the same position group
        document.querySelectorAll(`input[data-group="${pos}"]`).forEach(input => {
            input.checked = false;
            input.parentElement.classList.remove('selected');
        });

        // Select the clicked card if it wasn't already selected
        if (!wasChecked) {
            checkbox.checked = true;
            card.classList.add('selected');
        }
    }
    </script>

</body>
</html>