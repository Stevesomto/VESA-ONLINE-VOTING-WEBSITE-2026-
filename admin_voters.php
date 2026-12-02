<?php
require __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$canSetup = admin_can($admin, 'setup');

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="vesa_registered_voters_' . gmdate('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Matric No', 'Full Name', 'Email (masked)', 'Department', 'Level', 'Registered', 'Voted', 'Suspended']);
    $stmt = db()->prepare('SELECT v.*, r.voter_id IS NOT NULL AS has_voted FROM voters v LEFT JOIN vote_receipts r ON r.voter_id = v.id AND r.election_id = ? ORDER BY v.full_name');
    $stmt->execute([election_id()]);
    foreach ($stmt as $u) {
        fputcsv($out, [$u['matric_no'], $u['full_name'], mask_email($u['email']), $u['department'], $u['level'], fmt_dt($u['created_at'], 'Y-m-d H:i'), $u['has_voted'] ? 'Yes' : 'No', $u['is_suspended'] ? 'Yes' : 'No']);
    }
    audit(admin_actor($admin), 'voters_exported');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_permission('setup');

    if (post('action') === 'clear_code_limit') {
        $who = trim(post('who'));
        $matric = normalize_matric($who);
        $email = normalize_email($who);
        $matrics = valid_matric($matric) ? [$matric] : [];
        $emails = filter_var($email, FILTER_VALIDATE_EMAIL) ? [$email] : [];
        if (!$matrics && !$emails) {
            flash('error', 'Enter the student\'s matric number (e.g. 2024/123456) or email address.');
            redirect('admin_voters.php');
        }

        // Both the email and the matric number are limited, so find the other half of the pair.
        $stmt = db()->prepare('SELECT matric_no, email FROM voters WHERE matric_no = ? OR email = ?');
        $stmt->execute([$matric, $email]);
        foreach ($stmt as $row) {
            $matrics[] = $row['matric_no'];
            $emails[] = $row['email'];
        }
        $stmt = db()->prepare("SELECT email, payload FROM otp_codes WHERE purpose = 'register' AND created_at > ?");
        $stmt->execute([gmdate('Y-m-d H:i:s', time() - 3600)]);
        foreach ($stmt as $row) {
            $codeMatric = (string) ((json_decode((string) $row['payload'], true) ?: [])['matric_no'] ?? '');
            if (in_array($row['email'], $emails, true) || ($codeMatric !== '' && in_array($codeMatric, $matrics, true))) {
                $emails[] = $row['email'];
                if ($codeMatric !== '') {
                    $matrics[] = $codeMatric;
                }
            }
        }
        $matrics = array_values(array_unique($matrics));
        $emails = array_values(array_unique($emails));

        foreach ($emails as $e) {
            security_clear('otp_send', 'email:' . $e);
        }
        foreach ($matrics as $m) {
            security_clear('otp_send', 'matric:' . $m);
            security_clear('register', $m);
        }

        $cleared = implode(', ', array_merge($matrics, array_map('mask_email', $emails)));
        audit(admin_actor($admin), 'otp_limit_cleared', $cleared);
        flash('success', "Code limit cleared for $cleared. The student can now tap \"send a new code\" or fill in the registration form again.");
        redirect('admin_voters.php');
    }

    if (post('action') === 'suspend_flagged') {
        $reason = mb_substr(post('reason'), 0, 200 - strlen(BULK_SUSPEND_MARK));
        if (strlen($reason) < 5) {
            flash('error', 'Give a reason (at least 5 characters). It is stored in the audit log.');
            redirect('admin.php');
        }
        $stored = $reason . BULK_SUSPEND_MARK;
        $scope = post('scope') === 'all' ? 'all' : 'email';
        $suspend = db()->prepare('UPDATE voters SET is_suspended = 1, suspended_reason = ?, session_version = session_version + 1 WHERE id = ? AND is_suspended = 0');
        $count = 0;
        foreach (flagged_registrations(db(), $scope) as $u) {
            $suspend->execute([$stored, $u['id']]);
            if ($suspend->rowCount() === 1) {
                $count++;
                audit(admin_actor($admin), 'voter_suspended', $u['matric_no'] . ' — ' . $reason . ' (bulk: ' . ($u['why'] === 'email' ? 'email domain not allowed' : ($u['why'] === 'device' ? 'shared registration device' : 'shared device + email domain not allowed')) . ')');
            }
        }
        flash('success', $count ? "$count account" . ($count === 1 ? '' : 's') . ' suspended and signed out. Use "Unsuspend all bulk-suspended" on the dashboard if you need to reverse it.' : 'No active accounts matched.');
        redirect('admin.php');
    }

    if (post('action') === 'unsuspend_bulk') {
        $reason = mb_substr(post('reason'), 0, 200);
        if (strlen($reason) < 5) {
            flash('error', 'Give a reason (at least 5 characters). It is stored in the audit log.');
            redirect('admin.php');
        }
        $unsuspend = db()->prepare('UPDATE voters SET is_suspended = 0, suspended_reason = NULL, session_version = session_version + 1 WHERE id = ? AND is_suspended = 1');
        $count = 0;
        foreach (bulk_suspended_voters(db()) as $u) {
            $unsuspend->execute([$u['id']]);
            if ($unsuspend->rowCount() === 1) {
                $count++;
                audit(admin_actor($admin), 'voter_unsuspended', $u['matric_no'] . ' — ' . $reason . ' (bulk)');
            }
        }
        flash('success', $count ? "$count account" . ($count === 1 ? '' : 's') . ' unsuspended and can log in again.' : 'No bulk-suspended accounts to reverse.');
        redirect('admin.php');
    }

    $stmt = db()->prepare('SELECT * FROM voters WHERE id = ?');
    $stmt->execute([(int) post('id')]);
    $u = $stmt->fetch();
    $back = 'admin_voters.php' . (post('q') !== '' ? '?q=' . urlencode(post('q')) : '');
    if (!$u) {
        redirect($back);
    }
    $reason = post('reason');

    if (post('action') === 'toggle_suspend') {
        if (strlen($reason) < 5) {
            flash('error', 'Give a reason (at least 5 characters). It is stored in the audit log.');
            redirect($back);
        }
        $new = $u['is_suspended'] ? 0 : 1;
        db()->prepare('UPDATE voters SET is_suspended = ?, suspended_reason = ?, session_version = session_version + 1 WHERE id = ?')
            ->execute([$new, $new ? $reason : null, $u['id']]);
        audit(admin_actor($admin), $new ? 'voter_suspended' : 'voter_unsuspended', $u['matric_no'] . ' — ' . $reason);
        flash('success', $u['full_name'] . ($new ? ' has been suspended and signed out.' : ' can log in and vote again.'));
    }

    if (post('action') === 'remove') {
        if (strlen($reason) < 10) {
            flash('error', 'Give a clear reason (at least 10 characters) for removing this registration.');
        } elseif (voter_has_any_vote((int) $u['id'])) {
            flash('error', 'This voter has already voted, so the registration cannot be removed. You can suspend it instead.');
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM voters WHERE id = ?')->execute([$u['id']]);
            $pdo->prepare('UPDATE roll SET claimed_at = NULL WHERE matric_no = ?')->execute([$u['matric_no']]);
            $pdo->commit();
            audit(admin_actor($admin), 'registration_removed', $u['matric_no'] . ' (' . mask_email($u['email']) . ') — ' . $reason);
            flash('success', 'Registration removed. The real owner of ' . $u['matric_no'] . ' can register again while registration is open.');
        }
    }
    redirect($back);
}

$q = trim((string) ($_GET['q'] ?? ''));
$filter = (string) ($_GET['f'] ?? '');
$page = max(1, (int) ($_GET['p'] ?? 1));
$per = 50;
$round = election_id();

$conds = [];
$params = [];
if ($q !== '') {
    $conds[] = '(v.matric_no LIKE ? OR v.full_name LIKE ? OR v.email LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
$conds[] = match ($filter) {
    'voted' => 'r.voter_id IS NOT NULL',
    'pending' => 'r.voter_id IS NULL',
    'suspended' => 'v.is_suspended = 1',
    default => '1 = 1',
};
$from = "FROM voters v LEFT JOIN vote_receipts r ON r.voter_id = v.id AND r.election_id = $round WHERE " . implode(' AND ', $conds);

$count = db()->prepare("SELECT COUNT(*) $from");
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);
$offset = ($page - 1) * $per;

$list = db()->prepare("SELECT v.*, r.voter_id IS NOT NULL AS has_voted $from ORDER BY v.created_at DESC LIMIT $per OFFSET $offset");
$list->execute($params);
$voters = $list->fetchAll();

$filters = ['' => 'All', 'voted' => 'Voted', 'pending' => 'Not voted', 'suspended' => 'Suspended'];
$link = function (array $p): string {
    $qs = http_build_query(array_filter($p, 'strlen'));
    return 'admin_voters.php' . ($qs ? '?' . $qs : '');
};

admin_start('Registered Voters', 'voters');
?>
<div class="stack">
<section class="panel" data-reveal="up">
    <div class="panel-head">
        <div><h2><?= icon('users') ?>Registered Voters</h2><p><?= number_format($total) ?> account<?= $total === 1 ? '' : 's' ?>. Each has a verified email and a matric number from the roll. Emails are masked.</p></div>
        <div class="toolbar">
            <form method="GET" class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search matric, name or email"><?php if ($filter): ?><input type="hidden" name="f" value="<?= e($filter) ?>"><?php endif; ?></form>
            <a class="btn btn-ghost btn-sm" href="admin_voters.php?export=1"><?= icon('file') ?>Export CSV</a>
        </div>
    </div>
    <div class="tabs">
        <?php foreach ($filters as $key => $label): ?>
            <a href="<?= e($link(['q' => $q, 'f' => $key])) ?>" class="<?= $filter === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <p class="hint">To change a registered email, use <a href="admin_approvals.php">Disputes &amp; Approvals</a>.</p>

    <?php if (!$voters): ?>
        <div class="empty"><?= icon('users') ?><p>No voters found.</p></div>
    <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Voter</th><th>Department / Level</th><th>Registered</th><th>Status</th><?= $canSetup ? '<th>Actions</th>' : '' ?></tr></thead>
            <tbody>
            <?php foreach ($voters as $u): ?>
                <tr>
                    <td><div class="person"><span class="avatar"><?= e(initials($u['full_name'])) ?></span><div><strong><?= e($u['full_name']) ?></strong><small><?= e($u['matric_no']) ?> · <?= e(mask_email($u['email'])) ?></small></div></div></td>
                    <td><?= e($u['department']) ?><small class="block muted"><?= e($u['level']) ?></small></td>
                    <td><?= e(fmt_dt($u['created_at'], 'j M Y, g:i A')) ?><small class="block muted">Last login: <?= e($u['last_login_at'] ? fmt_dt($u['last_login_at'], 'j M, g:i A') : 'never') ?></small></td>
                    <td>
                        <?= $u['has_voted'] ? '<span class="badge badge--green">Voted</span>' : '<span class="badge">Not voted</span>' ?>
                        <?php if ($u['is_suspended']): ?><span class="badge badge--red" title="<?= e((string) $u['suspended_reason']) ?>">Suspended</span><small class="block muted"><?= e((string) $u['suspended_reason']) ?></small><?php endif; ?>
                    </td>
                    <?php if ($canSetup): ?>
                        <td><div class="actions">
                            <form method="POST" class="inline-approve" data-loading data-confirm="<?= $u['is_suspended'] ? 'Lift the suspension?|' . e($u['full_name']) . ' will be able to log in and vote.' : 'Suspend this voter?|' . e($u['full_name']) . ' will be signed out and unable to vote.' ?>" <?= $u['is_suspended'] ? '' : 'data-danger' ?>>
                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle_suspend"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
                                <input name="reason" placeholder="Reason" required minlength="5" maxlength="250">
                                <button class="btn btn-ghost btn-sm" type="submit"><?= icon($u['is_suspended'] ? 'play' : 'ban') ?><?= $u['is_suspended'] ? 'Unsuspend' : 'Suspend' ?></button>
                            </form>
                            <?php if (!$u['has_voted'] && !voter_has_any_vote((int) $u['id'])): ?>
                                <form method="POST" class="inline-approve" data-loading data-confirm="Remove this registration?|Use this when someone registered with another student's matric number. The real student can then register with their own email while registration is open." data-confirm-ok="Remove registration" data-danger>
                                    <?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
                                    <input name="reason" placeholder="Reason (required)" required minlength="10" maxlength="250">
                                    <button class="btn btn-soft-danger btn-sm" type="submit"><?= icon('trash') ?>Remove</button>
                                </form>
                            <?php endif; ?>
                        </div></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php if ($pages > 1): ?>
            <nav class="pager">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <?= $i === $page ? "<span>$i</span>" : '<a href="' . e($link(['q' => $q, 'f' => $filter, 'p' => (string) $i])) . '">' . $i . '</a>' ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($canSetup): ?>
<section class="panel" data-reveal="up">
    <div class="panel-head"><div><h2><?= icon('mail') ?>Unblock Verification Codes</h2><p>After <?= OTP_MAX_SENDS_PER_HOUR ?> codes in an hour a student must wait an hour for another. Enter their matric number or email so they can request a new code straight away.</p></div></div>
    <form method="POST" class="form-grid" data-loading>
        <?= csrf_field() ?><input type="hidden" name="action" value="clear_code_limit">
        <input name="who" placeholder="Matric No (e.g. 2024/123456) or email address" required maxlength="150">
        <button type="submit" class="btn btn-primary"><?= icon('refresh') ?>Allow a New Code Now</button>
    </form>
</section>
<?php endif; ?>
</div>
<?php admin_end(); ?>
