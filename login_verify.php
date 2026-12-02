<?php
require __DIR__ . '/includes/bootstrap.php';

$pending = otp_pending('login');
if (!$pending) {
    redirect('index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('action') === 'resend') {
        otp_resend('login');
        redirect('login_verify.php');
    }
    if (post('action') === 'cancel') {
        unset($_SESSION['otp']['login']);
        redirect('index.php');
    }

    $result = otp_verify('login', post('code'));
    if ($result['ok']) {
        $stmt = db()->prepare('SELECT * FROM voters WHERE id = ? AND is_suspended = 0');
        $stmt->execute([(int) ($result['payload']['voter_id'] ?? 0)]);
        $voter = $stmt->fetch();
        if ($voter) {
            voter_login($voter);
            flash('success', 'Welcome, ' . $voter['full_name'] . '.');
            redirect('vote.php');
        }
        flash('error', 'This account is no longer available. Contact the electoral committee.');
        redirect('index.php');
    }
    $error = $result['error'];
}

page_start('Confirm Login', ['active' => 'login']);
?>
<div class="auth-shell" data-reveal="zoom">
    <?php auth_hero('Two-step verification', 'One more step.', 'We sent a 6-digit code to your email. This makes sure only you can cast your vote, even if someone knows your password.'); ?>

    <section class="auth-panel">
        <div class="auth-panel-head" data-intro>
            <span class="eyebrow eyebrow--dark"><?= icon('shield') ?>Secure login</span>
            <h2>Enter your login code</h2>
            <p>Signing in as <strong><?= e($pending['name']) ?></strong>. Type the code from the email to continue.</p>
        </div>

        <div class="mail-badge" data-intro>
            <?= icon('mail') ?>
            <div><strong><?= e(mask_email($pending['email'])) ?></strong><span>The code expires in <?= OTP_TTL_MINUTES ?> minutes</span></div>
        </div>

        <?= $error ? alert_box('error', e($error)) : '' ?>

        <div data-intro><?php otp_form('login', 'Verify & Continue'); ?></div>

        <form method="POST" class="text-center" data-intro>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <button type="submit" class="link-btn"><?= icon('arrow-left') ?> Back to Login</button>
        </form>
    </section>
</div>
<?php page_end(); ?>
