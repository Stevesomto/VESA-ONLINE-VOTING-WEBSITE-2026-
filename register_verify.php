<?php
require __DIR__ . '/includes/bootstrap.php';

$registered = $_SESSION['registered'] ?? null;
$pending = otp_pending('register');
$email = normalize_email(post('email'));

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($pending || post('action') === 'verify')) {
    if ($pending && post('action') === 'resend') {
        otp_resend('register');
        redirect('register_verify.php');
    }
    if ($pending && post('action') === 'cancel') {
        unset($_SESSION['otp']['register']);
        redirect('register.php');
    }

    if (!registration_open()) {
        unset($_SESSION['otp']['register']);
        flash('error', 'Registration is not open.');
        redirect('register.php');
    }

    $result = $pending ? otp_verify('register', post('code')) : otp_verify_by_email('register', $email, post('code'));
    if ($result['ok']) {
        $p = $result['payload'];
        foreach (['full_name', 'email', 'matric_no', 'department', 'level', 'password_hash'] as $key) {
            if (empty($p[$key])) {
                flash('error', 'Your registration details expired. Please fill in the form again.');
                redirect('register.php');
            }
        }
        if (device_registration_limit_reached()) {
            audit('voter:' . $p['matric_no'], 'registration_rejected', 'this device already registered an account');
            flash('error', DEVICE_LIMIT_ERROR);
            redirect('register.php');
        }
        $pdo = db();
        try {
            $pdo->beginTransaction();
            // Claim the roll entry: only succeeds if it is still unclaimed.
            $claim = $pdo->prepare('UPDATE roll SET claimed_at = ? WHERE matric_no = ? AND claimed_at IS NULL');
            $claim->execute([now_sql(), $p['matric_no']]);
            if ($claim->rowCount() !== 1) {
                throw new RuntimeException('claimed');
            }
            $pdo->prepare('INSERT INTO voters (matric_no, full_name, email, department, level, password_hash, email_verified_at, created_at, reg_ip, reg_user_agent, reg_device_hash)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$p['matric_no'], $p['full_name'], $p['email'], $p['department'], $p['level'], $p['password_hash'], now_sql(), now_sql(),
                    client_ip(), substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), device_hash()]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (!($e instanceof RuntimeException) && !($e instanceof PDOException && $e->getCode() === '23000')) {
                throw $e;
            }
            audit('voter:' . $p['matric_no'], 'registration_rejected', 'claimed during verification');
            flash('error', REGISTRATION_GENERIC_ERROR);
            redirect('register.php');
        }
        audit('voter:' . $p['matric_no'], 'registered', 'email ' . mask_email($p['email']));
        $_SESSION['registered'] = ['name' => $p['full_name'], 'matric' => $p['matric_no']];
        redirect('register_verify.php');
    }
    $error = $result['error'];
}

if ($registered && !$pending) {
    unset($_SESSION['registered']);
    page_start('Registration Successful', ['active' => 'register']);
    ?>
    <section class="state-screen" data-reveal="zoom">
        <div data-confetti class="confetti"></div>
        <svg class="success-check" viewBox="0 0 110 110" aria-hidden="true"><circle cx="55" cy="55" r="50"/><path d="m34 57 14 14 28-30"/></svg>
        <h1>Registration Successful! ✅</h1>
        <div class="registered-as">
            <span>Registered as:</span>
            <strong><?= e($registered['name']) ?></strong>
            <small><?= e($registered['matric']) ?></small>
        </div>
        <p>Your details have been verified. If this is not your name, contact the electoral committee immediately.</p>
        <p><strong>You can now login to cast your vote once the voting period starts. Remember! Vote wisely</strong></p>
        <div class="state-actions">
            <a href="index.php" class="btn btn-primary btn-lg"><?= icon('arrow-right') ?>Go to Login Page</a>
        </div>
    </section>
    <?php
    page_end();
    exit;
}

if (!$pending) {
    page_start('Enter Your Code', ['active' => 'register']);
    ?>
    <div class="auth-shell" data-reveal="zoom">
        <?php auth_hero('Almost there', 'Finish your registration.', 'Already received your 6-digit code? Enter it here with the same email you used on the registration form.'); ?>

        <section class="auth-panel">
            <div class="auth-panel-head" data-intro>
                <span class="eyebrow eyebrow--dark"><?= icon('mail') ?>Email verification</span>
                <h2>Enter your code</h2>
                <p>Type your email address and the code from your inbox. The code expires <?= OTP_TTL_MINUTES ?> minutes after it was sent.</p>
            </div>

            <?= $error ? alert_box('error', e($error)) : '' ?>

            <form method="POST" class="otp-form" data-loading data-intro>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify">
                <div class="field">
                    <label for="email">Email Address</label>
                    <div class="field-wrap"><span class="field-icon"><?= icon('mail') ?></span>
                        <input id="email" type="email" name="email" placeholder="you@example.com" value="<?= e($email) ?>" required maxlength="150" autocomplete="email"></div>
                </div>
                <label class="sr-only" for="otp_code">6-digit code</label>
                <div class="otp-boxes" data-otp>
                    <?php for ($i = 0; $i < 6; $i++): ?>
                        <input type="text" inputmode="numeric" maxlength="1" pattern="\d" aria-label="Digit <?= $i + 1 ?>" autocomplete="<?= $i === 0 ? 'one-time-code' : 'off' ?>">
                    <?php endfor; ?>
                    <input type="hidden" name="code" id="otp_code">
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg"><?= icon('shield') ?>Verify &amp; Create Account</button>
            </form>

            <p class="auth-links" data-intro>Code expired or did not arrive? <a href="register.php">Fill in the registration form again</a></p>
        </section>
    </div>
    <?php
    page_end();
    exit;
}

page_start('Verify Email', ['active' => 'register']);
?>
<div class="auth-shell" data-reveal="zoom">
    <?php auth_hero('Almost there', 'Confirm it is really you.', 'We sent a 6-digit code to the email you entered. Your voter account is only created after you confirm it.'); ?>

    <section class="auth-panel">
        <div class="auth-panel-head" data-intro>
            <span class="eyebrow eyebrow--dark"><?= icon('mail') ?>Email verification</span>
            <h2>Check your inbox</h2>
            <p>Enter the code we sent you to finish registering.</p>
        </div>

        <div class="mail-badge" data-intro>
            <?= icon('mail') ?>
            <div><strong><?= e(mask_email($pending['email'])) ?></strong><span>The code expires in <?= OTP_TTL_MINUTES ?> minutes</span></div>
        </div>

        <?= $error ? alert_box('error', e($error)) : '' ?>

        <div data-intro><?php otp_form('register', 'Verify & Create Account'); ?></div>

        <form method="POST" class="text-center" data-intro>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <button type="submit" class="link-btn"><?= icon('arrow-left') ?> Use a different email</button>
        </form>
    </section>
</div>
<?php page_end(); ?>
