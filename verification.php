<?php
require __DIR__ . '/includes/bootstrap.php';

page_start('Verification List', ['active' => 'verify']);

if (phase_index(phase()) < phase_index('FREEZE')) {
    ?>
    <section class="state-screen" data-reveal="zoom">
        <div class="state-icon state-icon--info"><?= icon('list') ?></div>
        <h1>Verification list not published yet</h1>
        <p>The list of registered voters is published as soon as registration closes, so every student can check that nobody registered with their matric number.</p>
        <div class="state-actions"><a class="btn btn-ghost btn-lg" href="index.php"><?= icon('arrow-left') ?>Back to Home</a></div>
    </section>
    <?php
    page_end();
    exit;
}

$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['p'] ?? 1));
$per = 100;
$where = $q !== '' ? 'WHERE r.matric_no LIKE ? OR r.full_name LIKE ?' : '';
$params = $q !== '' ? ["%$q%", "%$q%"] : [];

$count = db()->prepare("SELECT COUNT(*) FROM roll r $where");
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);
$offset = ($page - 1) * $per;

$stmt = db()->prepare("SELECT r.matric_no, r.full_name, v.email FROM roll r LEFT JOIN voters v ON v.matric_no = r.matric_no $where ORDER BY r.full_name LIMIT $per OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();
?>
<header class="page-hero" data-reveal="up">
    <span class="eyebrow eyebrow--dark" data-intro><?= icon('shield') ?>Published after registration</span>
    <h1 data-intro>Voter Verification List</h1>
    <p data-intro>Find your matric number and check the masked email. If someone else registered with your matric number, or the email is not yours, report it to the electoral committee <strong>before voting starts</strong>.</p>
</header>

<section class="panel" data-reveal="up">
    <div class="panel-head">
        <div><h2><?= icon('list') ?>Registered voters</h2><p><?= number_format($total) ?> students on the roll<?= $q !== '' ? ' matching "' . e($q) . '"' : '' ?>.</p></div>
        <form method="GET" class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search matric or name"></form>
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Matric No</th><th>Full Name</th><th>Registered email</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td class="mono"><?= e($r['matric_no']) ?></td>
                <td><?= e($r['full_name']) ?></td>
                <td><?= $r['email'] ? '<span class="mono">' . e(mask_email($r['email'])) . '</span>' : '<span class="badge">not registered</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="3" class="empty">No students found.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?php if ($pages > 1): ?>
        <nav class="pager">
            <?php for ($i = 1; $i <= $pages; $i++): ?>
                <?= $i === $page ? "<span>$i</span>" : '<a href="?' . e(http_build_query(array_filter(['q' => $q, 'p' => (string) $i], 'strlen'))) . '">' . $i . '</a>' ?>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</section>
<?php page_end(); ?>
