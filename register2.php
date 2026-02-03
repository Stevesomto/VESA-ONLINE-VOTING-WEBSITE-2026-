<?php
require 'db_connect.php';
date_default_timezone_set('Africa/Lagos');

$dates = $pdo->query("SELECT * FROM settings WHERE id=1")->fetch();
$now_ts = time();
$start_ts = strtotime($dates['reg_start']);
$end_ts = strtotime($dates['reg_end']);
$is_open = ($now_ts >= $start_ts && $now_ts <= $end_ts);

$err = "";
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
        
        // --- NEW FIELDS FROM PRESIDENT ---
        $acc_num = trim($_POST['acc_num']);
        $bank = trim($_POST['bank']);
        $nin = trim($_POST['nin']);

        $check = $pdo->prepare("SELECT * FROM eligible_students WHERE matric_no = ?");
        $check->execute([$matric]);
        
        if ($check->rowCount() > 0) {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            try {
                // Updated INSERT to include account, bank, and nin
                $stmt = $pdo->prepare("INSERT INTO users (full_name, email, department, matric_no, level, password_hash, account_number, bank_name, nin) VALUES (?,?,?,?,?,?,?,?,?)");
                $stmt->execute([$name, $email, $dept, $matric, $level, $hash, $acc_num, $bank, $nin]);
                
                $reg_success = true;
                $registered_name = $name;
            } catch (PDOException $e) {
                $err = "This Matric Number or NIN is already registered.";
            }
        } else { 
            $err = "Matric Number not found in the approved VESA list."; 
        }
    }
}
?>

<div class="register-container">
    <h2 style="text-align:center; color:#2c3e50;">VESA Voters' Registration</h2>
    
    <?php if($reg_success): ?>
        <?php else: ?>
        <div id="t" class="timer-box">Calculating...</div>

        <?php if(!$is_open): ?>
            <div class="closed-msg">REGISTRATION IS CLOSED</div>
        <?php else: ?>
            <div id="regForm">
                <?php if($err) echo "<p class='error'>$err</p>"; ?>
                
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

                    <input name="acc_num" placeholder="Bank Account Number" required maxlength="10" pattern="\d{10}">
                    <input name="bank" placeholder="Bank Name (e.g. UBA, Access)" required>
                    <input name="nin" placeholder="11-Digit NIN" required maxlength="11" pattern="\d{11}">

                    <div style="position: relative; width: 100%;">
                        <input type="password" name="pass" id="password_input" placeholder="Create Password" required style="width: 100%; padding-right: 40px;">
                        <span id="togglePassword" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); cursor: pointer;">👁️</span>
                    </div>

                    <button name="reg" type="submit">REGISTER AS VOTER</button>
                </form>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>