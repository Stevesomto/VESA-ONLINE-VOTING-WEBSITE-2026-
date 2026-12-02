<?php
require __DIR__ . '/includes/bootstrap.php';

$voter = require_voter();
device_hash();

$s = state();

function logout_button(string $label = 'Logout Account', string $class = 'btn btn-ghost btn-lg'): string
{
    return '<form method="POST" action="logout.php" class="inline-form">' . csrf_field()
        . '<button type="submit" class="' . $class . '">' . icon('logout') . e($label) . '</button></form>';
}

/* --- Read-only view for voters who have already voted --- */
if (voter_has_voted((int) $voter['id'])) {
    $stmt = db()->prepare('SELECT voted_at FROM vote_receipts WHERE voter_id = ? AND election_id = ?');
    $stmt->execute([$voter['id'], election_id()]);
    $votedAt = $stmt->fetchColumn();
    page_start('My Ballot', ['active' => 'ballot']);
    ?>
    <section class="state-screen" data-reveal="zoom">
        <div class="state-icon"><?= icon('shield') ?></div>
        <span class="badge badge--green"><?= icon('check') ?>Ballot recorded</span>
        <h1>You have voted, <?= e($voter['full_name']) ?></h1>
        <p>Your vote was recorded on <strong><?= e(fmt_dt((string) $votedAt)) ?></strong>. Multiple voting is strictly prohibited by VESA policy, so this page is read-only.</p>
        <div class="state-actions"><?= logout_button('Logout') ?></div>
    </section>
    <?php if (counts_visible_to($voter)): ?>
        <header class="page-hero" data-reveal="up"><h2>Live vote counts</h2></header>
        <?php render_results(voting_state() === 'open'); ?>
    <?php endif; ?>
    <?php
    page_end();
    exit;
}

/* --- Not open: status screens --- */
if (!voting_open()) {
    page_start('Ballot', ['active' => 'ballot']);
    $vs = voting_state();
    if ($vs === 'paused') {
        ?>
        <section class="state-screen" data-reveal="zoom">
            <div class="state-icon state-icon--warn"><?= icon('pause') ?></div>
            <h1>Voting is paused</h1>
            <p>The electoral committee has temporarily paused voting. Your account is safe and you have not voted yet. Please check back shortly.</p>
            <div class="state-actions"><a class="btn btn-primary btn-lg" href="vote.php"><?= icon('refresh') ?>Check again</a><?= logout_button() ?></div>
        </section>
        <?php
    } elseif ($vs === 'ended') {
        ?>
        <section class="state-screen" data-reveal="zoom">
            <div class="state-icon state-icon--info"><?= icon('lock') ?></div>
            <h1>Voting has ended</h1>
            <p>The voting period has closed. Thank you for being part of the VESA election process.</p>
            <div class="state-actions">
                <?php if (counts_visible_to($voter)): ?><a class="btn btn-gold btn-lg" href="view_results.php"><?= icon('award') ?>View Results</a><?php endif; ?>
                <?= logout_button() ?>
            </div>
        </section>
        <?php
    } else {
        ?>
        <section class="state-screen" data-reveal="zoom">
            <div class="state-icon state-icon--info"><?= icon('clock') ?></div>
            <h1>Election Not Started</h1>
            <p>Welcome, <strong><?= e($voter['full_name']) ?></strong>. Candidates will appear here once the election is officially opened.</p>
            <?php if ($s['voting_start']): ?>
                <?= countdown($s['voting_start'], 'reload', true) ?>
                <p class="hint">Scheduled to start: <strong><?= e(fmt_dt($s['voting_start'])) ?></strong>. This page opens the ballot automatically.</p>
            <?php endif; ?>
            <div class="state-actions"><?= logout_button() ?></div>
        </section>
        <?php
    }
    page_end();
    exit;
}

/* --- The ballot: one position per step (all positions shown at once without JavaScript) --- */
$structure = ballot_structure();
$draft = isset($_SESSION['ballot_preview']) ? ballot_form_values($_SESSION['ballot_preview']) : [];
$total = count($structure);

page_start('Official Ballot', ['active' => 'ballot', 'body' => 'ballot-page']);
?>
<div class="ballot-shell" data-reveal="up">
    <div class="ballot-heading">
        <div>
            <span class="eyebrow eyebrow--dark"><?= icon('lock') ?>Secret ballot</span>
            <h1>VESA Official Ballot</h1>
            <p>Choose your leaders and vote wisely.</p>
        </div>
        <?php if ($s['voting_end']): ?>
            <div class="ballot-closes"><small>Voting closes in</small><?= countdown($s['voting_end'], 'reload', true) ?></div>
        <?php endif; ?>
    </div>

    <div class="voter-bar">
        <div class="voter-bar-item">
            <span class="voter-bar-icon"><?= icon('user') ?></span>
            <div><strong>Student: <?= e($voter['matric_no']) ?></strong><span><?= e($voter['full_name']) ?></span></div>
        </div>
        <span class="voter-bar-divider" aria-hidden="true"></span>
        <div class="voter-bar-item">
            <span class="voter-bar-icon voter-bar-icon--plain"><?= icon('graduation') ?></span>
            <div><strong>Programme:</strong><span><?= e($voter['department']) ?></span></div>
        </div>
    </div>

    <?php if (!$structure): ?>
        <div class="empty"><?= icon('users') ?><p>The electoral committee has not published the candidate list yet. Please check back shortly.</p></div>
    <?php else: ?>
    <form method="POST" action="preview_vote.php" id="ballot" data-ballot>
        <?= csrf_field() ?>

        <div class="step-meter">
            <span>Position <b data-step-num>1</b> of <?= $total ?></span>
            <span><b data-ballot-count>0</b> of <?= $total ?> chosen</span>
        </div>
        <div class="progress"><span data-ballot-progress></span></div>

        <?php $n = 0; foreach ($structure as $pid => $entry): $n++;
            $yesNo = is_unopposed($entry) && UNOPPOSED_MODE === 'yes_no'; ?>
            <section class="vote-step" id="pos-<?= $pid ?>" data-position="<?= $pid ?>" data-short="<?= e(position_short($entry['position']['name'])) ?>">
                <h2 class="vote-title">Vote for <?= e($entry['position']['name']) ?></h2>
                <p class="vote-hint">
                    <?= $yesNo ? 'Only one candidate is contesting. Choose Yes or No.' : (is_unopposed($entry) ? 'Only one candidate is contesting. Tap the candidate to confirm.' : 'Tap the candidate you want to vote for.') ?>
                </p>

                <?php if ($yesNo): $c = $entry['candidates'][0]; ?>
                    <div class="cand-grid cand-grid--single">
                        <div class="cand cand--static">
                            <span class="cand-body">
                                <?= candidate_avatar($c) ?>
                                <span class="cand-text"><span class="cand-name"><?= e($c['name']) ?></span><span class="cand-dept"><?= e($c['department']) ?></span></span>
                            </span>
                        </div>
                    </div>
                    <div class="yn-choice">
                        <label class="yn-pill yn-pill--yes">
                            <input type="radio" name="vote[<?= $pid ?>]" value="yes" <?= ($draft[$pid] ?? '') === 'yes' ? 'checked' : '' ?>>
                            <span><i class="radio-dot" aria-hidden="true"></i>Yes</span>
                        </label>
                        <label class="yn-pill yn-pill--no">
                            <input type="radio" name="vote[<?= $pid ?>]" value="no" <?= ($draft[$pid] ?? '') === 'no' ? 'checked' : '' ?>>
                            <span><i class="radio-dot" aria-hidden="true"></i>No</span>
                        </label>
                    </div>
                <?php else: ?>
                    <div class="cand-grid <?= count($entry['candidates']) === 1 ? 'cand-grid--single' : '' ?>">
                        <?php foreach ($entry['candidates'] as $c): ?>
                            <label class="cand">
                                <input type="radio" name="vote[<?= $pid ?>]" value="<?= (int) $c['id'] ?>" <?= ($draft[$pid] ?? '') === (string) $c['id'] ? 'checked' : '' ?>>
                                <span class="cand-body">
                                    <?= candidate_avatar($c) ?>
                                    <span class="cand-text"><span class="cand-name"><?= e($c['name']) ?></span><span class="cand-dept"><?= e($c['department']) ?></span></span>
                                    <span class="cand-radio"><i class="radio-dot" aria-hidden="true"></i><span class="when-off">Vote</span><span class="when-on">Voted</span></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

        <div class="wizard-nav">
            <button type="button" class="btn btn-soft btn-lg" data-prev><?= icon('arrow-left') ?>Back</button>
            <button type="button" class="btn btn-primary btn-lg" data-next><span data-next-label>Next</span><?= icon('arrow-right') ?></button>
            <button type="submit" class="btn btn-primary btn-lg" data-review data-loading><span>Next: Confirm Vote</span><?= icon('arrow-right') ?></button>
        </div>
    </form>
    <?php endif; ?>
</div>
<?php page_end(); ?>
