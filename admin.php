<?php
session_start();
require 'db_connect.php';


if (isset($_POST['admin_login'])) {
    $user = trim($_POST['user']);
    $pass = trim($_POST['pass']);
    
    // 1. Find the admin by the NEW username
    $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ?");
    $stmt->execute([$user]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    // 2. Verify the password and ensure the bypass is GONE
    if ($admin && password_verify($pass, $admin['password_hash'])) {
        $_SESSION['aid'] = $admin['id'];
        $_SESSION['aname'] = $admin['username'];
        $_SESSION['arole'] = $admin['role']; 
        header("Location: admin.php");
        exit;
    } else {
        // If it fails, we show this error
        $error = "Incorrect Username or Password";
    }
}

    // This version ignores the password and just checks the username
    // if ($admin && $user === 'vesa_head') {
    //     $_SESSION['aid'] = $admin['id'];
    //     $_SESSION['aname'] = $admin['username'];
    //     $_SESSION['arole'] = $admin['role']; 
    //     header("Location: admin.php");
    //     exit;
    // } else {
    //     $error = "User not found in database.";
    // }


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
    <link rel="icon" type="image/png" href="favion.jpg">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { 
            background:#f4f7f6; 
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
        // strtotime cleans up the 'T' and ensures MySQL can read it
        $clean_start = date('Y-m-d H:i:s', strtotime($_POST['start_date']));
        $clean_end = date('Y-m-d H:i:s', strtotime($_POST['end_date']));
    
        $stmt = $pdo->prepare("UPDATE settings SET reg_start = ?, reg_end = ? WHERE id = 1");
        $stmt->execute([$clean_start, $clean_end]);
        
        header("Location: admin.php?msg=Registration dates updated and formatted.");
        exit;
    }
}

// --- 5. FETCH STATISTICS & SECURITY LOGS ---
$total_eligible = $pdo->query("SELECT COUNT(*) FROM eligible_students")->fetchColumn();
$total_registered = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_voted = $pdo->query("SELECT COUNT(*) FROM users WHERE voted = 1")->fetchColumn();
$not_voted = $total_registered - $total_voted;

$settings = $pdo->query("SELECT * FROM settings WHERE id=1")->fetch();

/* --- POSITION HIERARCHY LOGIC --- */
$hierarchy = "'President', 'Vice President', 'Secretary General', 'Assistant Secretary General', 'Financial Secretary', 'Treasurer', 'Director of Welfare', 'Director of Socials (DOS)', 'Director of Games (DOG)', 'Public Relation Officer (PRO)'";

// Update your candidates fetch query to use this order
$candidates = $pdo->query("SELECT * FROM candidates ORDER BY FIELD(position, $hierarchy), name ASC")->fetchAll();

// Security Query: Find devices used by more than 1 account
$suspicious = $pdo->query("SELECT device_id, ip_address, COUNT(DISTINCT user_id) as user_count 
                          FROM vote_log 
                          GROUP BY device_id 
                          HAVING user_count > 1")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>VESA Admin Dashboard</title>
    <link rel="icon" type="image/png" href="favion.jpg">
    <style>
        :root { 
            --primary: #27ae60; 
            --dark: #2c3e50; 
            --bg: #f0f2f5; 
            --danger: #e74c3c; 
            --blue: #3498db; 
        }
        body { 
            background: var(--bg); 
            font-family: 'Segoe UI', Arial, sans-serif; 
            margin: 0; 
            padding: 20px; 
        }

        .main-container { 
            max-width: 1200px; 
            margin: 0 auto; 
        }
        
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

        .dashboard-grid {
            display: grid; 
            grid-template-columns: 2fr 1.2fr; 
            gap: 25px; 
        }

        @media (max-width: 900px) { 
            .dashboard-grid { grid-template-columns: 1fr; 
            } 
        }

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
        
        table { 
            width: 100%; 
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
            font-size: 14px; 
        }
        
        input, select { 
            padding: 12px; 
            border: 1px solid #ddd; 
            border-radius: 8px; 
            width: 100%; 
            box-sizing: border-box; 
            margin-bottom: 15px; 
            font-size: 14px; 
            background: #fff; 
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
            color: white; width: 100%; 
        }

        .btn-blue { 
            background: var(--blue); 
            color: white; 
        }

        .btn-red { 
            background: var(--danger); 
            color: white; 
            font-size: 12px; 
            padding: 5px 10px; 
        }

        .btn-logout { 
            background: #34495e; 
            color: white; 
        }

        @media print {
            .btn, .header, .card form, .right-col .card:not(:last-child), .btn-red { display: none !important; }
            body { 
                padding: 0; 
                background: white; 
            }
            .card { 
                box-shadow: none; 
                border: 1px solid #eee; 
            }
        }
    </style>
</head>
<body>

<div class="main-container">
    <div class="header">
        <div>
            <h1 style="margin:0; font-size: 24px; color: var(--dark);">VESA Admin Console</h1>
            <span class="role-badge <?php echo $_SESSION['arole']; ?>">
                <?php echo $_SESSION['aname']; ?> (<?php echo $_SESSION['arole']; ?>)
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
        <div class="stat-card"><h3>Eligible Students</h3><p><?php echo number_format($total_eligible); ?></p></div>
        <div class="stat-card"><h3>Registered Voters</h3><p><?php echo number_format($total_registered); ?></p></div>
        <div class="stat-card"><h3>Total Votes Cast</h3><p style="color: var(--primary);"><?php echo number_format($total_voted); ?></p></div>
        <div class="stat-card"><h3>Yet to Vote</h3><p style="color: #e67e22;"><?php echo number_format($not_voted); ?></p></div>
    </div>


    

    <div class="dashboard-grid">
        <div class="left-col">
            
            <?php if($_SESSION['arole'] == 'super'): ?>
            <div class="card">
                <h2>Add New Candidate</h2>
                <form method="POST" action="process_candidate.php" enctype="multipart/form-data">
                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <input name="name" placeholder="Full Name" required>
                        
                        <select name="position" required>
                            <option value="" disabled selected>Select Position</option>
                            <option value="President">President</option>
                            <option value="Vice President">Vice President</option>
                            <option value="Secretary General">Secretary General</option>
                            <option value="Assistant Secretary General">Assistant Secretary General</option>
                            <option value="Financial Secretary">Financial Secretary</option>
                            <option value="Treasurer">Treasurer</option>
                            <option value="Director of Welfare">Director of Welfare</option>
                            <option value="Director of Socials (DOS)">Director of Socials (DOS)</option>
                            <option value="Director of Games (DOG)">Director of Games (DOG) </option>
                            <option value="Public Relation Officer (PRO)">Public Relation Officer (PRO)</option>
                        </select>
                    </div>

                    <select name="department" required>
                        <option value="" disabled selected>Select Department</option>
                        <option value="Agric Education">Agric Education</option>
                        <option value="Business Education">Business Education</option>
                        <option value="Computer and Robotics Education">Computer and Robotics Education</option>
                        <option value="Home Economics and Hospitality Management Education">Home Economics and Hospitality Management Education</option>
                        <option value="Industrial and Technical Education">Industrial and Technical Education</option>
                    </select>

                    <label style="font-size:11px; color:#666;">Candidate Image:</label>
                    <input type="file" name="image" accept="image/*" required>
                    <button type="submit" class="btn btn-green">Save Candidate</button>
                </form>
            </div>
            <?php endif; ?>

            <div class="card">
                <h2>Live Standings (Sorted by Hierarchy)</h2>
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
                <table>
                    <thead><tr><th>Device Signature</th><th>IP Address</th><th>Users</th></tr></thead>
                    <tbody>
                        <?php if(empty($suspicious)): ?>
                            <tr><td colspan="3" style="text-align:center; color:#888;">No fraudulent attempts detected.</td></tr>
                        <?php else: ?>
                            <?php foreach($suspicious as $row): ?>
                            <tr style="background:#fffafa;">
                                <td style="font-family:monospace; font-size:11px;"><?php echo $row['device_id']; ?></td>
                                <td><?php echo $row['ip_address']; ?></td>
                                <td style="color:var(--danger); font-weight:bold;"><?php echo $row['user_count']; ?> Users</td>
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
                <h2>Election Registration Schedule</h2>
                <form method="POST">
                    <label style="font-size:11px; font-weight:bold;">Start Date/Time:</label>
                    <input type="datetime-local" name="start_date" value="<?php echo date('Y-m-d\TH:i', strtotime($settings['reg_start'])); ?>" required>
                    <label style="font-size:11px; font-weight:bold;">End Date/Time:</label>
                    <input type="datetime-local" name="end_date" value="<?php echo date('Y-m-d\TH:i', strtotime($settings['reg_end'])); ?>" required>
                    <button name="update_dates" class="btn" style="background:#8e44ad; color:white; width:100%;">Update Schedule</button>
                </form>
            </div>

            <?php
                //VOTING SCHEDURE
                // Fetch current settings
                $stmt = $pdo->query("SELECT * FROM settings WHERE id = 1");
                $settings = $stmt->fetch();

                $is_active = $settings['election_status'];
                $start_time = $settings['election_start_time'];
                $now = date('Y-m-d H:i:s');

                // This variable tells us if the "Green Light" is actually on
                // Requires ONLY the Time
                $voting_is_live = ($now >= $settings['election_start_time']);
                ?>

                <div class="card" style="border-top: 4px solid <?php echo $voting_is_live ? '#27ae60' : '#e74c3c'; ?>;">
                    <h2>Election Voting Master Control</h2>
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

            <div class="card">
                <h2>System Management</h2>
                <a href="import_students.php" class="btn btn-blue" style="width:90%; margin-bottom:10px;">Import Student List (CSV)</a>
                <a href="reset_votes.php" onclick="return confirm('WARNING: This will wipe all current votes. Proceed?')" class="btn" style="background:var(--danger); color:white; width:90%;">Reset Election Data</a>
                <hr style="margin:20px 0; border:0; border-top:1px solid #eee;">
                <h2>Add Editor Account</h2>
                <form method="POST" action="process_admin.php">
                    <input name="username" placeholder="Username" required>
                    <input type="password" name="password" placeholder="Password" required>
                    <button type="submit" class="btn btn-logout" style="width:100%;">Create Account</button>
                </form>
            </div>
            <?php endif; ?>

            <?php if($_SESSION['arole'] == 'super'): ?>
            <div class="card">
                <h2>Result Visibility</h2>
                <form method="POST" action="toggle_results.php">
                    <?php $isVisible = $settings['show_results'] ?? 0; ?>
                    <p>Status: <strong><?php echo ($isVisible ? '<span style="color:green;">PUBLIC</span>' : '<span style="color:red;">HIDDEN</span>'); ?></strong></p> 
                    <button name="toggle" class="btn" style="background:<?php echo $isVisible ? '#e67e22' : '#27ae60'; ?>; color:white; width:100%;">
                        <?php echo $isVisible ? 'Hide Results from Voters' : 'Release Results to Voters'; ?>
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <div class="card">
                <h2>Reporting & Printing</h2>
                <button onclick="window.print()" class="btn btn-blue" style="width:100%; margin-bottom:10px;">Print Analysis (Screen)</button>
                <a href="print_winnings.php" target="_blank" class="btn" style="background:#34495e; color:white; width:90%; display:block; text-decoration:none;">Print Official Winnings</a>
            </div>
        </div>
    </div>
</div>


</body>
</html>