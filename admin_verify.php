<?php
require __DIR__ . '/includes/bootstrap.php';

$pending = otp_pending('admin_login');
if (!$pending) {
    redirect('admin.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('action') === 'resend') {
        otp_resend('admin_login');
        redirect('admin_verify.php');
    }
    if (post('action') === 'cancel') {
        unset($_SESSION['otp']['admin_login']);
        redirect('admin.php');
    }

    $result = otp_verify('admin_login', post('code'));
    if ($result['ok']) {
        $stmt = db()->prepare('SELECT * FROM admins WHERE id = ?');
        $stmt->execute([(int) ($result['payload']['admin_id'] ?? 0)]);
        if ($admin = $stmt->fetch()) {
            admin_login($admin);
        }
        redirect('admin.php');
    }
    $error = $result['error'];
}

page_start('Admin Verification', ['nav' => false]);
?>
<div class="admin-login" data-reveal="zoom">
    <div class="admin-login-card">
        <a class="brand" href="<?= e(public_url('index.php')) ?>"><?= brand_mark() ?><span class="brand-text"><strong><?= e(ORG_SHORT) ?></strong> Admin<small>2026</small></span></a>
        <div class="auth-panel-head" data-intro>
            <h2>Enter your admin code</h2>
            <p>We emailed a 6-digit code to <?= e(mask_email($pending['email'])) ?>.</p>
        </div>
        <?= $error ? alert_box('error', e($error)) : '' ?>
        <div data-intro><?php otp_form('admin_login', 'Verify & Open Console'); ?></div>
        <form method="POST" class="text-center">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <button type="submit" class="link-btn"><?= icon('arrow-left') ?> Back to Admin Login</button>
        </form>
    </div>
</div>
<?php page_end(); ?>
