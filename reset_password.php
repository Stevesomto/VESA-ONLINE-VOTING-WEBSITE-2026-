<?php
require __DIR__ . '/includes/bootstrap.php';

$pending = otp_pending('reset');
$verified = $_SESSION['reset_ok'] ?? null;
if ($verified && time() - $verified['at'] > OTP_TTL_MINUTES * 60) {
    unset($_SESSION['reset_ok']);
    $verified = null;
}
if (!$pending && !$verified) {
    redirect('forgot_password.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    if ($action === 'resend' && $pending) {
        otp_resend('reset');
        redirect('reset_password.php');
    }

    if ($action === 'verify' && $pending) {
        $result = otp_verify('reset', post('code'));
        if ($result['ok']) {
            $_SESSION['reset_ok'] = ['email' => $pending['email'], 'name' => $pending['name'], 'at' => time()];
            redirect('reset_password.php');
        }
        $error = $result['error'];
    }

    if ($action === 'update' && $verified) {
        $pass = (string) ($_POST['pass'] ?? '');
        if ($p = password_problem($pass)) {
            $error = $p;
        } elseif (!hash_equals($pass, (string) ($_POST['confirm_pass'] ?? ''))) {
            $error = 'Passwords do not match!';
        } else {
            // Bumping session_version signs the account out everywhere else.
            $stmt = db()->prepare('UPDATE voters SET password_hash = ?, session_version = session_version + 1 WHERE email = ?');
            $stmt->execute([hash_password($pass), $verified['email']]);
            $stmt = db()->prepare('SELECT matric_no FROM voters WHERE email = ?');
            $stmt->execute([$verified['email']]);
            unset($_SESSION['reset_ok'], $_SESSION['voter']);
            audit('voter:' . $stmt->fetchColumn(), 'password_reset');
            security_clear('otp_fail', $verified['email']);
            flash('success', 'Password updated! You can now login.');
            redirect('index.php');
        }
    }
}

page_start('Reset Password', ['active' => 'login']);
?>
<div class="auth-shell" data-reveal="zoom">
    <?php auth_hero('Account recovery', $verified ? 'Choose a strong new password.' : 'Check your inbox.', $verified ? 'Use at least 10 characters with letters and numbers. Never share it with anyone.' : 'If that email belongs to a registered voter, a 6-digit code is on its way.'); ?>

    <section class="auth-panel">
        <?php if ($verified): ?>
            <div class="auth-panel-head" data-intro>
                <span class="eyebrow eyebrow--dark"><?= icon('lock') ?>New password</span>
                <h2>Create New Password</h2>
                <p>For <?= e(mask_email($verified['email'])) ?>. Saving it signs you out on every other device.</p>
            </div>
            <?= $error ? alert_box('error', e($error)) : '' ?>
            <form method="POST" class="form-grid" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <div class="field" data-intro>
                    <label for="f_pass">New Password</label>
                    <?= password_input('pass', 'At least 10 characters', 'new-password', true) ?>
                </div>
                <div class="field" data-intro>
                    <label for="f_confirm_pass">Confirm New Password</label>
                    <?= str_replace('<input ', '<input data-match="f_pass" ', password_input('confirm_pass', 'Confirm New Password', 'new-password')) ?>
                </div>
                <button type="submit" class="btn btn-primary btn-lg btn-block" data-intro><?= icon('check') ?>Save New Password</button>
            </form>
        <?php else: ?>
            <div class="auth-panel-head" data-intro>
                <span class="eyebrow eyebrow--dark"><?= icon('mail') ?>Verify</span>
                <h2>Enter OTP Code</h2>
                <p>A 6-digit code was sent to the email below.</p>
            </div>
            <div class="mail-badge" data-intro>
                <?= icon('mail') ?>
                <div><strong><?= e(mask_email($pending['email'])) ?></strong><span>The code expires in <?= OTP_TTL_MINUTES ?> minutes</span></div>
            </div>
            <?= $error ? alert_box('error', e($error)) : '' ?>
            <div data-intro><?php otp_form('reset', 'Verify & Continue'); ?></div>
        <?php endif; ?>

        <p class="auth-links" data-intro><a href="index.php"><?= icon('arrow-left') ?> Back to Login</a></p>
    </section>
</div>
<?php page_end(); ?>
