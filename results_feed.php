<?php
require __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if (!counts_visible_to(current_voter())) {
    echo json_encode(['visible' => false]);
    exit;
}

$snap = results_snapshot();
$t = turnout();
$below = $snap['ballots'] < COUNTS_MIN_BALLOTS;
$positions = [];
if (!$below) {
    foreach (build_results($snap) as $pid => $r) {
        $positions[] = [
            'id' => $pid,
            'total' => $r['total'],
            'candidates' => array_map(fn ($c) => [
                'id' => (int) $c['id'],
                'percent' => $c['percent'],
                'no_percent' => $c['no_percent'],
                'label' => format_count($c['votes'], $c['percent']),
                'no_label' => format_count($c['no'], $c['no_percent']),
                'status' => $c['status'],
            ], $r['candidates']),
        ];
    }
}

echo json_encode([
    'visible' => true,
    'state' => voting_state(),
    'below' => $below,
    'taken' => $snap['taken_at'],
    'time' => fmt_dt($snap['taken_at'], 'g:i A'),
    'turnout' => ['registered' => number_format($t['registered']), 'voted' => number_format($t['voted']), 'percent' => $t['percent'] . '%'],
    'positions' => $positions,
]);
