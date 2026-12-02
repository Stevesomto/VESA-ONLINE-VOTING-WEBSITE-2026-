<?php
require __DIR__ . '/includes/bootstrap.php';

$voter = require_voter();
$actor = 'voter:' . $voter['matric_no'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('vote.php');
}

function reject_vote(string $actor, string $why, string $message, string $to = 'vote.php'): never
{
    audit($actor, 'ballot_rejected', $why);
    flash('error', $message);
    redirect($to);
}

if (voter_has_voted((int) $voter['id'])) {
    reject_vote($actor, 'already voted', 'Sorry, you have already cast your vote before! Multiple voting is strictly prohibited by VESA policy.');
}
if (!voting_open()) {
    reject_vote($actor, 'voting not open', 'Voting is not open at the moment, so nothing was recorded.');
}

// Re-validate every selection from scratch; nothing from the preview is trusted.
$check = validate_ballot($_POST['vote'] ?? null);
if (!$check['ok']) {
    reject_vote($actor, 'incomplete or invalid ballot', $check['error']);
}
$ballot = $check['ballot'];

// The submitted ballot must be exactly the one this voter previewed in this session.
$preview = $_SESSION['ballot_preview'] ?? null;
if (!$preview || $preview !== $ballot || !hash_equals(ballot_fingerprint($ballot, (int) $voter['id']), post('preview_token'))) {
    unset($_SESSION['ballot_preview']);
    reject_vote($actor, 'ballot changed after preview', 'Your ballot did not match what you previewed, so nothing was recorded. Please choose again.');
}

$pdo = db();
$device = device_hash();
$electionId = election_id();
$votedAt = now_sql();

// Serialise votes from the same device so two accounts can't race past the device check.
$pdo->prepare('SELECT GET_LOCK(?, 10)')->execute(['vesa_dev_' . substr($device, 0, 40)]);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT voter_id FROM vote_receipts WHERE election_id = ? AND device_hash = ? AND voter_id <> ? LIMIT 1');
    $stmt->execute([$electionId, $device, $voter['id']]);
    if ($stmt->fetchColumn()) {
        $pdo->rollBack();
        $pdo->prepare('UPDATE voters SET is_suspended = 1, suspended_reason = ? WHERE id = ?')
            ->execute(['Tried to vote on a device that had already cast a ballot for another voter (' . gmdate('Y-m-d H:i') . ' UTC)', $voter['id']]);
        audit($actor, 'voter_suspended', 'second account on a device that already voted');
        unset($_SESSION['ballot_preview'], $_SESSION['voter']);
        page_start('SECURITY BLOCK', ['active' => 'ballot']);
        echo '<section class="state-screen" data-reveal="zoom"><div class="state-icon state-icon--danger">' . icon('ban') . '</div>'
            . '<h1>SECURITY BLOCK</h1><p>This phone or computer has already been used to cast a ballot for another student. '
            . 'Your account has been <strong>suspended</strong> and your vote was <strong>not</strong> recorded.</p>'
            . '<p>Contact the electoral committee. Only an admin can lift the suspension after checking your identity.</p>'
            . '<div class="state-actions"><a class="btn btn-ghost btn-lg" href="index.php">' . icon('home') . 'Back to Home</a></div></section>';
        page_end();
        exit;
    }

    // The receipt's primary key (voter_id, election_id) makes a second vote impossible.
    $pdo->prepare('INSERT INTO vote_receipts (voter_id, election_id, voted_at, device_hash, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$voter['id'], $electionId, $votedAt, $device, client_ip(), user_agent()]);

    $ballotId = random_bytes(16);
    $insert = $pdo->prepare('INSERT INTO ballots (ballot_id, election_id, position_id, candidate_id, choice) VALUES (?, ?, ?, ?, ?)');
    foreach ($ballot as $positionId => $sel) {
        $insert->execute([$ballotId, $electionId, $positionId, $sel['candidate_id'], $sel['choice']]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['vesa_dev_' . substr($device, 0, 40)]);
    if ($e instanceof PDOException && $e->getCode() === '23000') {
        unset($_SESSION['ballot_preview']);
        reject_vote($actor, 'duplicate submission', 'Sorry, you have already cast your vote before! Multiple voting is strictly prohibited by VESA policy.');
    }
    error_log('Vote submission failed for voter ' . $voter['id'] . ': ' . $e->getMessage());
    reject_vote($actor, 'system error', 'Your vote could not be saved because of a system error. Nothing was recorded — please try again.', 'preview_vote.php');
}
$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['vesa_dev_' . substr($device, 0, 40)]);

unset($_SESSION['ballot_preview']);
audit($actor, 'voted');

$_SESSION['just_voted'] = $votedAt;
redirect('success.php');
