<?php
/*
 * Checks receipts against ballots and the displayed snapshot. Exit code 0 = consistent.
 * Usage: php scripts/reconcile_votes.php [round]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

$pdo = db('report');
$round = isset($argv[1]) ? (int) $argv[1] : (int) $pdo->query('SELECT round FROM election_state WHERE id = 1')->fetchColumn();
$r = reconcile_votes($pdo, $round);

echo "Round:              {$r['election_id']}\n";
echo "Receipts:           {$r['receipts']}\n";
echo "Ballot sets:        {$r['ballot_sets']} ({$r['complete_sets']} complete)\n";
echo "Displayed snapshot: {$r['snapshot']}\n";
echo "Per-position totals:\n";
foreach ($r['position_totals'] as $pid => $n) {
    echo "  position $pid: $n\n";
}
echo "Per-candidate counts (from ballots):\n";
foreach ($r['tally']['counts'] as $pid => $cands) {
    foreach ($cands as $cid => $choices) {
        foreach ($choices as $choice => $n) {
            echo "  position $pid candidate $cid $choice: $n\n";
        }
    }
}
if ($r['ok']) {
    echo "RESULT: OK — every receipt has exactly one complete ballot and totals match.\n";
    exit(0);
}
echo "RESULT: MISMATCH\n";
foreach ($r['issues'] as $issue) {
    echo "  - $issue\n";
}
exit(1);
