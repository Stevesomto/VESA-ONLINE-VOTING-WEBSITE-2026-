<?php
/*
 * One load-test worker: logs in voters [from, to) with an email code and casts a full ballot.
 * Prints one JSON line with timings and errors. Started by tests/acceptance.php.
 */
require __DIR__ . '/lib.php';

[$from, $to] = [(int) ($argv[1] ?? 0), (int) ($argv[2] ?? 0)];
$ids = ballot_ids();
$stats = ['ok' => 0, 'errors' => [], 'login_ms' => [], 'submit_ms' => []];

for ($i = $from; $i < $to; $i++) {
    $matric = sprintf('2025/%06d', $i);
    $email = sprintf('load%04d@test.local', $i);
    $c = new Client("load$i");
    $t = microtime(true);
    if (!voter_login($c, $matric, $email)) {
        $stats['errors'][] = "$matric login failed: " . $c->status . ' ' . substr($c->messages(), 0, 120);
        continue;
    }
    $stats['login_ms'][] = (microtime(true) - $t) * 1000;
    $c->get('vote.php');
    cast_vote($c, random_ballot($ids));
    $stats['submit_ms'][] = $c->ms;
    if ($c->location !== 'success.php') {
        $c->follow();
        $stats['errors'][] = "$matric vote failed: " . substr($c->messages(), 0, 160);
        continue;
    }
    $stats['ok']++;
    @unlink($c->jar);
}

echo json_encode($stats), PHP_EOL;
