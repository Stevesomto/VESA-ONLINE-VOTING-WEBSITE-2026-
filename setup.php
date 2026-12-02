<?php
require __DIR__ . '/includes/bootstrap.php';

/* One-time page: creates the first admin (IT / setup) account, then refuses to run again. */
if ((int) db()->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0) {
    fatal_page('Setup already completed', 'An admin account already exists. Log in from the admin page instead.', 403);
}

$error = '';
$v = ['username' => '', 'email' => '', 'title' => 'IT Specialist'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['username'] = strtolower(post('username'));
    $v['email'] = normalize_email(post('email'));
    $v['title'] = mb_substr(post('title'), 0, 80);
    $pass = (string) ($_POST['pass'] ?? '');

    if (!preg_match('/^[a-z0-9_.]{3,50}$/', $v['username'])) {
        $error = 'Username must be 3–50 characters: letters, numbers, dots or underscores.';
    } elseif (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif ($p = password_problem($pass)) {
        $error = $p;
    } elseif (!hash_equals($pass, (string) ($_POST['confirm_pass'] ?? ''))) {
        $error = 'The two passwords do not match.';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        $count = (int) $pdo->query('SELECT COUNT(*) FROM admins FOR UPDATE')->fetchColumn();
        if ($count > 0) {
            $pdo->rollBack();
            fatal_page('Setup already completed', 'An admin account already exists.', 403);
        }
        $pdo->prepare("INSERT INTO admins (username, email, password_hash, role, title, otp_required, created_at) VALUES (?, ?, ?, 'admin', ?, 1, ?)")
            ->execute([$v['username'], $v['email'], hash_password($pass), $v['title'], now_sql()]);
        $pdo->commit();
        audit('admin:' . $v['username'], 'setup_admin', $v['title']);
        flash('success', 'Admin account created. Log in to open the console.');
        redirect('admin.php');
    }
}

page_start('First-time Setup', ['nav' => false]);
?>
<div class="auth-shell auth-shell--compact" data-reveal="zoom">
    <aside class="auth-hero">
        <div class="auth-hero-inner">
            <span class="eyebrow" data-intro><?= icon('sparkles') ?>First-time setup</span>
            <h1 data-intro>Create the admin account.</h1>
            <p class="lead" data-intro>This page only works once. After the first account exists it locks itself permanently. The admin then adds the electoral chair, officials and observers with their titles.</p>
            <ul class="trust-list">
                <li><?= icon('mail') ?><span><strong>Use a real email.</strong> Every admin sign-in requires a code sent to it.</span></li>
                <li><?= icon('lock') ?><span><strong>Strong password.</strong> At least 10 characters with letters and numbers.</span></li>
            </ul>
        </div>
    </aside>
    <section class="auth-panel">
        <div class="auth-panel-head" data-intro>
            <span class="eyebrow eyebrow--dark"><?= icon('key') ?>Admin · IT / setup</span>
            <h2>Set up VESA Admin</h2>
            <p>This account runs the whole election setup. It always signs in with an email code.</p>
        </div>
        <?= $error ? alert_box('error', e($error)) : '' ?>
        <form method="POST" class="form-grid" data-loading>
            <?= csrf_field() ?>
            <div class="field" data-intro>
                <label for="username">Username</label>
                <div class="field-wrap"><span class="field-icon"><?= icon('user') ?></span>
                    <input id="username" name="username" value="<?= e($v['username']) ?>" placeholder="e.g. vesa_chair" required maxlength="50" autocomplete="username"></div>
            </div>
            <div class="field" data-intro>
                <label for="title">Title / designation</label>
                <div class="field-wrap"><span class="field-icon"><?= icon('award') ?></span>
                    <input id="title" name="title" value="<?= e($v['title']) ?>" placeholder="e.g. IT Specialist" maxlength="80"></div>
            </div>
            <div class="field" data-intro>
                <label for="email">Email</label>
                <div class="field-wrap"><span class="field-icon"><?= icon('mail') ?></span>
                    <input id="email" type="email" name="email" value="<?= e($v['email']) ?>" placeholder="committee@example.com" required maxlength="150" autocomplete="email"></div>
            </div>
            <div class="field" data-intro>
                <label for="f_pass">Password</label>
                <?= password_input('pass', 'At least 10 characters', 'new-password', true) ?>
            </div>
            <div class="field" data-intro>
                <label for="f_confirm_pass">Confirm Password</label>
                <?= str_replace('<input ', '<input data-match="f_pass" ', password_input('confirm_pass', 'Type the password again', 'new-password')) ?>
            </div>
            <button type="submit" class="btn btn-primary btn-lg btn-block" data-intro><?= icon('shield') ?>Create Admin Account</button>
        </form>
    </section>
</div>
<?php page_end(); ?>
