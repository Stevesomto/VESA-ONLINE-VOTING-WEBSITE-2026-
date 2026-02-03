<?php
session_start();
require 'db_connect.php';

// --- 1. LOGIN LOGIC ---
if (isset($_POST['admin_login'])) {
    $user = trim($_POST['user']);
    $pass = trim($_POST['pass']);
    
    $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ?");
    $stmt->execute([$user]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($admin && password_verify($pass, $admin['password_hash'])) {
        $_SESSION['aid'] = $admin['id'];
        $_SESSION['aname'] = $admin['username'];
        $_SESSION['arole'] = $admin['role']; 
        header("Location: admin.php");
        exit;
    } else {
        $error = "Invalid Credentials";
    }
}

// --- 2. LOGOUT LOGIC ---
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin.php");
    exit;
}

// --- 3. SECURITY GATE ---
if (!isset($_SESSION['aid'])) {
?>
<!DOCTYPE html>
<html>
<head>
    <title>VESA Admin Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { background:#f4f7f6; 
            font-family: 'Segoe UI', Arial, sans-serif; 
            display:flex; 
            justify-content:center; 
            align-items:center; 
            height:100vh; 
            margin:0; 
        }

        .login-box { 
            width:90%; 
            max-width:400px; 
            background:white;
            padding:40px; 
            border-radius:15px; 
            box-shadow: 0px 10px 25px rgba(0,0,0,0.1); 
        }

        input { 
            width:100%; 
            padding:15px; 
            margin:10px 0; 
            border:1px solid #ddd; 
            border-radius:8px; 
            box-sizing:border-box; 
        }

        button { 
            width:100%; 
            padding:15px; 
            background:#27ae60; 
            color:white; 
            border:none; 
            border-radius:8px; 
            cursor:pointer; 
            font-weight:bold; 
            font-size:16px; 
        }

        .voter-link { 
            text-align: center; 
            margin-top: 20px; 
            display: block; 
            color: #7f8c8d; 
            text-decoration: none; 
        }
    </style>
</head>
<body>
    <div class="login-box">
        <h2 style="text-align:center; color:#2c3e50; margin-top:0;">VESA Admin</h2>
        <p style="text-align: center; color: #666;">For Admins Only</p>
        <?php if(isset($error)) echo "<p style='color:red; text-align:center;'>$error</p>"; ?>
        <form method="POST">
            <input name="user" placeholder="Username" required>
            <input type="password" name="pass" placeholder="Password" required>
            <button name="admin_login">Login to Dashboard</button>
        </form>
        <a href="index.php" class="voter-link">← Back to Voter Login</a>
    </div>
</body>
</html>
<?php exit; } ?>

<?php
// --- 4. SUPER ADMIN PROTECTED ACTIONS ---
if ($_SESSION['arole'] == 'super') {
    if (isset($_GET['delete'])) {
        $stmt = $pdo->prepare("DELETE FROM candidates WHERE id = ?");
        $stmt->execute([$_GET['delete']]);
        header("Location: admin.php?msg=Candidate removed.");
        exit;
    }
    if (isset($_POST['update_dates'])) {
        $stmt = $pdo->prepare("UPDATE settings SET reg_start = ?, reg_end = ? WHERE id = 1");
        $stmt->execute([$_POST['start_date'], $_POST['end_date']]);
        header("Location: admin.php?msg=Election dates updated.");
        exit;
    }
}

// --- 5. FETCH STATISTICS ---
$total_eligible = $pdo->query("SELECT COUNT(*) FROM eligible_students")->fetchColumn();
$total_registered = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_voted = $pdo->query("SELECT COUNT(*) FROM users WHERE voted = 1")->fetchColumn();
$not_voted = $total_registered - $total_voted;

$settings = $pdo->query("SELECT * FROM settings WHERE id=1")->fetch();
$candidates = $pdo->query("SELECT * FROM candidates ORDER BY vote_count DESC")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>VESA Admin Dashboard</title>
    <style>
        :root { --primary: #27ae60; --dark: #2c3e50; --bg: #f0f2f5; }
        body { background: var(--bg); font-family: 'Segoe UI', Arial, sans-serif; margin: 0; padding: 20px; }
        .main-container { max-width: 1200px; margin: 0 auto; }
        
        /* Header */
        .header { 
            display:flex; 
            justify-content:space-between; 
            align-items:center; 
            background: white; 
            padding: 20px 30px; 
            border-radius: 15px; 
            box-shadow: 0 4px 10px rgba(0,0,0,0.05); 
            margin-bottom: 25px; 
        }

        .role-badge { 
            padding: 5px 15px; 
            border-radius: 20px; 
            font-size: 12px; 
            font-weight: bold; 
            color: white; 
            text-transform: uppercase; 
        }

        .super { 
            background: #f1c40f; 
            color: #000; 
        }

        .editor { 
            background: #95a5a6; 
        }

        /* Stat Cards */
        .stats-grid { 
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); 
            gap: 20px; 
            margin-bottom: 25px; 
        }

        .stat-card { 
            background: white;
            padding: 25px; 
            border-radius: 15px; 
            box-shadow: 0 4px 10px rgba(0,0,0,0.05); 
            border-bottom: 4px solid var(--primary); 
        }

        .stat-card h3 { 
            margin: 0; 
            color: #7f8c8d; 
            font-size: 14px; 
            text-transform: uppercase; 
        }

        .stat-card p { 
            margin: 10px 0 0; 
            font-size: 28px; 
            font-weight: bold; 
            color: var(--dark); 
        }

        /* Content Layout */
        .dashboard-grid { 
            display: grid; 
            grid-template-columns: 2fr 1.2fr; 
            gap: 25px; 
        }

        @media (max-width: 900px) { 
            .dashboard-grid { 
                grid-template-columns: 1fr; } }

        .card { 
            background: white; 
            padding: 25px; 
            border-radius: 15px; 
            box-shadow: 0 4px 10px rgba(0,0,0,0.05); 
            margin-bottom: 25px; 
        }

        .card h2 { 
            margin-top: 0; 
            font-size: 18px; 
            color: var(--dark); 
            border-bottom: 1px solid #eee; 
            padding-bottom: 10px; 
            margin-bottom: 20px; 
        }

        /* Tables */
        table { width: 100%; 
            border-collapse: collapse; 
        }

        th { 
            text-align: left; 
            padding: 12px; 
            color: #7f8c8d; 
            font-size: 13px; 
            border-bottom: 2px solid #eee; 
        }
        td { 
            padding: 15px 12px; 
            border-bottom: 1px solid #eee; 
        }
        
        /* Inputs & Buttons */
        input, select { 
            padding: 12px; 
            border: 1px solid #ddd; 
            border-radius: 8px; 
            width: 100%; 
            box-sizing: border-box; 
            margin-bottom: 15px; 
            font-size: 14px; 
        }

        .btn { 
            padding: 12px 20px; 
            border: none; 
            border-radius: 8px; 
            cursor: pointer; 
            font-weight: bold; 
            transition: 0.3s; 
            text-decoration: none; 
            display: inline-block; 
            text-align: center; 
        }

        .btn-green { 
            background: var(--primary); 
            color: white; 
            width: 100%; 
        }

        .btn-red { 
            background: #e74c3c; 
            color: white; 
            font-size: 12px; 
            padding: 5px 10px; 
        }

        .btn-logout { 
            background: #34495e; 
            color: white; 
        }

        .btn-logout:hover { 
            background: #000; 
        }
    </style>
</head>
<body>

<div class="main-container">
    <div class="header">
        <div>
            <h1 style="margin:0; font-size: 24px; color: var(--dark);">VESA Admin Panel</h1>
            <span class="role-badge <?php echo $_SESSION['arole']; ?>">
                Logged in as: <?php echo $_SESSION['aname']; ?> (<?php echo $_SESSION['arole']; ?>)
            </span>
        </div>
        <a href="?logout=1" class="btn btn-logout">Logout System</a>
    </div>

    <?php if(isset($_GET['msg'])): ?>
        <div style="background:#d4edda; color:#155724; padding:15px; border-radius:10px; margin-bottom:25px; border: 1px solid #c3e6cb;">
            <b>Notice:</b> <?php echo htmlspecialchars($_GET['msg']); ?>
        </div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-card">
            <h3>Eligible Students</h3>
            <p><?php echo number_format($total_eligible); ?></p>
        </div>
        <div class="stat-card">
            <h3>Registered Voters</h3>
            <p><?php echo number_format($total_registered); ?></p>
        </div>
        <div class="stat-card">
            <h3>Total Votes Cast</h3>
            <p style="color: var(--primary);"><?php echo number_format($total_voted); ?></p>
        </div>
        <div class="stat-card">
            <h3>Yet to Vote</h3>
            <p style="color: #e67e22;"><?php echo number_format($not_voted); ?></p>
        </div>

        <!-- <div class="card" style="border-top: 4px solid #e74c3c;">
    <h2 style="color:#e74c3c;">Security: Potential Fraud Log</h2>
    <p style="font-size:12px; color:#666;">The following Device IDs were detected attempting to vote with multiple accounts but were blocked by the system.</p>
    <table>
        <thead>
            <tr>
                <th>Device Signature</th>
                <th>IP Address</th>
                <th>Users Involved</th>
            </tr>
        </thead>
        <tbody>
            <?php
            // Security Query: Find devices used by more than 1 account
                $suspicious = $pdo->query("SELECT device_id, ip_address, COUNT(DISTINCT user_id) as user_count 
                          FROM vote_log 
                          GROUP BY device_id 
                          HAVING user_count > 1")->fetchAll();
            
            foreach ($suspicious as $row): ?>
            <tr style="background:#fff5f5;">
                <td style="font-family:monospace; font-size:11px;"><?php echo $row['device_id']; ?></td>
                <td><?php echo $row['ip_address']; ?></td>
                <td style="color:#c0392b; font-weight:bold;"><?php echo $row['user_count']; ?> Accounts</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div> -->
    </div>

    <div class="dashboard-grid">
        <div class="left-col">
            
            <?php if($_SESSION['arole'] == 'super'): ?>
            <div class="card">
                <h2>Add New Candidate</h2>
                <form method="POST" action="process_candidate.php" enctype="multipart/form-data">
                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <input name="name" placeholder="Candidate Full Name" required>
                        <input name="position" placeholder="Position (e.g. President)" required>
                    </div>
                    <select name="department" required>
                        <option value="" disabled selected>Select Department</option>
                        <option value="Agric Education">Agric Education</option>
                        <option value="Business Education">Business Education</option>
                        <option value="Computer and Robotics Education">Computer and Robotics Education</option>
                        <option value="Home Economics and Hospitality Management Education">Home Economics and Hospitality Management Education</option>
                        <option value="Industrial and Technical Education">Industrial and Technical Education</option>
                    </select>
                    <label style="font-size: 12px; color: #666; display:block; margin-bottom: 5px;">Candidate Image:</label>
                    <input type="file" name="image" accept="image/*" required>
                    <button type="submit" class="btn btn-green">Save Candidate to Database</button>
                </form>
            </div>
            <?php endif; ?>

            <div class="card">
                <h2>Live Standings (Actual Figures)</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Candidate Details</th>
                            <th>Position</th>
                            <th>Actual Votes</th>
                            <?php if($_SESSION['arole']=='super') echo "<th>Action</th>"; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($candidates as $c): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($c['name']); ?></strong><br>
                                <small style="color:#888;"><?php echo htmlspecialchars($c['department']); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($c['position']); ?></td>
                            <td><b style="font-size: 18px; color: var(--primary);"><?php echo $c['vote_count']; ?></b></td>
                            <?php if($_SESSION['arole'] == 'super'): ?>
                                <td><a href="?delete=<?php echo $c['id']; ?>" class="btn btn-red" onclick="return confirm('Delete this candidate?')">Remove</a></td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="card" style="border-top: 4px solid var(--danger);">
                <h2 style="color:var(--danger);">Security: Suspicious Device Activity</h2>
                <p style="font-size:12px; color:#666; margin-bottom:15px;">List of devices used to cast more than one vote. Note: System blocks these attempts automatically.</p>
                <table>
                    <thead><tr><th>Device ID (Signature)</th><th>IP Address</th><th>Accounts</th></tr></thead>
                    <tbody>
                        <?php if(empty($suspicious)): ?>
                            <tr><td colspan="3" style="text-align:center; color:#888;">No multi-account attempts detected.</td></tr>
                        <?php else: ?>
                            <?php foreach($suspicious as $row): ?>
                            <tr style="background:#fffafa;">
                                <td style="font-family:monospace; font-size:11px;"><?php echo $row['device_id']; ?></td>
                                <td><?php echo $row['ip_address']; ?></td>
                                <td style="color:var(--danger); font-weight:bold;"><?php echo $row['user_count']; ?> Students</td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
        </div>
        </div>

        <div class="right-col">
            
            <?php if($_SESSION['arole'] == 'super'): ?>
            <div class="card" style="border-top: 4px solid #8e44ad;">
                <h2>Election Schedule</h2>
                <form method="POST">
                    <label style="font-size:12px; font-weight:bold;">Registration Window Opens:</label>
                    <input type="datetime-local" name="start_date" value="<?php echo date('Y-m-d\TH:i', strtotime($settings['reg_start'])); ?>" required>
                    <label style="font-size:12px; font-weight:bold;">Registration Window Closes:</label>
                    <input type="datetime-local" name="end_date" value="<?php echo date('Y-m-d\TH:i', strtotime($settings['reg_end'])); ?>" required>
                    <button name="update_dates" class="btn" style="background:#8e44ad; color:white; width:100%;">Save New Schedule</button>
                </form>
            </div>

            <div class="card">
                <h2>System Management</h2>
                <a href="import_students.php" class="btn import-btn" style="background: #3498db; color:white; width:90%; margin-bottom:10px;">Import Approved CSV</a>
                <a href="reset_votes.php" onclick="return confirm('WARNING: This will wipe all current votes. Proceed?')" class="btn" style="background:#e74c3c; color:white; width:90%;">Reset All Vote Data</a>
                
                <h2 style="margin-top:30px;">Admin Accounts</h2>
                <form method="POST" action="process_admin.php">
                    <input name="username" placeholder="New Admin Username" required>
                    <input type="password" name="password" placeholder="New Admin Password" required>
                    <button type="submit" class="btn" style="background:var(--dark); color:white; width:100%;">Add Editor Account</button>
                </form>
                
                <div style="margin-top:15px; font-size:13px; color: #555;">
                    <b>Current Editors:</b>
                    <ul style="padding-left: 20px;">
                        <?php 
                        $staff = $pdo->query("SELECT username FROM admins WHERE role='editor'")->fetchAll();
                        foreach($staff as $s) {
                            echo "<li>" . htmlspecialchars($s['username']) . " <a href='delete_staff.php?name=".$s['username']."' style='color:#e74c3c; text-decoration:none;'>[Delete]</a></li>";
                        }
                        ?>
                    </ul>
                </div>
            </div>
            <?php else: ?>
            <div class="card" style="background: #e8f4fd;">
                <h2>Editor Notice</h2>
                <p style="font-size: 14px; color: #34495e; line-height: 1.6;">
                    You are logged in with <b>View-Only</b> permissions. You can monitor the live statistics and candidate standings, but you cannot modify the election schedule or candidate list.
                </p>
                <p style="font-size: 12px; color: #7f8c8d;">
                    Contact the Super Admin if you require data modifications.
                </p>
            </div>
            <?php endif; ?>

            <div class="card">
                <h2>Result Visibility</h2>
                <form method="POST" action="toggle_results.php">
                    <p>Current Status: <strong><?php echo ($settings['show_results'] ? 'Visible' : 'Hidden'); ?></strong></p>
                    <button name="toggle" class="btn" style="background:<?php echo $settings['show_results'] ? '#e67e22' : '#27ae60'; ?>; color:white; width:100%;">
                        <?php echo $settings['show_results'] ? 'Hide Results from Voters' : 'Make Results Public'; ?>
                    </button>
                </form>
            </div>

            <div class="card">
                <h2>Reporting & Printing</h2>
                <button onclick="window.print()" class="btn btn-blue" style="width:100%; margin-bottom:10px;">Print Full Election Analysis</button>
                
                <a href="print_winnings.php" target="_blank" class="btn" style="background:#34495e; color:white; width:100%; display:block; text-decoration:none; text-align:center;">Print Candidate Winnings</a>
            </div>

        </div>
    </div>
</div>

</body>
</html>






/* --- 2. IMPROVED MULTI-ACCOUNT DETECTION (24-HOUR WINDOW) --- */
// Only blocks if the device was used by another user IN THE LAST 24 HOURS
$cooldown_stmt = $pdo->prepare("
    SELECT vote_time 
    FROM vote_log 
    WHERE (device_id = ? OR ip_address = ?) 
    AND vote_time > NOW() - INTERVAL 1 MINUTE 
    LIMIT 1
");
$cooldown_stmt->execute([$device_id, $ip_address]);
$recent_activity = $cooldown_stmt->fetch();

if ($recent_activity) {
    die("<div style='text-align:center; padding:50px; font-family:sans-serif; background:#fff; margin-top: 30px'>
            <h1 style='color:#e67e22;'>SECURITY COOLDOWN</h1>
            <p>To ensure election integrity, voting with more than one account on this device/connection is <b>NOT ALLOWED</b>.</p>
            <a href='logout.php' style='color:#2980b9;'>Logout</a>
         </div>");
}




<?php
$host = 'localhost'; $db = 'vesa_voting'; $user = 'root'; $pass = ''; 
try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die("Database Error."); }
?>






<?php
// Fetch current settings
$stmt = $pdo->query("SELECT * FROM settings WHERE id = 1");
$settings = $stmt->fetch();

$is_active = $settings['election_status'];
$start_time = $settings['election_start_time'];
$now = date('Y-m-d H:i:s');

// This variable tells us if the "Green Light" is actually on
$voting_is_live = ($is_active == 1 && $start_time !== null && $now >= $start_time);
?>

<div class="card" style="border-top: 4px solid <?php echo $voting_is_live ? '#27ae60' : '#e74c3c'; ?>;">
    <h2>Election Master Control</h2>
    <form method="POST" action="update_election.php">
        <label style="font-size:12px; font-weight:bold;">1. Set Starting Date/Time:</label>
        <input type="datetime-local" name="start_time" 
               value="<?php echo $start_time ? date('Y-m-d\TH:i', strtotime($start_time)) : ''; ?>" required>
        
        <div style="margin: 15px 0; padding: 10px; background: #f9f9f9; border-radius: 8px;">
            <p>2. Manual Status: <strong><?php echo $is_active ? 'ENABLED' : 'DISABLED'; ?></strong></p>
            <button name="toggle_status" value="<?php echo $is_active ? '0' : '1'; ?>" 
                    class="btn" style="background: <?php echo $is_active ? '#e67e22' : '#27ae60'; ?>; color:white; width:100%;">
                <?php echo $is_active ? 'Click to Enable' : 'Click to Disable'; ?>
            </button>
        </div>
        
        <button type="submit" name="save_settings" class="btn btn-blue" style="width:100%;">Save Control Settings</button>
    </form>
    
    <p style="text-align:center; margin-top:15px;">
        System Status: <?php echo $voting_is_live ? '<b style="color:green;">● LIVE / ACCEPTING VOTES</b>' : '<b style="color:red;">● LOCKED</b>'; ?>
    </p>
</div>