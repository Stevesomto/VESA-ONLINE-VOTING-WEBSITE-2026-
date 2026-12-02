<?php
require __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$canTeam = admin_can($admin, 'team');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = admin_actor($admin);

    if (post('action') === 'password') {
        $new = (string) ($_POST['new_password'] ?? '');
        if (!admin_password_ok($admin, (string) ($_POST['current_password'] ?? ''))) {
            flash('error', 'Your current password is incorrect.');
        } elseif ($p = password_problem($new)) {
            flash('error', $p);
        } else {
            db()->prepare('UPDATE admins SET password_hash = ?, session_version = session_version + 1 WHERE id = ?')->execute([hash_password($new), $admin['id']]);
            $_SESSION['admin']['v']++;
            audit($actor, 'admin_password_changed');
            flash('success', 'Your password has been changed and other sessions were signed out.');
        }
        redirect('admin_team.php');
    }

    require_permission('team');

    $target = null;
    if (post('id') !== '') {
        $stmt = db()->prepare('SELECT * FROM admins WHERE id = ?');
        $stmt->execute([(int) post('id')]);
        $target = $stmt->fetch() ?: null;
    }

    if (post('action') === 'toggle_otp' && $target) {
        if ($target['role'] === 'admin') {
            flash('error', 'Admin accounts always sign in with an email code.');
        } else {
            $new = (int) $target['otp_required'] ? 0 : 1;
            db()->prepare('UPDATE admins SET otp_required = ? WHERE id = ?')->execute([$new, $target['id']]);
            audit($actor, $new ? 'admin_otp_enabled' : 'admin_otp_disabled', admin_label($target));
            flash('success', admin_label($target) . ($new ? ' will now sign in with password + email code.' : ' will now sign in with password only.'));
        }
        redirect('admin_team.php');
    }

    if (post('action') === 'title' && $target) {
        $title = mb_substr(post('title'), 0, 80);
        db()->prepare('UPDATE admins SET title = ? WHERE id = ?')->execute([$title, $target['id']]);
        audit($actor, 'admin_title_changed', $target['username'] . ': ' . ($title ?: '(none)'));
        flash('success', 'Title saved.');
        redirect('admin_team.php');
    }

    // Creating and removing accounts also needs the admin's password.
    if (!admin_password_ok($admin, (string) ($_POST['confirm_password'] ?? ''))) {
        flash('error', 'Wrong password. Nothing was changed.');
        redirect('admin_team.php');
    }

    if (post('action') === 'add') {
        $username = strtolower(post('username'));
        $email = normalize_email(post('email'));
        $role = post('role');
        $title = mb_substr(post('title'), 0, 80);
        $otp = $role === 'admin' || !empty($_POST['otp_required']) ? 1 : 0;
        $pass = (string) ($_POST['password'] ?? '');
        if (!preg_match('/^[a-z0-9_.]{3,50}$/', $username)) {
            flash('error', 'Username must be 3–50 characters: letters, numbers, dots or underscores.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Enter a valid email address.');
        } elseif (!isset(ROLE_LABELS[$role])) {
            flash('error', 'Choose a role.');
        } elseif ($title === '') {
            flash('error', 'Say who this person is (e.g. HOD, Chairman, Dean).');
        } elseif ($p = password_problem($pass)) {
            flash('error', $p);
        } else {
            try {
                db()->prepare('INSERT INTO admins (username, email, password_hash, role, title, otp_required, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$username, $email, hash_password($pass), $role, $title, $otp, now_sql()]);
                audit($actor, 'admin_created', "$username ($title) as " . ROLE_LABELS[$role] . ($otp ? ', email code on' : ', email code off'));
                flash('success', "$username ($title) created as " . ROLE_LABELS[$role] . '. ' . ($otp ? 'They sign in with password + email code.' : 'They sign in with password only.'));
            } catch (PDOException $e) {
                flash('error', 'That username or email is already used by another account.');
            }
        }
    }

    if (post('action') === 'delete' && $target) {
        if ((int) $target['id'] === (int) $admin['id']) {
            flash('error', 'You cannot remove your own account.');
        } else {
            $stmt = db()->prepare('SELECT COUNT(*) FROM approval_requests WHERE created_by = ? OR approved_by_1 = ? OR approved_by_2 = ?');
            $stmt->execute([$target['id'], $target['id'], $target['id']]);
            if ((int) $stmt->fetchColumn() > 0) {
                db()->prepare("UPDATE admins SET password_hash = '!', session_version = session_version + 1 WHERE id = ?")->execute([$target['id']]);
                audit($actor, 'admin_disabled', admin_label($target));
                flash('success', admin_label($target) . ' took part in confirmations, so the account was disabled instead of deleted (history is kept).');
            } else {
                db()->prepare('DELETE FROM admins WHERE id = ?')->execute([$target['id']]);
                audit($actor, 'admin_removed', admin_label($target));
                flash('success', admin_label($target) . ' removed.');
            }
        }
    }
    redirect('admin_team.php');
}

$team = db()->query("SELECT * FROM admins ORDER BY FIELD(role, 'admin', 'electoral_chair', 'election_official', 'observer'), username")->fetchAll();

admin_start($canTeam ? 'Committee Team' : 'My Account', 'team');
?>
<div class="grid-2">
    <section class="panel" data-reveal="up">
        <div class="panel-head"><div><h2><?= icon('key') ?>Committee Accounts</h2><p>Only the admin can change anything. Everyone else views the election.</p></div></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Person</th><th>Role</th><th>Email code at login</th><th>Last sign-in</th><?= $canTeam ? '<th></th>' : '' ?></tr></thead>
            <tbody>
            <?php foreach ($team as $a): $isAdmin = $a['role'] === 'admin'; $disabled = $a['password_hash'] === '!'; ?>
                <tr>
                    <td>
                        <div class="person"><span class="avatar"><?= e(initials($a['username'] . ' ' . $a['role'])) ?></span><div><strong><?= e($a['username']) ?></strong><small><?= e($a['title'] ?: 'No title') ?> · <?= e(mask_email($a['email'])) ?><?= $disabled ? ' · disabled' : '' ?></small></div></div>
                        <?php if ($canTeam && !$disabled): ?>
                            <form method="POST" class="inline-approve mt-sm" data-loading>
                                <?= csrf_field() ?><input type="hidden" name="action" value="title"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <input name="title" value="<?= e($a['title']) ?>" placeholder="Title (e.g. HOD)" maxlength="80">
                                <button class="btn btn-ghost btn-sm" type="submit">Save title</button>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td><span class="role-badge role-badge--<?= e($a['role']) ?> role-badge--onlight"><?= e(ROLE_LABELS[$a['role']]) ?></span></td>
                    <td>
                        <?php if ($isAdmin): ?>
                            <span class="badge badge--green">Always on</span>
                        <?php elseif ($canTeam && !$disabled): ?>
                            <form method="POST" data-loading>
                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle_otp"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <button type="submit" class="switch switch--sm <?= $a['otp_required'] ? 'is-on' : '' ?>" aria-pressed="<?= $a['otp_required'] ? 'true' : 'false' ?>">
                                    <span class="switch-track"><span class="switch-thumb"></span></span>
                                    <span class="switch-label"><?= $a['otp_required'] ? 'On' : 'Off' ?></span>
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="badge <?= $a['otp_required'] ? 'badge--green' : '' ?>"><?= $a['otp_required'] ? 'On' : 'Off' ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($a['last_login_at'] ? fmt_dt($a['last_login_at'], 'j M, g:i A') : 'Never') ?></td>
                    <?php if ($canTeam): ?>
                        <td><?php if ((int) $a['id'] !== (int) $admin['id'] && !$disabled): ?>
                            <form method="POST" class="inline-approve" data-confirm="Remove <?= e(admin_label($a)) ?>?|They lose access immediately." data-confirm-ok="Remove" data-danger>
                                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <input type="password" name="confirm_password" placeholder="Your password" required autocomplete="current-password">
                                <button class="btn btn-soft-danger btn-sm" type="submit"><?= icon('trash') ?>Remove</button>
                            </form>
                        <?php endif; ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <dl class="kv mt">
            <dt>Admin</dt><dd>Runs everything: roll, candidates, schedule, phases, vote-count toggle, voters, disputes, certification, reset/wipe, accounts. Always uses an email code.</dd>
            <dt>Electoral Chair</dt><dd>Views voters (and who has voted), results and winners, candidates and the audit log.</dd>
            <dt>Election Official</dt><dd>Same as the Electoral Chair.</dd>
            <dt>Observer</dt><dd>Same as the Electoral Chair.</dd>
        </dl>
    </section>

    <div class="stack">
        <?php if ($canTeam): ?>
        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('plus') ?>Add Committee Member</h2></div>
            <form method="POST" class="form-grid" data-loading>
                <?= csrf_field() ?><input type="hidden" name="action" value="add">
                <div class="field"><label for="t_title">Who are they?</label><input id="t_title" name="title" placeholder="e.g. HOD Computer Education, Chairman, Dean" required maxlength="80" list="title-ideas" autocomplete="off"></div>
                <datalist id="title-ideas">
                    <option value="Dean of Faculty"><option value="HOD"><option value="Electoral Committee Chairman"><option value="Electoral Committee Secretary"><option value="Staff Adviser"><option value="VESA President">
                </datalist>
                <div class="field"><label for="t_role">Role</label>
                    <select id="t_role" name="role" required>
                        <option value="electoral_chair">Electoral Chair (view only)</option>
                        <option value="election_official" selected>Election Official (view only)</option>
                        <option value="observer">Observer (view only)</option>
                        <option value="admin">Admin (full control, always email code)</option>
                    </select>
                </div>
                <input name="username" placeholder="Username for signing in" required maxlength="50" autocomplete="off">
                <input type="email" name="email" placeholder="Their own email" required maxlength="150" autocomplete="off">
                <input type="password" name="password" placeholder="Temporary password (10+ characters)" required autocomplete="new-password">
                <label class="check-row"><input type="checkbox" name="otp_required" value="1" checked><span><strong>Require an email code at every sign-in.</strong> Untick for senior staff (e.g. HOD, Dean) who should sign in with just their password. Admin accounts always need the code.</span></label>
                <input type="password" name="confirm_password" placeholder="Your own password to confirm" required autocomplete="current-password">
                <button type="submit" class="btn btn-primary btn-block"><?= icon('check') ?>Create Account</button>
            </form>
        </section>
        <?php endif; ?>
        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('lock') ?>Change My Password</h2></div>
            <form method="POST" class="form-grid" data-loading>
                <?= csrf_field() ?><input type="hidden" name="action" value="password">
                <input type="password" name="current_password" placeholder="Current password" required autocomplete="current-password">
                <input type="password" name="new_password" placeholder="New password (10+ characters)" required autocomplete="new-password">
                <button type="submit" class="btn btn-ghost btn-block"><?= icon('check') ?>Update Password</button>
            </form>
        </section>
    </div>
</div>
<?php admin_end(); ?>
