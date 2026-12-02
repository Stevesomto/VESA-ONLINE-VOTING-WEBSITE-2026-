<?php
require __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$canRequest = admin_can($admin, 'request');
$canConfirm = admin_can($admin, 'countersign');
if (!$canRequest && !$canConfirm) {
    require_permission('countersign');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    if (!admin_password_ok($admin, (string) ($_POST['confirm_password'] ?? ''))) {
        flash('error', 'Wrong password. Nothing was changed.');
        redirect('admin_approvals.php');
    }

    if ($action === 'dispute') {
        require_permission('request');
        $type = post('type') === 'change_email' ? 'change_email' : 'release_claim';
        [$ok, $msg] = approval_submit($admin, $type, post('reason'), ['matric' => post('matric'), 'new_email' => post('new_email')]);
        flash($ok ? 'success' : 'error', $msg);
    }

    if ($action === 'approve') {
        require_permission('countersign');
        [$ok, $msg] = approval_approve($admin, (int) post('id'));
        flash($ok ? 'success' : 'error', $msg);
    }

    if ($action === 'reject') {
        [$ok, $msg] = approval_reject($admin, (int) post('id'), post('why') ?: 'No reason given');
        flash($ok ? 'success' : 'error', $msg);
    }

    redirect('admin_approvals.php');
}

$people = [];
foreach (db()->query('SELECT id, username, title FROM admins') as $row) {
    $people[(int) $row['id']] = admin_label($row);
}
$pending = db()->query("SELECT * FROM approval_requests WHERE status = 'pending' ORDER BY id")->fetchAll();
$history = db()->query("SELECT * FROM approval_requests WHERE status <> 'pending' ORDER BY id DESC LIMIT 50")->fetchAll();
$who = fn ($id) => $id ? e($people[(int) $id] ?? ('#' . $id)) : '—';

admin_start($canRequest ? 'Disputes & Approvals' : 'Confirm Requests', 'approvals');
?>
<div class="grid-2">
    <section class="panel" data-reveal="up">
        <div class="panel-head"><div><h2><?= icon('clock') ?>Waiting for confirmation</h2><p>New requests now take effect immediately. Anything listed here was recorded earlier: confirm it with your password to carry it out, or reject it.</p></div></div>
        <?php if (!$pending): ?>
            <div class="empty"><?= icon('check') ?><p>Nothing is waiting for confirmation.</p></div>
        <?php endif; ?>
        <?php foreach ($pending as $r): $p = json_decode((string) $r['payload'], true) ?: []; ?>
            <article class="request-card">
                <header>
                    <span class="badge <?= in_array($r['type'], ['wipe_all', 'reset_votes'], true) ? 'badge--red' : 'badge--tie' ?>">#<?= (int) $r['id'] ?> · <?= e(APPROVAL_LABELS[$r['type']]) ?></span>
                    <small>Started by <?= $who($r['created_by']) ?> · <?= e(fmt_dt($r['created_at'], 'j M, g:i A')) ?></small>
                </header>
                <dl class="kv">
                    <?php if ($r['matric_no']): ?><dt>Matric</dt><dd><?= e($r['matric_no']) ?></dd><?php endif; ?>
                    <?php if ($r['new_email']): ?><dt>New email</dt><dd><?= e(mask_email($r['new_email'])) ?></dd><?php endif; ?>
                    <?php if (!empty($p['sha256'])): ?><dt>Export SHA-256</dt><dd><code class="hash"><?= e($p['sha256']) ?></code></dd><dt>File</dt><dd><a href="admin_download.php?file=<?= urlencode($p['file']) ?>"><?= e($p['file']) ?></a></dd><?php endif; ?>
                    <dt>Reason</dt><dd><?= e($r['reason']) ?></dd>
                </dl>
                <?php if ($canConfirm): ?>
                    <form method="POST" class="inline-approve" data-loading data-confirm="Confirm request #<?= (int) $r['id'] ?>?|<?= e(APPROVAL_LABELS[$r['type']]) ?> will be carried out immediately.">
                        <?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <input type="password" name="confirm_password" placeholder="Your password" required autocomplete="current-password">
                        <button class="btn btn-primary btn-sm" type="submit"><?= icon('check') ?>Confirm</button>
                    </form>
                <?php endif; ?>
                <form method="POST" class="inline-approve" data-loading data-confirm="Reject request #<?= (int) $r['id'] ?>?|It will be closed without any change." data-danger>
                    <?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <input name="why" placeholder="Why reject?" maxlength="300">
                    <input type="password" name="confirm_password" placeholder="Your password" required autocomplete="current-password">
                    <button class="btn btn-soft-danger btn-sm" type="submit"><?= icon('x') ?>Reject</button>
                </form>
            </article>
        <?php endforeach; ?>
    </section>

    <?php if ($canRequest): ?>
    <section class="panel" data-reveal="right">
        <div class="panel-head"><div><h2><?= icon('shield') ?>Resolve a dispute</h2><p>Verify the student's identity in person first, using the committee's own procedure. The change takes effect as soon as you submit. No email is sent, so tell the student what to do next (register again, or use Forgot Password with the new email).</p></div></div>
        <form method="POST" class="form-grid" data-loading>
            <?= csrf_field() ?><input type="hidden" name="action" value="dispute">
            <div class="field"><label for="d_type">What happened?</label>
                <select id="d_type" name="type" required>
                    <option value="release_claim">Someone else registered this matric number → release the claim</option>
                    <option value="change_email">Student lost access to the registered email → change the email</option>
                </select>
            </div>
            <div class="field"><label for="d_matric">Matric number</label><input id="d_matric" name="matric" placeholder="e.g. 2024/123456" required maxlength="20"></div>
            <div class="field"><label for="d_email">New email (only for email change)</label><input id="d_email" type="email" name="new_email" placeholder="student@example.com" maxlength="150"></div>
            <div class="field"><label for="d_reason">Reason and how identity was verified</label><textarea id="d_reason" name="reason" required minlength="10" maxlength="1000" placeholder="e.g. Student presented ID card and course form to the Chairman on 12 Nov"></textarea></div>
            <input type="password" name="confirm_password" placeholder="Your password" required autocomplete="current-password">
            <button class="btn btn-primary btn-block" type="submit" data-confirm="Apply this dispute now?|The registration is released or the email is changed immediately."><?= icon('check') ?>Apply Dispute</button>
        </form>
        <p class="hint">Impossible for any voter who has already voted. After a release the rightful student must register again, so record releases before registration closes; after FREEZE, use an email change instead.</p>
    </section>
    <?php endif; ?>
</div>

<section class="panel" data-reveal="up">
    <div class="panel-head"><h2><?= icon('file') ?>History</h2></div>
    <?php if (!$history): ?>
        <div class="empty"><p>No completed requests yet.</p></div>
    <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>#</th><th>Request</th><th>Status</th><th>Started by / confirmed by</th><th>Result</th></tr></thead>
            <tbody>
            <?php foreach ($history as $r): ?>
                <tr>
                    <td><?= (int) $r['id'] ?></td>
                    <td><?= e(APPROVAL_LABELS[$r['type']]) ?><?= $r['matric_no'] ? '<small class="block muted">' . e($r['matric_no']) . '</small>' : '' ?></td>
                    <td><span class="badge <?= $r['status'] === 'executed' ? 'badge--green' : 'badge--red' ?>"><?= e($r['status']) ?></span></td>
                    <td><?= $who($r['created_by']) ?> / <?= $who($r['approved_by_1']) ?><small class="block muted"><?= e(fmt_dt($r['resolved_at'], 'j M, g:i A')) ?></small></td>
                    <td><?= e((string) $r['result']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php admin_end(); ?>
