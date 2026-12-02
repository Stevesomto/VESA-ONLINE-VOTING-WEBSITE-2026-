<?php
require __DIR__ . '/includes/bootstrap.php';

$voter = require_voter();
if (voter_has_voted((int) $voter['id']) || !voting_open()) {
    redirect('vote.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $check = validate_ballot($_POST['vote'] ?? null);
    if (!$check['ok']) {
        audit('voter:' . $voter['matric_no'], 'ballot_rejected', 'preview: incomplete or invalid');
        flash('error', $check['error']);
        redirect('vote.php');
    }
    $_SESSION['ballot_preview'] = $check['ballot'];
    redirect('preview_vote.php');
}

$ballot = $_SESSION['ballot_preview'] ?? null;
if (!$ballot) {
    redirect('vote.php');
}
// The ballot may have changed shape (it can't after FREEZE, but never trust stored state).
$recheck = validate_ballot(ballot_form_values($ballot));
if (!$recheck['ok']) {
    unset($_SESSION['ballot_preview']);
    flash('error', $recheck['error']);
    redirect('vote.php');
}

$structure = ballot_structure();
$values = ballot_form_values($ballot);

page_start('Preview Your Choices', ['active' => 'ballot']);
?>
<div class="page--narrow review-page">
    <header class="page-hero" data-reveal="up">
        <span class="eyebrow eyebrow--dark" data-intro><?= icon('eye') ?>Step 2 of 2</span>
        <h1 data-intro>Preview Your Choices</h1>
        <p data-intro>Check every position carefully, <?= e($voter['full_name']) ?>. Once you confirm, your vote is final and cannot be changed.</p>
    </header>

    <div class="review-list" data-reveal-stagger>
        <?php foreach ($structure as $pid => $entry):
            $sel = $ballot[$pid];
            $cand = null;
            foreach ($entry['candidates'] as $c) {
                if ((int) $c['id'] === $sel['candidate_id']) {
                    $cand = $c;
                }
            } ?>
            <div class="review-item <?= $sel['choice'] === 'no' ? 'review-item--no' : '' ?>" data-reveal="up">
                <?= candidate_avatar($cand) ?>
                <div>
                    <small><?= e($entry['position']['name']) ?></small>
                    <strong><?= e($cand['name']) ?></strong>
                    <div class="muted"><?= e($cand['department']) ?></div>
                </div>
                <?php if ($sel['choice'] !== 'select'): ?>
                    <span class="badge <?= $sel['choice'] === 'yes' ? 'badge--green' : 'badge--red' ?> review-choice"><?= $sel['choice'] === 'yes' ? 'YES' : 'NO' ?></span>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <form method="POST" action="submit_vote.php" class="review-actions" data-reveal="up"
          data-confirm="Submit your vote?|This is final. After submitting you cannot change your choices or vote again."
          data-confirm-ok="Yes, submit my vote" data-loading>
        <?= csrf_field() ?>
        <?php foreach ($values as $pid => $value): ?>
            <input type="hidden" name="vote[<?= (int) $pid ?>]" value="<?= e($value) ?>">
        <?php endforeach; ?>
        <input type="hidden" name="preview_token" value="<?= e(ballot_fingerprint($ballot, (int) $voter['id'])) ?>">
        <a href="vote.php" class="btn btn-ghost btn-lg"><?= icon('arrow-left') ?>Edit</a>
        <button type="submit" class="btn btn-primary btn-lg"><?= icon('check') ?>Confirm and Submit</button>
    </form>
</div>
<?php page_end(); ?>
