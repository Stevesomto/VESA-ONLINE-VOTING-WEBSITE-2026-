<?php
require __DIR__ . '/includes/bootstrap.php';

if (current_voter()) {
    redirect('vote.php');
}
device_hash();

$error = '';
$matric = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $matric = normalize_matric(post('matric'));
    $password = (string) ($_POST['pass'] ?? '');

    if ($wait = login_lock_seconds('voter_login', $matric)) {
        $error = 'Too many failed attempts. Please try again in ' . wait_text($wait) . '.';
    } elseif (security_count_ip('voter_login', 15) >= RATE_IP_LOGIN_FAIL_15MIN) {
        $error = 'Too many failed attempts from this network. Please wait 15 minutes and try again.';
    } else {
        $stmt = db()->prepare('SELECT * FROM voters WHERE matric_no = ?');
        $stmt->execute([$matric]);
        $voter = $stmt->fetch();

        if ($voter && (int) $voter['is_suspended'] === 1) {
            equalize_login_timing($password);
            security_event('voter_login', $matric);
            audit('voter:' . $matric, 'login_failed', 'suspended account');
            $error = ACCOUNT_SUSPENDED_ERROR;
        } elseif ($voter && password_verify($password, $voter['password_hash'])) {
            security_clear('voter_login', $matric);
            if (password_needs_rehash($voter['password_hash'], password_algo())) {
                db()->prepare('UPDATE voters SET password_hash = ? WHERE id = ?')->execute([hash_password($password), $voter['id']]);
            }
            if (!VOTER_LOGIN_OTP) {
                voter_login($voter, 'password only (login code switched off)');
                flash('success', 'Welcome, ' . $voter['full_name'] . '.');
                redirect('vote.php');
            } elseif ($blocked = otp_send_blocked($voter['email'], $voter['matric_no'])) {
                $error = $blocked;
            } elseif (otp_start('login', $voter['email'], $voter['full_name'], ['voter_id' => (int) $voter['id']], $voter['matric_no'])) {
                redirect('login_verify.php');
            } else {
                $error = 'We could not send your login code by email. Please try again in a moment.';
            }
        } else {
            if (!$voter) {
                equalize_login_timing($password);
            }
            security_event('voter_login', $matric);
            audit('voter:' . ($matric !== '' ? $matric : 'blank'), 'login_failed');
            $error = 'Invalid Matric or Password.';
        }
    }
}

page_start('Voters Login', ['active' => 'login', 'notice' => true]);
?>
<div class="auth-shell" data-reveal="zoom">
    <?php auth_hero(ELECTION_TITLE, 'Your voice. Your VESA.', 'Log in with your matric number to choose the next executive council of the ' . ORG_NAME . '.'); ?>

    <section class="auth-panel">
        <div class="auth-panel-head" data-intro>
            <span class="eyebrow eyebrow--dark"><?= icon('vote') ?>Voter access</span>
            <h2>VESA Voters Login</h2>
            <p>Enter your Matric number and password to login.<?= VOTER_LOGIN_OTP ? ' A code will be sent to your email.' : '' ?></p>
        </div>

        <?= $error ? alert_box('error', e($error)) : '' ?>

        <form method="POST" class="form-grid" data-loading autocomplete="on">
            <?= csrf_field() ?>
            <div class="field" data-intro>
                <label for="matric">Matric No</label>
                <div class="field-wrap">
                    <span class="field-icon"><?= icon('user') ?></span>
                    <input id="matric" name="matric" placeholder="e.g. 2024/123456" value="<?= e($matric) ?>" required maxlength="20" autocomplete="username">
                </div>
            </div>
            <div class="field" data-intro>
                <label for="f_pass">Password</label>
                <?= password_input('pass', 'Enter Password', 'current-password') ?>
            </div>
            <div class="form-row-end" data-intro><a href="forgot_password.php">Forgot Password?</a></div>
            <button type="submit" class="btn btn-primary btn-lg btn-block" data-intro>Login <?= icon('arrow-right') ?></button>
        </form>

        <div class="divider" data-intro>or</div>

        <div class="stack-sm" data-intro>
            <?php if (counts_visible_to(null)): ?>
                <a class="btn btn-gold btn-block" href="view_results.php"><?= icon('award') ?>View Live Vote Counts</a>
            <?php else: ?>
                <button type="button" class="btn btn-ghost btn-block" disabled><?= icon('clock') ?>View Result (Not Ready)</button>
                <p class="hint text-center">The election results are not yet ready. Please check back later!</p>
            <?php endif; ?>
            <?php if (phase_index(phase()) >= phase_index('FREEZE')): ?>
                <a class="btn btn-ghost btn-block" href="verification.php"><?= icon('list') ?>Check the Verification List</a>
            <?php endif; ?>
        </div>

        <div class="auth-links" data-intro>
            <span>New voter? <a href="register.php">Register</a></span>
            <span><a href="forgot_password.php">Forgot Password?</a></span>
        </div>
    </section>
</div>
<?php page_end(); ?>
