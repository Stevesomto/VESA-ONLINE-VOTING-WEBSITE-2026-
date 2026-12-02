<?php
require __DIR__ . '/includes/bootstrap.php';

require_admin();

$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['p'] ?? 1));
$per = 100;
$where = $q !== '' ? 'WHERE actor LIKE ? OR action LIKE ? OR details LIKE ?' : '';
$params = $q !== '' ? ["%$q%", "%$q%", "%$q%"] : [];

$count = db()->prepare("SELECT COUNT(*) FROM audit_log $where");
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);
$offset = ($page - 1) * $per;

$stmt = db()->prepare("SELECT * FROM audit_log $where ORDER BY id DESC LIMIT $per OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();
$chain = verify_audit_chain(db('report'));

$danger = ['admin_login_failed', 'login_failed', 'otp_failed', 'ballot_rejected', 'registration_rejected', 'voter_suspended', 'registration_removed', 'approval_executed', 'approval_failed', 'permission_denied', 'phase_changed'];

admin_start('Audit Log', 'audit');
?>
<?= $chain['ok'] ? alert_box('success', '<strong>Hash chain intact.</strong> ' . e($chain['message'])) : alert_box('error', '<strong>TAMPERING DETECTED.</strong> ' . e($chain['message'])) ?>
<section class="panel" data-reveal="up">
    <div class="panel-head">
        <div><h2><?= icon('file') ?>Everything that happened</h2><p><?= number_format($total) ?> entries, each linked to the previous one by SHA-256. Records logins, registrations, code failures, disputes, approvals, phase changes and votes (never who a voter chose).</p></div>
        <form method="GET" class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search actor, action or details"></form>
    </div>
    <?php if (!$rows): ?>
        <div class="empty"><?= icon('file') ?><p>No entries found.</p></div>
    <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>#</th><th>When</th><th>Who</th><th>Action</th><th>Details</th><th>Hash</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= (int) $r['id'] ?></td>
                    <td><?= e(fmt_dt(substr($r['created_at'], 0, 19), 'j M Y, g:i:s A')) ?></td>
                    <td><?= e($r['actor']) ?><small class="block muted mono"><?= e($r['ip_address']) ?></small></td>
                    <td><span class="badge <?= in_array($r['action'], $danger, true) ? 'badge--red' : 'badge--green' ?>"><?= e(str_replace('_', ' ', $r['action'])) ?></span></td>
                    <td><?= e($r['details']) ?></td>
                    <td class="mono"><?= e(substr($r['hash'], 0, 12)) ?>…</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php if ($pages > 1): ?>
            <nav class="pager">
                <?php for ($i = 1; $i <= min($pages, 30); $i++): ?>
                    <?= $i === $page ? "<span>$i</span>" : '<a href="?' . e(http_build_query(array_filter(['q' => $q, 'p' => (string) $i], 'strlen'))) . '">' . $i . '</a>' ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php admin_end(); ?>
