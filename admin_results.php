<?php
require __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    if (!admin_password_ok($admin, (string) ($_POST['confirm_password'] ?? ''))) {
        flash('error', 'Wrong password. Nothing was changed.');
        redirect('admin_results.php');
    }
    if ($action === 'certify') {
        require_permission('request');
        [$ok, $msg] = approval_submit($admin, 'certify_results', post('reason') ?: 'Certify final results of the election');
        flash($ok ? 'success' : 'error', $msg);
    }
    if ($action === 'verification_list') {
        require_permission('setup');
        $list = publish_verification_list(db('report'));
        audit(admin_actor($admin), 'verification_list_exported', "{$list['file']} sha256 {$list['sha256']}");
        flash('success', "Verification list exported ({$list['rows']} rows). SHA-256 {$list['sha256']}");
    }
    redirect('admin_results.php');
}

$s = state();
$recon = reconcile_votes(db('report'), election_id());
$chain = verify_audit_chain(db('report'));
$exports = array_reverse(glob(exports_dir() . '/*.csv') ?: []);
$canOfficial = admin_can($admin, 'request');

admin_start('Results & Certification', 'results');
?>
<div class="grid-2">
    <div class="stack">
        <section class="panel" data-reveal="up">
            <div class="panel-head"><div><h2><?= icon('award') ?>Final results</h2><p>Computed only from the ballots table. The admin certifies the results; the export and its SHA-256 are published immediately.</p></div>
                <a class="btn btn-ghost btn-sm" href="print_winnings.php" target="_blank"><?= icon('printer') ?>Save Winnings as PDF</a></div>
            <?php if ($s['certified_at']): ?>
                <?= alert_box('success', '<strong>Certified</strong> on ' . e(fmt_dt($s['certified_at'])) . '. Published SHA-256 of <a href="admin_download.php?file=' . urlencode((string) $s['certified_file']) . '">' . e((string) $s['certified_file']) . '</a>: <code class="hash">' . e((string) $s['certified_sha256']) . '</code>') ?>
            <?php elseif ($s['phase'] !== 'CLOSED'): ?>
                <?= alert_box('info', 'Certification becomes available once voting is CLOSED.') ?>
            <?php elseif ($canOfficial): ?>
                <form method="POST" class="form-grid" data-loading data-confirm="Certify the results now?|A fresh export is created, hashed and published on the results page.">
                    <?= csrf_field() ?><input type="hidden" name="action" value="certify">
                    <input name="reason" placeholder="Note (optional)" maxlength="300">
                    <input type="password" name="confirm_password" placeholder="Your password" required autocomplete="current-password">
                    <button class="btn btn-primary btn-block" type="submit"><?= icon('shield') ?>Export &amp; Certify Results</button>
                </form>
            <?php else: ?>
                <p class="hint">The admin certifies the results.</p>
            <?php endif; ?>
        </section>

        <section class="panel" data-reveal="up">
            <div class="panel-head"><h2><?= icon('chart') ?>Exact counts from ballots</h2></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Position</th><th>Candidate</th><th class="num">Votes (%)</th></tr></thead>
                <tbody>
                <?php foreach (build_results($recon['tally']) as $r): foreach ($r['candidates'] as $c): ?>
                    <tr>
                        <td><?= e($r['position']) ?></td>
                        <td><?= e($c['name']) ?> <?= result_badge($c['status'], $s['phase'] === 'CLOSED' ? 'Elected' : 'Leading') ?></td>
                        <td class="num"><?= $r['unopposed'] ? 'Yes ' . e(format_count($c['votes'], $c['percent'])) . '<br>No ' . e(format_count($c['no'], $c['no_percent'])) : e(format_count($c['votes'], $c['percent'])) ?></td>
                    </tr>
                <?php endforeach; endforeach; ?>
                </tbody>
            </table></div>
        </section>
    </div>

    <div class="stack">
        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('shield') ?>Reconciliation</h2></div>
            <dl class="kv">
                <dt>Round</dt><dd><?= (int) $recon['election_id'] ?></dd>
                <dt>Receipts</dt><dd><?= $recon['receipts'] ?></dd>
                <dt>Ballot sets</dt><dd><?= $recon['ballot_sets'] ?> (<?= $recon['complete_sets'] ?> complete)</dd>
                <dt>Displayed snapshot</dt><dd><?= e($recon['snapshot']) ?></dd>
                <dt>Audit chain</dt><dd><?= e($chain['message']) ?></dd>
            </dl>
            <?= $recon['ok'] ? alert_box('success', 'Every receipt has exactly one complete ballot and the totals match.') : alert_box('error', e(implode(' ', $recon['issues']))) ?>
        </section>

        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('list') ?>Verification list</h2></div>
            <p class="hint">Public page: <a href="<?= e(public_url('verification.php')) ?>" target="_blank">verification.php</a> (from FREEZE). Export a CSV copy with masked emails for notice boards.</p>
            <?php if (admin_can($admin, 'setup')): ?>
                <form method="POST" class="form-grid" data-loading>
                    <?= csrf_field() ?><input type="hidden" name="action" value="verification_list">
                    <input type="password" name="confirm_password" placeholder="Your password" required autocomplete="current-password">
                    <button class="btn btn-ghost btn-block" type="submit"><?= icon('file') ?>Export Verification List</button>
                </form>
            <?php endif; ?>
        </section>

        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('file') ?>Exports</h2></div>
            <?php if (!$exports): ?><div class="empty"><p>No exports yet.</p></div><?php endif; ?>
            <ul class="activity">
                <?php foreach (array_slice($exports, 0, 12) as $path): ?>
                    <li><a href="admin_download.php?file=<?= urlencode(basename($path)) ?>"><?= e(basename($path)) ?></a><span class="mono">SHA-256 <?= e(substr(hash_file('sha256', $path), 0, 24)) ?>…</span></li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
</div>
<?php admin_end(); ?>
