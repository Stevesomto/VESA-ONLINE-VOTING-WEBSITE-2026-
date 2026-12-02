<?php
require __DIR__ . '/includes/bootstrap.php';

if (current_voter()) {
    redirect('vote.php');
}

$s = state();
$state = registration_state();
$is_open = registration_open();
$err = '';
$v = ['name' => '', 'email' => '', 'matric' => '', 'dept' => '', 'level' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) {
        $v[$k] = post($k);
    }
    $v['matric'] = normalize_matric($v['matric']);
    $v['email'] = normalize_email($v['email']);
    $pass = (string) ($_POST['pass'] ?? '');
    $confirm = (string) ($_POST['confirm_pass'] ?? '');

    $err = (function () use ($is_open, $v, $pass, $confirm): string {
        if (!$is_open) {
            return 'Registration is not open.';
        }
        if (rate_limited('register', $v['matric'] ?: 'blank', 6, RATE_IP_REGISTER_PER_HOUR, 60)) {
            return 'Too many registration attempts. Please wait an hour and try again.';
        }
        security_event('register', $v['matric'] ?: 'blank');

        if ($v['name'] === '' || strlen($v['name']) > 150) {
            return 'Enter your full name (surname first).';
        }
        if (!valid_matric($v['matric'])) {
            return 'Enter your matric number in the format 2024/123456.';
        }
        if ($p = email_problem($v['email'])) {
            return $p;
        }
        if (!in_array($v['dept'], DEPARTMENTS, true)) {
            return 'Select your department.';
        }
        if (!in_array($v['level'], LEVELS, true)) {
            return 'Select your level.';
        }
        if ($p = password_problem($pass)) {
            return $p;
        }
        if (!hash_equals($pass, $confirm)) {
            return 'The two passwords do not match.';
        }
        if (empty($_POST['declare'])) {
            return 'Please confirm the declaration before registering.';
        }
        if (empty($_POST['privacy'])) {
            return 'Please agree to the privacy notice before registering.';
        }

        if (device_registration_limit_reached()) {
            audit('voter:' . $v['matric'], 'registration_rejected', 'this device already registered an account');
            return DEVICE_LIMIT_ERROR;
        }

        $stmt = db()->prepare('SELECT * FROM roll WHERE matric_no = ?');
        $stmt->execute([$v['matric']]);
        $entry = $stmt->fetch();
        $stmt = db()->prepare('SELECT is_suspended FROM voters WHERE matric_no = ?');
        $stmt->execute([$v['matric']]);
        $existing = $stmt->fetch();
        $stmt = db()->prepare('SELECT COUNT(*) FROM voters WHERE matric_no = ? OR email = ?');
        $stmt->execute([$v['matric'], $v['email']]);
        $taken = (int) $stmt->fetchColumn() > 0;

        if ($existing && (int) $existing['is_suspended'] === 1) {
            audit('voter:' . $v['matric'], 'registration_rejected', 'suspended account');
            return ACCOUNT_SUSPENDED_ERROR;
        }

        $why = match (true) {
            !$entry => 'not on roll',
            $entry['claimed_at'] !== null || $taken => 'already claimed or email in use',
            !names_match($v['name'], $entry['full_name']) => 'name mismatch',
            default => null,
        };
        if ($why !== null) {
            audit('voter:' . $v['matric'], 'registration_rejected', $why);
            return REGISTRATION_GENERIC_ERROR;
        }

        if ($blocked = otp_send_blocked($v['email'], $v['matric'])) {
            return $blocked;
        }

        $payload = [
            'full_name' => $entry['full_name'],
            'email' => $v['email'],
            'matric_no' => $v['matric'],
            'department' => $v['dept'],
            'level' => $v['level'],
            'password_hash' => hash_password($pass),
        ];
        if (!otp_start('register', $v['email'], $entry['full_name'], $payload, $v['matric'])) {
            return 'We could not send the verification email right now. Please try again in a few minutes. If it keeps failing, the day\'s email limit may have been reached: try again tomorrow.';
        }
        redirect('register_verify.php');
    })();
}

page_start("Voters' Registration", ['active' => 'register']);
?>
<div class="auth-shell" data-reveal="zoom">
    <?php auth_hero('Voter registration', 'Register once. Vote with confidence.', 'Only students on the approved VESA class list can register. Your email will be verified with a one-time code.'); ?>

    <section class="auth-panel">
        <div class="auth-panel-head" data-intro>
            <span class="eyebrow eyebrow--dark"><?= icon('plus') ?>New voter</span>
            <h2>VESA Voters' Registration</h2>
            <p>Use the name and matric number on your class list, then choose your department.</p>
        </div>

        <?php if ($state === 'upcoming'): ?>
            <div class="state-inline" data-intro>
                <?= alert_box('info', '<strong>Registration has not opened yet.</strong> It opens on ' . e(fmt_dt($s['reg_start'])) . '.') ?>
                <?= countdown($s['reg_start'], 'reload', true) ?>
            </div>
            <a class="btn btn-ghost btn-block" href="index.php" data-intro><?= icon('arrow-left') ?>Back to Login</a>
        <?php elseif (!$is_open): ?>
            <div data-intro><?= alert_box('error', '<strong>REGISTRATION IS CURRENTLY CLOSED</strong><br>' . ($state === 'closed' ? 'Registration has ended. You can check whether you are registered on the verification list.' : 'The electoral committee has not announced the registration dates yet.')) ?></div>
            <?php if ($state === 'closed'): ?><a class="btn btn-primary btn-block" href="verification.php" data-intro><?= icon('list') ?>Open the Verification List</a><?php endif; ?>
            <a class="btn btn-ghost btn-block" href="index.php" data-intro><?= icon('arrow-left') ?>Back to Login</a>
        <?php else: ?>
            <?php if ($s['reg_end']): ?>
                <div class="reg-timer" data-intro>
                    <span class="label">Time Remaining:</span>
                    <?= countdown($s['reg_end'], 'reload', true) ?>
                </div>
            <?php endif; ?>

            <?= $err ? alert_box('error', e($err)) : '' ?>

            <p class="note" data-intro><strong>PLEASE NOTE:</strong> For Level, input your level for the just ended session (e.g., those with matric number 2025/*** use 100 Level, those with matric number 2024/*** use 200 level, those with Matric number 2023/*** use 300 level and those with matric number 2022 and below but your name is on the class list, use 400 level) to ensure smooth validation and to accomodate the just graduated ex-400 level students. Thank you.
                <strong class="text-danger">Also, your surname and at least your first or middle name must be spelt as they appear on the class list. If you are not sure, check with the class list or your departmental office.</strong>
                <strong class="text-danger">Only one account can be registered on each phone, so register on your own phone.</strong></p>


            <form method="POST" class="form-grid" data-loading autocomplete="on">
                <?= csrf_field() ?>
                <div class="field" data-intro>
                    <label for="name">Full Name</label>
                    <div class="field-wrap"><span class="field-icon"><?= icon('user') ?></span>
                        <input id="name" name="name" placeholder="Full Name (Surname First)" value="<?= e($v['name']) ?>" required maxlength="150" autocomplete="name"></div>
                </div>
                <div class="form-grid form-grid--2">
                    <div class="field" data-intro>
                        <label for="matric">Matric No</label>
                        <div class="field-wrap"><span class="field-icon"><?= icon('key') ?></span>
                            <input id="matric" name="matric" placeholder="e.g. 2024/123456" value="<?= e($v['matric']) ?>" required maxlength="20" autocomplete="username"></div>
                    </div>
                    <div class="field" data-intro>
                        <label for="email">Email Address</label>
                        <div class="field-wrap"><span class="field-icon"><?= icon('mail') ?></span>
                            <input id="email" type="email" name="email" placeholder="you@example.com" value="<?= e($v['email']) ?>" required maxlength="150" autocomplete="email"></div>
                        <?php if (ALLOWED_EMAIL_DOMAINS): ?><p class="hint">Only <?= e(allowed_domains_text()) ?> addresses are accepted.</p><?php endif; ?>
                    </div>
                </div>
                <div class="form-grid form-grid--2">
                    <div class="field" data-intro>
                        <label for="dept">Department</label>
                        <select id="dept" name="dept" required>
                            <option value="" disabled <?= $v['dept'] === '' ? 'selected' : '' ?>>Select Department</option>
                            <?php foreach (DEPARTMENTS as $d): ?>
                                <option value="<?= e($d) ?>" <?= $v['dept'] === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field" data-intro>
                        <label for="level">Level</label>
                        <select id="level" name="level" required>
                            <option value="" disabled <?= $v['level'] === '' ? 'selected' : '' ?>>Select Level</option>
                            <?php foreach (LEVELS as $l): ?>
                                <option value="<?= e($l) ?>" <?= $v['level'] === $l ? 'selected' : '' ?>><?= e($l) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="field" data-intro>
                    <label for="f_pass">Create Password</label>
                    <?= password_input('pass', 'At least 10 characters, letters and numbers', 'new-password', true) ?>
                </div>
                <div class="field" data-intro>
                    <label for="f_confirm_pass">Confirm Password</label>
                    <?= str_replace('<input ', '<input data-match="f_pass" ', password_input('confirm_pass', 'Type the password again', 'new-password')) ?>
                </div>
                <label class="check-row" data-intro>
                    <input type="checkbox" name="declare" value="1" required>
                    <span>I declare that I am the owner of this matric number and email address. I understand that registering for another student is electoral malpractice and will be reported to the committee.</span>
                </label>
                <label class="check-row" data-intro>
                    <input type="checkbox" name="privacy" value="1" required>
                    <span>I have read the <a href="privacy.php" target="_blank" rel="noopener">Privacy Notice</a> and agree that my details are used to run this election.</span>
                </label>
                <button type="submit" class="btn btn-primary btn-lg btn-block" data-intro><?= icon('mail') ?>REGISTER AS VOTER</button>
            </form>
            <p class="auth-links" data-intro>Already received your code? <a href="register_verify.php">Enter it here</a></p>
        <?php endif; ?>

        <p class="auth-links" data-intro>Already have an account? <a href="index.php">Login here</a></p>
    </section>
</div>
<?php page_end(); ?>
