<?php
require __DIR__ . '/includes/bootstrap.php';

$msg = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = normalize_email(post('email'));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg = 'Enter a valid email address.';
    } else {
        $stmt = db()->prepare('SELECT full_name, matric_no, is_suspended FROM voters WHERE email = ?');
        $stmt->execute([$email]);
        $voter = $stmt->fetch();

        if ($blocked = otp_send_blocked($email, $voter['matric_no'] ?? null)) {
            $msg = $blocked;
        } else {
            unset($_SESSION['reset_ok']);
            audit($voter ? 'voter:' . $voter['matric_no'] : 'email:' . mask_email($email), 'password_reset_requested');
            if ($voter && (int) $voter['is_suspended'] === 1) {
                $msg = ACCOUNT_SUSPENDED_ERROR;
            } elseif ($voter) {
                if (!otp_start('reset', $email, $voter['full_name'], [], $voter['matric_no'])) {
                    $msg = 'We could not send the email right now. Please try again in a moment.';
                }
            } else {
                // Same response for unknown emails so nobody can find out who is registered.
                security_event('otp_send', 'email:' . $email);
                $_SESSION['otp']['reset'] = ['id' => 0, 'email' => $email, 'name' => '', 'matric' => null, 'sent' => time()];
            }
            if ($msg === '') {
                redirect('reset_password.php');
            }
        }
    }
}

page_start('Password Recovery', ['active' => 'login']);
?>
<div class="auth-shell" data-reveal="zoom">
    <?php auth_hero('Account recovery', 'Locked out? We have you.', 'Reset your password securely with a one-time code sent only to your registered email.'); ?>

    <section class="auth-panel">
        <div class="auth-panel-head" data-intro>
            <span class="eyebrow eyebrow--dark"><?= icon('key') ?>Password help</span>
            <h2>Password Recovery</h2>
            <p>Enter your registered email to receive a 6-digit OTP code.</p>
        </div>

        <?= $msg ? alert_box('error', e($msg)) : '' ?>

        <form method="POST" class="form-grid" data-loading>
            <?= csrf_field() ?>
            <div class="field" data-intro>
                <label for="email">Registered Email</label>
                <div class="field-wrap"><span class="field-icon"><?= icon('mail') ?></span>
                    <input id="email" type="email" name="email" placeholder="Enter Registered Email" value="<?= e($email) ?>" required maxlength="150" autocomplete="email"></div>
            </div>
            <button type="submit" class="btn btn-primary btn-lg btn-block" data-intro><?= icon('mail') ?>Send Reset Code</button>
        </form>

        <p class="hint" data-intro>Lost access to your registered email? The system cannot change it for you. Contact the electoral committee, who will verify your identity in person.</p>
        <p class="auth-links" data-intro><a href="index.php"><?= icon('arrow-left') ?> Back to Login</a></p>
    </section>
</div>
<?php page_end(); ?>
