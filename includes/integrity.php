<?php
declare(strict_types=1);

/* Shared by scripts/ and the admin console. All functions are read-only on the database. */

/** Recomputes every audit_log hash and checks each row links to the one before it. */
function verify_audit_chain(PDO $pdo): array
{
    $prev = str_repeat('0', 64);
    $checked = 0;
    $stmt = $pdo->query('SELECT id, created_at, actor, action, details, ip_address, prev_hash, hash FROM audit_log ORDER BY id');
    foreach ($stmt as $row) {
        $checked++;
        if ($row['prev_hash'] !== $prev) {
            return ['ok' => false, 'checked' => $checked, 'broken_at' => (int) $row['id'], 'message' => "Row {$row['id']}: prev_hash does not match the previous row (a row was removed or reordered)."];
        }
        $expected = audit_hash($row['prev_hash'], $row['action'], $row['actor'], $row['created_at'], $row['details'], $row['ip_address']);
        if (!hash_equals($expected, $row['hash'])) {
            return ['ok' => false, 'checked' => $checked, 'broken_at' => (int) $row['id'], 'message' => "Row {$row['id']}: contents were modified after it was written."];
        }
        $prev = $row['hash'];
    }
    return ['ok' => true, 'checked' => $checked, 'broken_at' => null, 'message' => "All $checked audit entries verified."];
}

/**
 * Receipts must equal complete ballot sets; every position total must equal the
 * number of ballots; the displayed snapshot must equal a fresh count from ballots.
 */
function reconcile_votes(PDO $pdo, int $electionId): array
{
    $issues = [];
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM vote_receipts WHERE election_id = ?');
    $stmt->execute([$electionId]);
    $receipts = (int) $stmt->fetchColumn();

    $positionIds = array_map('intval', $pdo->query('SELECT DISTINCT position_id FROM candidates')->fetchAll(PDO::FETCH_COLUMN));
    $required = count($positionIds);

    $stmt = $pdo->prepare('SELECT ballot_id, COUNT(*) AS n FROM ballots WHERE election_id = ? GROUP BY ballot_id');
    $stmt->execute([$electionId]);
    $sets = 0;
    $incomplete = 0;
    foreach ($stmt as $r) {
        $sets++;
        if ((int) $r['n'] !== $required) {
            $incomplete++;
        }
    }
    $complete = $sets - $incomplete;
    if ($receipts !== $complete || $incomplete > 0) {
        $issues[] = "Receipts ($receipts) do not equal complete ballot sets ($complete); incomplete sets: $incomplete.";
    }

    $stmt = $pdo->prepare('SELECT position_id, COUNT(*) AS n FROM ballots WHERE election_id = ? GROUP BY position_id');
    $stmt->execute([$electionId]);
    $totals = array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    foreach ($positionIds as $pid) {
        $n = $totals[$pid] ?? 0;
        if ($n !== $receipts) {
            $issues[] = "Position $pid has $n ballot rows but there are $receipts receipts.";
        }
    }

    $fresh = compute_tally($pdo, $electionId);
    $snapshot = null;
    $row = $pdo->query('SELECT * FROM results_snapshot WHERE id = 1')->fetch();
    if ($row && (int) $row['election_id'] === $electionId) {
        $snapCounts = json_decode($row['data'], true) ?: [];
        $normalise = function (array $counts): array {
            $out = [];
            foreach ($counts as $p => $cands) {
                foreach ($cands as $c => $choices) {
                    foreach ($choices as $choice => $n) {
                        $out["$p:$c:$choice"] = (int) $n;
                    }
                }
            }
            ksort($out);
            return $out;
        };
        if ((int) $row['ballot_count'] === $fresh['ballots']) {
            $snapshot = $normalise($snapCounts) === $normalise($fresh['counts']) ? 'matches ballots' : 'MISMATCH';
            if ($snapshot === 'MISMATCH') {
                $issues[] = 'The displayed snapshot does not match a fresh count from the ballots table.';
            }
        } else {
            $snapshot = 'older than the latest ballots (refreshes automatically)';
        }
    }

    return [
        'ok' => !$issues,
        'election_id' => $electionId,
        'receipts' => $receipts,
        'ballot_sets' => $sets,
        'complete_sets' => $complete,
        'position_totals' => $totals,
        'tally' => $fresh,
        'snapshot' => $snapshot ?? 'no snapshot yet',
        'issues' => $issues,
    ];
}

function exports_dir(): string
{
    $dir = dirname(__DIR__) . '/storage/exports';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    return $dir;
}

/** Results body (deterministic for the same ballots) used for certification. */
function results_csv_body(PDO $pdo, int $electionId): string
{
    $tally = compute_tally($pdo, $electionId);
    $out = fopen('php://temp', 'w+');
    fputcsv($out, ['position', 'candidate', 'department', 'votes', 'percent', 'no_votes', 'no_percent', 'status']);
    foreach (build_results($tally) as $r) {
        foreach ($r['candidates'] as $c) {
            fputcsv($out, [$r['position'], $c['name'], $c['department'], $c['votes'], $c['percent'], $r['unopposed'] ? $c['no'] : '', $r['unopposed'] ? $c['no_percent'] : '', $c['status']]);
        }
    }
    fputcsv($out, ['TOTAL BALLOTS', $tally['ballots'], '', '', '', '', '', '']);
    rewind($out);
    return stream_get_contents($out);
}

/** Writes the results export file and returns its path and SHA-256. */
function export_results(PDO $pdo, int $electionId): array
{
    $body = results_csv_body($pdo, $electionId);
    $header = '# ' . ELECTION_TITLE . ' | round ' . $electionId . ' | generated ' . gmdate('Y-m-d H:i:s') . " UTC\n";
    $name = 'results_round' . $electionId . '_' . gmdate('Ymd_His') . '.csv';
    $path = exports_dir() . '/' . $name;
    file_put_contents($path, $header . $body, LOCK_EX);
    return ['file' => $name, 'path' => $path, 'sha256' => hash_file('sha256', $path), 'body_sha256' => hash('sha256', $body)];
}

/** Matric, full name, masked email (or "not registered"). Never the full address. */
function publish_verification_list(PDO $pdo): array
{
    $name = 'verification_list_' . gmdate('Ymd_His') . '.csv';
    $path = exports_dir() . '/' . $name;
    $out = fopen($path, 'w');
    fputcsv($out, ['matric_no', 'full_name', 'registered_email']);
    $rows = $pdo->query('SELECT r.matric_no, r.full_name, v.email FROM roll r LEFT JOIN voters v ON v.matric_no = r.matric_no ORDER BY r.matric_no');
    $count = 0;
    foreach ($rows as $r) {
        fputcsv($out, [$r['matric_no'], $r['full_name'], $r['email'] ? mask_email($r['email']) : 'not registered']);
        $count++;
    }
    fclose($out);
    return ['file' => $name, 'path' => $path, 'rows' => $count, 'sha256' => hash_file('sha256', $path)];
}

/**
 * Registrations that may be one person registering for others: several accounts
 * registered on the same device (at any time), or from the same network within
 * $windowMinutes of each other. Each group lists its voters, oldest first.
 */
function suspicious_registrations(PDO $pdo, int $electionId, int $windowMinutes = 30, int $limit = 25): array
{
    $select = 'SELECT v.matric_no, v.full_name, v.email, v.department, v.created_at, v.reg_ip, v.reg_user_agent, v.reg_device_hash,
        r.voter_id IS NOT NULL AS has_voted
        FROM voters v LEFT JOIN vote_receipts r ON r.voter_id = v.id AND r.election_id = ' . $electionId;

    $groups = [];
    $deviceSets = [];
    $rows = $pdo->query("$select WHERE v.reg_device_hash IN (SELECT reg_device_hash FROM voters WHERE reg_device_hash IS NOT NULL GROUP BY reg_device_hash HAVING COUNT(*) > 1)
        ORDER BY v.reg_device_hash, v.created_at")->fetchAll();
    foreach ($rows as $row) {
        $groups['d' . $row['reg_device_hash']][] = $row;
    }
    foreach ($groups as $key => $voters) {
        $deviceSets[] = array_column($voters, 'matric_no');
        $groups[$key] = ['type' => 'device', 'voters' => $voters];
    }

    $rows = $pdo->query("$select WHERE v.reg_ip IN (SELECT reg_ip FROM voters WHERE reg_ip IS NOT NULL GROUP BY reg_ip HAVING COUNT(*) > 1)
        ORDER BY v.reg_ip, v.created_at")->fetchAll();
    $cluster = [];
    $flush = function () use (&$cluster, &$groups, $deviceSets): void {
        if (count($cluster) > 1) {
            $matrics = array_column($cluster, 'matric_no');
            foreach ($deviceSets as $set) {
                if (!array_diff($matrics, $set)) {
                    $cluster = [];
                    return;
                }
            }
            $agents = array_unique(array_column($cluster, 'reg_user_agent'));
            $groups[] = ['type' => 'network', 'same_browser' => count($agents) === 1, 'voters' => $cluster];
        }
        $cluster = [];
    };
    foreach ($rows as $row) {
        $last = end($cluster);
        if ($last && ($last['reg_ip'] !== $row['reg_ip'] || utc_ts($row['created_at']) - utc_ts($last['created_at']) > $windowMinutes * 60)) {
            $flush();
        }
        $cluster[] = $row;
    }
    $flush();

    $groups = array_values($groups);
    usort($groups, fn ($a, $b) => [$a['type'] !== 'device', -count($a['voters'])] <=> [$b['type'] !== 'device', -count($b['voters'])]);
    return array_slice($groups, 0, $limit);
}

/**
 * Active accounts to suspend in bulk: every account that shares its registration device
 * with another account, and every account whose email domain is not in ALLOWED_EMAIL_DOMAINS.
 * Each row has 'why' = 'device', 'email' or 'device + email'. $scope 'email' keeps only the
 * non-allowed email domains, 'device' only the shared devices.
 */
function flagged_registrations(PDO $pdo, string $scope = 'all'): array
{
    $sharedDevice = 'v.reg_device_hash IN (SELECT reg_device_hash FROM voters WHERE reg_device_hash IS NOT NULL GROUP BY reg_device_hash HAVING COUNT(*) > 1)';
    $badEmail = '0';
    $params = [];
    if (ALLOWED_EMAIL_DOMAINS) {
        $badEmail = "SUBSTRING_INDEX(v.email, '@', -1) NOT IN (" . implode(', ', array_fill(0, count(ALLOWED_EMAIL_DOMAINS), '?')) . ')';
        $params = ALLOWED_EMAIL_DOMAINS;
    }
    $stmt = $pdo->prepare("SELECT v.id, v.matric_no, v.full_name, v.email, ($sharedDevice) AS shared_device, ($badEmail) AS bad_email
        FROM voters v WHERE v.is_suspended = 0 AND (($sharedDevice) OR ($badEmail)) ORDER BY v.created_at, v.id");
    $stmt->execute(array_merge($params, $params));
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['why'] = implode(' + ', array_keys(array_filter(['device' => (int) $row['shared_device'], 'email' => (int) $row['bad_email']])));
    }
    unset($row);
    if ($scope === 'email' || $scope === 'device') {
        $rows = array_values(array_filter($rows, fn (array $r): bool => (bool) ($scope === 'email' ? $r['bad_email'] : $r['shared_device'])));
    }
    return $rows;
}

/** Marker saved on suspended_reason so bulk-suspended accounts can be unsuspended together. */
const BULK_SUSPEND_MARK = ' [bulk]';

/** Currently suspended accounts that were suspended with the bulk button. */
function bulk_suspended_voters(PDO $pdo): array
{
    $stmt = $pdo->prepare('SELECT id, matric_no, full_name, email, suspended_reason FROM voters WHERE is_suspended = 1 AND suspended_reason LIKE ? ORDER BY created_at, id');
    $stmt->execute(['%' . BULK_SUSPEND_MARK]);
    return $stmt->fetchAll();
}
