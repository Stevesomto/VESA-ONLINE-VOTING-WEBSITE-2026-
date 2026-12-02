<?php
require __DIR__ . '/includes/bootstrap.php';

$voter = current_voter();
page_start('Election Results', ['active' => 'results']);

if (!counts_visible_to($voter)) {
    $s = state();
    ?>
    <section class="state-screen" data-reveal="zoom">
        <div class="state-icon state-icon--info"><?= icon('chart') ?></div>
        <h1>Results are not yet available</h1>
        <p>The election results are not yet ready. Please check back later!
            <?= COUNTS_VISIBILITY === 'after_vote' ? 'Live counts are shown only to voters who have already voted.' : 'Counts appear here when the electoral committee turns them on.' ?></p>
        <?php if (voting_state() === 'open' && $s['voting_end']): ?>
            <p class="hint">Voting closes in</p>
            <?= countdown($s['voting_end'], '', true) ?>
        <?php endif; ?>
        <div class="state-actions"><a class="btn btn-ghost btn-lg" href="index.php"><?= icon('arrow-left') ?>Back to Home</a></div>
    </section>
    <?php
    page_end();
    exit;
}

$s = state();
$live = voting_state() === 'open' || voting_state() === 'paused';
?>
<header class="page-hero" data-reveal="up">
    <span class="eyebrow eyebrow--dark" data-intro><?= icon('award') ?><?= $live ? 'Live vote counts' : ($s['certified_at'] ? 'Certified final results' : 'Final count (awaiting certification)') ?></span>
    <h1 data-intro>VESA Election Results</h1>
    <p data-intro><?= e(ELECTION_TITLE) ?> · <?= e(ORG_NAME) ?>, <?= e(UNIVERSITY) ?></p>
    <?php if ($live): ?>
        <p data-intro><span class="status-pill status-pill--live"><i></i>Live · refreshes every <?= COUNTS_SNAPSHOT_SECONDS ?> seconds</span></p>
    <?php elseif ($s['certified_at']): ?>
        <p class="hint" data-intro>Certified on <?= e(fmt_dt($s['certified_at'])) ?> by two officials. Export SHA-256: <code class="hash"><?= e($s['certified_sha256']) ?></code></p>
    <?php endif; ?>
</header>

<?php render_results($live, $live ? 'Leading' : 'Elected'); ?>

<div class="text-center" data-reveal="up"><a class="btn btn-ghost" href="<?= $voter ? 'vote.php' : 'index.php' ?>"><?= icon('arrow-left') ?>Back</a></div>
<?php page_end(); ?>
