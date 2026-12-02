<?php
require __DIR__ . '/includes/bootstrap.php';

$voter = require_voter();
$votedAt = $_SESSION['just_voted'] ?? null;
unset($_SESSION['just_voted']);
if (!$votedAt || !voter_has_voted((int) $voter['id'])) {
    redirect('vote.php');
}

page_start('Vote Confirmed', ['active' => 'ballot']);
?>
<section class="state-screen" data-reveal="zoom">
    <div class="confetti" data-confetti></div>
    <svg class="success-check" viewBox="0 0 110 110" aria-hidden="true"><circle cx="55" cy="55" r="50"/><path d="m34 57 14 14 28-30"/></svg>
    <span class="badge badge--green" data-intro><?= icon('shield') ?>Ballot sealed</span>
    <h1 data-intro>Vote Submitted!</h1>
    <p data-intro>Thank you, <strong><?= e($voter['full_name']) ?></strong>. You have cast your vote and exercised your franchise. Your vote has been collated. Thank you for participating in the VESA Election process!</p>
    <p class="hint" data-intro>Recorded at <?= e(fmt_dt($votedAt)) ?>. Log in again at any time to see that your vote was counted.</p>
    <div class="state-actions" data-intro>
        <?php if (counts_visible_to($voter)): ?><a href="view_results.php" class="btn btn-gold btn-lg"><?= icon('chart') ?>Watch Live Counts</a><?php endif; ?>
        <form method="POST" action="logout.php" class="inline-form"><?= csrf_field() ?><button type="submit" class="btn btn-primary btn-lg"><?= icon('logout') ?>Logout &amp; Close</button></form>
    </div>
</section>
<?php page_end(); ?>
