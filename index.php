<?php
require 'db_connect.php'; 
session_start(); 
$msg = "";

// --- 1. LOGIN LOGIC ---
if (isset($_POST['login'])) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE matric_no = ?");
    $stmt->execute([$_POST['matric']]);
    $u = $stmt->fetch();
    if ($u && password_verify($_POST['pass'], $u['password_hash'])) {
        $_SESSION['user_id'] = $u['id']; 
        $_SESSION['name'] = $u['full_name'];
        header("Location: vote.php");
        exit;
    } else { 
        $msg = "<b style='color:red;'>Invalid Matric or Password.</b>"; 
    }
}

// --- 2. FETCH RESULT VISIBILITY STATUS ---
$stmt = $pdo->query("SELECT show_results FROM settings WHERE id = 1");
$resStatus = $stmt->fetch();
$areResultsPublic = $resStatus['show_results'] ?? 0;
?>

<!DOCTYPE html>
<html>
<head>
    <title>VESA Voters Login</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .register-ends {
            text-align: center;
            color: red;
        }

        a {
            color: #000000;
            text-decoration: none;
        }

        .container {
            margin: 10% auto 50px;  
            width: 85%;
            max-width: 450px; /* Kept it centered and neat */
            background: #fff;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        input {
            width: 100%;
            padding: 12px;
            margin: 10px 0;
            border: 1px solid #ddd;
            border-radius: 8px;
            box-sizing: border-box;
        }

        button {
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
            margin-top: 10px;
        }

        .login-btn {
            background: #27ae60;
            color: white;
        }

        .result-btn {
            background: #3498db;
            color: white;
        }

        .result-btn-disabled {
            background: #95a5a6;
            color: white;
            cursor: not-allowed;
        }
    </style>
</head>

<body>
<div class="container">
    <h1 style="text-align:center;">VESA Voters Login</h1>
    <p style="text-align:center;"><?php echo $msg; ?></p>
    <p class="register-ends">Enter your Matric number and password to login</p>

    <form method="POST">
        <input name="matric" placeholder="Matric No" required>
        <div style="position: relative; width: 100%;">
    <input type="password" name="pass" id="password_input" placeholder="Enter Password" required 
           style="width: 100%; padding-right: 40px;">
    
    <span id="togglePassword" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); cursor: pointer; font-size: 18px;">
        👁️
    </span>
</div>
        <button name="login" class="login-btn">Login</button>
    </form>

    <div style="margin-top: 15px;">
        <?php if ($areResultsPublic): ?>
            <a href="view_results.php">
                <button type="button" class="result-btn">View Election Results</button>
            </a>
        <?php else: ?>
            <button type="button" class="result-btn-disabled" onclick="alert('The election results are not yet ready. Please check back later!')">
                View Result (Not Ready)
            </button>
        <?php endif; ?>
    </div>

    <center><br>
        <a href="register.php">Register</a> | 
        <a href="forgot_password.php">Forgot Password?</a> 
    </center>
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