<?php
require 'db_connect.php';
date_default_timezone_set('Africa/Lagos');

// 1. Fetch Election Settings
$dates = $pdo->query("SELECT * FROM settings WHERE id=1")->fetch();

// Convert strings to timestamps for a bulletproof comparison
$now_ts = time();
$start_ts = strtotime($dates['reg_start']);
$end_ts = strtotime($dates['reg_end']);

// The system now compares numbers instead of text
$is_open = ($now_ts >= $start_ts && $now_ts <= $end_ts);

// --- DEBUG TEST ---
// If you want to FORCE the form to show regardless of time, change this to: $is_open = true;
// $is_open = true; 
// ------------------

$err = "";
// ... rest of your code ...

$reg_success = false;
$registered_name = "";

if (isset($_POST['reg'])) {
    if (!$is_open) {
        $err = "Registration has officially closed.";
    } else {
        $matric = trim($_POST['matric']);
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $dept = $_POST['dept'];
        $level = $_POST['level'];
        $pass = $_POST['pass'];

        // 2. Check if student is on the approved list (matches your import code)
        $check = $pdo->prepare("SELECT * FROM eligible_students WHERE matric_no = ?");
        $check->execute([$matric]);
        
        if ($check->rowCount() > 0) {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            try {
                // Stores student in the 'users' table
                $stmt = $pdo->prepare("INSERT INTO users (full_name, email, department, matric_no, level, password_hash) VALUES (?,?,?,?,?,?)");
                $stmt->execute([$name, $email, $dept, $matric, $level, $hash]);
                
                $reg_success = true;
                $registered_name = $name;
            } catch (PDOException $e) {
                $err = "This Matric Number is already registered.";
            }
        } else { 
            $err = "Matric Number not found in the approved VESA list. Please contact an admin."; 
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style.css">
    <link rel="icon" type="image/png" href="favion.jpg">
    <title>VESA Student Registration</title>
    <style>
        .register-container { 
            max-width: 500px; 
            margin: 40px auto; 
            background: white; 
            padding: 30px; 
            border-radius: 12px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.1); 
        }

        .timer-box { 
            background: #e74c3c; 
            color: white; 
            padding: 15px; 
            text-align: center; 
            border-radius: 8px; 
            margin-bottom: 20px; 
            font-weight: bold; 
            font-size: 1.5rem; 
        }

        .closed-msg { 
            background: #000; 
            color: white; 
            padding: 20px; 
            margin-top: 20px;
            text-align: center; 
            border-radius: 8px; 
            font-weight: bold; 
        }

        input, select { 
            width: 100%; 
            padding: 12px; 
            margin: 10px 0; 
            border: 1px solid #ddd; 
            border-radius: 6px; 
            box-sizing: border-box; 
        }

        button { 
            width: 100%; 
            padding: 15px; 
            background: #27ae60; 
            color: white; 
            border: none; 
            border-radius: 6px; 
            font-weight: bold; 
            cursor: pointer; 
            font-size: 1rem; 
        }
        
        .note { 
            font-size: 14px; 
            color: #666; 
            background: #f9f9f9; 
            padding: 10px; 
            border-left: 4px solid #3498db; 
            margin-bottom: 15px;
        }

        .error { 
            color: #e74c3c; 
            font-weight: bold; 
            text-align: center; 
            margin-bottom: 10px; 
        }
    </style>
    <script>
    function timer() {
        let end = new Date("<?php echo date('Y-m-d\TH:i:s', strtotime($dates['reg_end'])); ?>").getTime();
        let x = setInterval(function() {
            let now = new Date().getTime();
            let d = end - now;

            if (d < 0) {
                clearInterval(x);
                let tElement = document.getElementById("t");
                if(tElement) {
                    tElement.innerHTML = "REGISTRATION HAS ENDED";
                    tElement.className = "closed-msg";
                }
                let formElement = document.getElementById("regForm");
                if(formElement) formElement.style.display = "none";
                return;
            }

            let days = Math.floor(d / (1000 * 60 * 60 * 24));
            let hours = Math.floor((d % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            let minutes = Math.floor((d % (1000 * 60 * 60)) / (1000 * 60));
            let seconds = Math.floor((d % (1000 * 60)) / 1000);

            document.getElementById("t").innerHTML = days + "d " + hours + "h " + minutes + "m " + seconds + "s ";
        }, 1000);
    }
    </script>
</head>
<body onload="timer()" style="background: #f0f2f5; font-family: 'Segoe UI', Arial, sans-serif;">

<div class="register-container">
    <h2 style="text-align:center; color:#2c3e50; margin-top:0;">VESA Voters' Registration</h2>
    
    <?php if($reg_success): ?>
        <div class="success-box">
            <h3 style="margin-top:0;">Registration Successful! ✅</h3>
            <p>Thank you, <strong><?php echo htmlspecialchars($registered_name); ?></strong>. Your details have been verified.</p>
            <p style="font-weight:bold;">You can now login to cast your vote once the voting period starts. <b>Remember! Vote wisely</b></p>
            <br>
            <a href="index.php" style="display:inline-block; padding:10px 20px; background:#28a745; color:white; text-decoration:none; border-radius:5px;">Go to Login Page</a>
        </div>
    <?php else: ?>
        <p style="text-align:center; margin-bottom:5px; font-size:14px; color:#666;">Time Remaining:</p>
        <div id="t" class="timer-box">Calculating...</div>

        <?php if(!$is_open): ?>
            <div class="closed-msg">REGISTRATION IS CURRENTLY CLOSED</div>
            <p style="text-align:center; margin-top:20px;"><a href="index.php">Back to Login</a></p>
        <?php else: ?>
            <div id="regForm">
                <?php if($err) echo "<p class='error'>$err</p>"; ?>

                <p class="note"><strong>PLEASE NOTE:</strong> For Level, input your level for the just ended session (e.g., those with matric number 2024/*** use 100 Level, those with matric number 2023/*** use 200 level, those with Matric number 2022/*** use 300 level and those with matric number 2021 and below but your name is on the class list, use 400 level) to ensure smooth validation and to accomodate the just graduated ex-400 level students. Thank you.</p>
                
                <form method="POST">
                    <input name="name" placeholder="Full Name (Surname First)" required>
                    <input type="email" name="email" placeholder="Email Address" required>
                    <input name="matric" placeholder="Matric No (e.g. 2024/123456)" required maxlength="11">
                    
                    <select name="dept" required>
                        <option value="" disabled selected>Select Department</option>
                        <option value="Agric Education">Agric Education</option>
                        <option value="Business Education">Business Education</option>
                        <option value="Computer and Robotics Education">Computer and Robotics Education</option>
                        <option value="Home Economics and Hospitality Management Education">Home Economics and Hospitality Management Education</option>
                        <option value="Industrial and Technical Education">Industrial and Technical Education</option>
                    </select>

                    <select name="level" required>
                        <option value="" disabled selected>Select Level</option>
                        <option value="100 Level">100 Level</option>
                        <option value="200 Level">200 Level</option>
                        <option value="300 Level">300 Level</option>
                        <option value="400 Level">400 Level</option>
                    </select>

                    
    <div style="position: relative; width: 100%;">
        <input type="password" name="pass" id="password_input" placeholder="Create Secret Password" required 
           style="width: 100%; padding-right: 40px;">
        <span id="togglePassword" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); cursor: pointer; font-size: 18px;">
        👁️ </span>
    </div>
                    <button name="reg" type="submit">REGISTER AS VOTER</button>
                </form>
                <p style="text-align:center; font-size:14px; margin-top:15px;">Already have an account? <a href="index.php">Login here</a></p>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<footer>
    <?php include 'footer.php' ?>
</footer>

<script>
    const togglePassword = document.querySelector('#togglePassword');
    const password = document.querySelector('#password_input');

    togglePassword.addEventListener('click', function (e) {
        // toggle the type attribute
        const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
        password.setAttribute('type', type);
        
        // toggle the eye icon (Optional: change the emoji)
        this.textContent = type === 'password' ? '👁️' : '🙈';
    });
</script>

</body>
</html>






<p style="text-align: center">Already have an account? - <a href="index.php">Login</a></p>