<?php
declare(strict_types=1);

/*
 * Protected actions (disputes, certification, reset, wipe). By committee decision the
 * admin approves them alone: approval_submit() records the request with its mandatory
 * reason and carries it out at once. Every step is in the hash-chained audit log.
 * Requests left pending from earlier can be confirmed by the admin, chair or an official.
 */

/** Records a request and, for the admin, carries it out immediately. Returns [ok, message]. */
function approval_submit(array $admin, string $type, string $reason, array $data = []): array
{
    [$id, $err] = approval_create($admin, $type, $reason, $data);
    if ($err) {
        return [false, $err];
    }
    return approval_approve($admin, (int) $id);
}

const APPROVAL_LABELS = [
    'release_claim' => 'Release matric claim',
    'change_email' => 'Change registered email',
    'certify_results' => 'Certify final results',
    'reset_votes' => 'Reset votes (start new round)',
    'wipe_all' => 'Wipe everything for a new election',
];

function approval_find(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM approval_requests WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function voter_by_matric(string $matric): ?array
{
    $stmt = db()->prepare('SELECT * FROM voters WHERE matric_no = ?');
    $stmt->execute([$matric]);
    return $stmt->fetch() ?: null;
}

function voter_has_any_vote(int $voterId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM vote_receipts WHERE voter_id = ? LIMIT 1');
    $stmt->execute([$voterId]);
    return (bool) $stmt->fetchColumn();
}

/** Validates and records a request. Returns [id, null] or [null, error]. */
function approval_create(array $admin, string $type, string $reason, array $data = []): array
{
    if (!admin_can($admin, 'request')) {
        return [null, 'Only the admin can do this.'];
    }
    if (!isset(APPROVAL_LABELS[$type])) {
        return [null, 'Unknown request type.'];
    }
    if (strlen(trim($reason)) < 10) {
        return [null, 'Give a clear reason (at least 10 characters). It is stored in the audit log.'];
    }
    $matric = $voterId = $newEmail = $payload = null;

    if ($type === 'release_claim' || $type === 'change_email') {
        $matric = normalize_matric((string) ($data['matric'] ?? ''));
        $voter = voter_by_matric($matric);
        if (!$voter) {
            return [null, 'No registered voter has that matric number.'];
        }
        if (voter_has_any_vote((int) $voter['id'])) {
            return [null, 'This voter has already voted. Disputes are impossible after voting.'];
        }
        $voterId = (int) $voter['id'];
        if ($type === 'change_email') {
            $newEmail = normalize_email((string) ($data['new_email'] ?? ''));
            if ($p = email_problem($newEmail)) {
                return [null, $p];
            }
            $stmt = db()->prepare('SELECT COUNT(*) FROM voters WHERE email = ?');
            $stmt->execute([$newEmail]);
            if ((int) $stmt->fetchColumn() > 0) {
                return [null, 'That email already belongs to a registered voter.'];
            }
        }
    }

    if ($type === 'certify_results') {
        if (phase() !== 'CLOSED') {
            return [null, 'Results can only be certified after voting is CLOSED.'];
        }
        $export = export_results(db(), election_id());
        $payload = json_encode(['file' => $export['file'], 'sha256' => $export['sha256'], 'body_sha256' => $export['body_sha256'], 'round' => election_id()]);
    }
    if ($type === 'reset_votes' && phase() !== 'CLOSED') {
        return [null, 'Votes can only be reset after voting is CLOSED (end the round first).'];
    }
    if ($type === 'wipe_all') {
        if (phase() === 'VOTING') {
            return [null, 'Wiping is impossible while voting is open.'];
        }
        if (DB_ADMIN_USER === '') {
            return [null, 'Wiping needs the separate admin database account (DB_ADMIN_USER in .env).'];
        }
    }

    $stmt = db()->prepare("SELECT COUNT(*) FROM approval_requests WHERE type = ? AND status = 'pending' AND (matric_no <=> ?)");
    $stmt->execute([$type, $matric]);
    if ((int) $stmt->fetchColumn() > 0) {
        return [null, 'An identical request is already waiting for approval.'];
    }

    db()->prepare('INSERT INTO approval_requests (type, matric_no, voter_id, new_email, reason, payload, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$type, $matric, $voterId, $newEmail, trim($reason), $payload, $admin['id'], now_sql()]);
    $id = (int) db()->lastInsertId();
    audit(admin_actor($admin), 'approval_requested', "#$id " . $type . ($matric ? " $matric" : '') . ' — ' . trim($reason));
    return [$id, null];
}

/** Confirms a pending request and carries it out immediately. Returns [ok, message]. */
function approval_approve(array $admin, int $id): array
{
    if (!admin_can($admin, 'countersign')) {
        return [false, 'Your role cannot confirm requests.'];
    }
    $pdo = db();
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM approval_requests WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $req = $stmt->fetch();
    if (!$req || $req['status'] !== 'pending' || $req['approved_by_1']) {
        $pdo->rollBack();
        return [false, 'This request is no longer pending.'];
    }
    $pdo->prepare('UPDATE approval_requests SET approved_by_1 = ?, approved_at_1 = ? WHERE id = ?')->execute([$admin['id'], now_sql(), $id]);
    $pdo->commit();
    audit(admin_actor($admin), 'approval_given', "#$id {$req['type']} confirmed by " . admin_label($admin));

    $req = approval_find($id);
    [$ok, $result] = approval_execute($req);
    db()->prepare('UPDATE approval_requests SET status = ?, resolved_by = ?, resolved_at = ?, result = ? WHERE id = ?')
        ->execute([$ok ? 'executed' : 'failed', $admin['id'], now_sql(), $result, $id]);
    audit(admin_actor($admin), $ok ? 'approval_executed' : 'approval_failed', "#$id {$req['type']}: $result");
    return [$ok, $result];
}

function approval_reject(array $admin, int $id, string $why): array
{
    if (!admin_can($admin, 'countersign') && !admin_can($admin, 'request')) {
        return [false, 'You cannot reject requests.'];
    }
    $stmt = db()->prepare("UPDATE approval_requests SET status = 'rejected', resolved_by = ?, resolved_at = ?, result = ? WHERE id = ? AND status = 'pending'");
    $stmt->execute([$admin['id'], now_sql(), 'Rejected: ' . trim($why), $id]);
    if ($stmt->rowCount() !== 1) {
        return [false, 'This request is no longer pending.'];
    }
    audit(admin_actor($admin), 'approval_rejected', "#$id — " . trim($why));
    return [true, 'Request rejected.'];
}

/** Carries out an approved request. Re-checks every precondition at execution time. */
function approval_execute(array $req): array
{
    try {
        switch ($req['type']) {
            case 'release_claim':
            case 'change_email':
                $stmt = db()->prepare('SELECT * FROM voters WHERE id = ? AND matric_no = ?');
                $stmt->execute([$req['voter_id'], $req['matric_no']]);
                $voter = $stmt->fetch();
                if (!$voter) {
                    return [false, 'The voter account no longer exists.'];
                }
                if (voter_has_any_vote((int) $voter['id'])) {
                    return [false, 'The voter has voted since the request was made; nothing was changed.'];
                }
                $pdo = db();
                $pdo->beginTransaction();
                if ($req['type'] === 'release_claim') {
                    $pdo->prepare('DELETE FROM voters WHERE id = ?')->execute([$voter['id']]);
                    $pdo->prepare('UPDATE roll SET claimed_at = NULL WHERE matric_no = ?')->execute([$voter['matric_no']]);
                    $pdo->commit();
                    return [true, 'Claim released: ' . $voter['matric_no'] . ' can be registered again by its rightful owner.'];
                }
                $pdo->prepare('UPDATE voters SET email = ?, session_version = session_version + 1 WHERE id = ?')->execute([$req['new_email'], $voter['id']]);
                $pdo->commit();
                return [true, 'Email changed to ' . mask_email($req['new_email']) . '. Tell the student to use Forgot Password with that email to set a new password (no email is sent about the change).'];

            case 'certify_results':
                $p = json_decode((string) $req['payload'], true) ?: [];
                if (phase() !== 'CLOSED' || (int) ($p['round'] ?? 0) !== election_id()) {
                    return [false, 'The election is not closed or the round changed; nothing was certified.'];
                }
                $path = exports_dir() . '/' . basename((string) $p['file']);
                if (!is_file($path) || !hash_equals((string) $p['sha256'], hash_file('sha256', $path))) {
                    return [false, 'The export file was changed after it was approved; nothing was certified.'];
                }
                if (!hash_equals((string) $p['body_sha256'], hash('sha256', results_csv_body(db(), election_id())))) {
                    return [false, 'The counts no longer match the export; nothing was certified.'];
                }
                db()->prepare('UPDATE election_state SET certified_at = ?, certified_sha256 = ?, certified_file = ?, counts_visible = 1, updated_at = ? WHERE id = 1')
                    ->execute([now_sql(), $p['sha256'], basename((string) $p['file']), now_sql()]);
                return [true, 'Results certified and published. SHA-256 ' . $p['sha256']];

            case 'reset_votes':
                if (phase() !== 'CLOSED') {
                    return [false, 'Voting is not closed; nothing was reset.'];
                }
                db()->prepare("UPDATE election_state SET phase = 'FREEZE', round = round + 1, voting_start = NULL, voting_end = NULL, voting_paused = 0, counts_visible = 0, certified_at = NULL, certified_sha256 = NULL, certified_file = NULL, updated_at = ? WHERE id = 1")
                    ->execute([now_sql()]);
                return [true, 'A new voting round has started. Previous ballots are archived (never deleted) and every voter can vote again.'];

            case 'wipe_all':
                if (phase() === 'VOTING') {
                    return [false, 'Voting is open; nothing was wiped.'];
                }
                $admin = db('admin');
                $admin->exec('TRUNCATE TABLE ballots');
                $admin->exec('TRUNCATE TABLE vote_receipts');
                $admin->prepare("UPDATE election_state SET phase = 'SETUP', round = round + 1, reg_start = NULL, reg_end = NULL, voting_start = NULL, voting_end = NULL, voting_paused = 0, counts_visible = 0, certified_at = NULL, certified_sha256 = NULL, certified_file = NULL, updated_at = ? WHERE id = 1")
                    ->execute([now_sql()]);
                $images = $admin->query('SELECT image_path FROM candidates WHERE image_path IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
                $admin->exec('DELETE FROM results_snapshot');
                $admin->exec('DELETE FROM otp_codes');
                $admin->exec('DELETE FROM security_events');
                $admin->exec('DELETE FROM voters');
                $admin->exec('DELETE FROM candidates');
                $admin->exec('DELETE FROM roll');
                foreach ($images as $path) {
                    if (str_starts_with($path, 'uploads/') && is_file(dirname(__DIR__) . '/' . $path)) {
                        unlink(dirname(__DIR__) . '/' . $path);
                    }
                }
                return [true, 'Everything was wiped. Admin accounts and the audit log were kept.'];
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        error_log('Approval execution failed: ' . $e->getMessage());
        return [false, 'Execution failed: ' . $e->getMessage()];
    }
    return [false, 'Unknown request type.'];
}
