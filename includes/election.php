<?php
declare(strict_types=1);

const PHASES = ['SETUP', 'REGISTRATION', 'FREEZE', 'VOTING', 'CLOSED'];

/* The home page warns that voting is about to close this many minutes before the end. */
const CLOSING_SOON_MINUTES = 60;

/* One message for every roll-related failure so nobody can probe who is on the roll or registered. */
const REGISTRATION_GENERIC_ERROR = 'We could not register you with these details. Check your matric number, and that your surname and at least your first or middle name are spelt as on the class list. If they are and you still cannot register, contact the electoral committee.';
const ACCOUNT_SUSPENDED_ERROR = 'Suspended, contact the committee chairman or IT technician for assistance';

/**
 * The election_state row, after applying any phase change that is due by the clock.
 * Automatic transitions (all forward, all audited):
 *   SETUP → REGISTRATION at reg_start, REGISTRATION → FREEZE at reg_end,
 *   FREEZE → VOTING at voting_start, VOTING → CLOSED at voting_end.
 */
function state(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }
    $row = db()->query('SELECT * FROM election_state WHERE id = 1')->fetch();
    if (!$row) {
        db()->exec('INSERT IGNORE INTO election_state (id) VALUES (1)');
        $row = db()->query('SELECT * FROM election_state WHERE id = 1')->fetch();
    }
    for ($i = 0; $i < 4; $i++) {
        $next = due_phase($row);
        if ($next === null) {
            break;
        }
        $stmt = db()->prepare('UPDATE election_state SET phase = ?, updated_at = ? WHERE id = 1 AND phase = ? AND round = ?');
        $stmt->execute([$next, now_sql(), $row['phase'], $row['round']]);
        if ($stmt->rowCount() === 1) {
            audit('system', 'phase_changed', "{$row['phase']} → $next (scheduled)");
        }
        $row = db()->query('SELECT * FROM election_state WHERE id = 1')->fetch();
    }
    return $cache = $row;
}

function due_phase(array $s): ?string
{
    $now = time();
    return match ($s['phase']) {
        'SETUP' => $s['reg_start'] && $s['reg_end'] && $now >= utc_ts($s['reg_start']) ? 'REGISTRATION' : null,
        'REGISTRATION' => $s['reg_end'] && $now > utc_ts($s['reg_end']) ? 'FREEZE' : null,
        'FREEZE' => $s['voting_start'] && $s['voting_end'] && $now >= utc_ts($s['voting_start']) ? 'VOTING' : null,
        'VOTING' => $s['voting_end'] && $now > utc_ts($s['voting_end']) ? 'CLOSED' : null,
        default => null,
    };
}

function phase(): string
{
    return state()['phase'];
}

function election_id(): int
{
    return (int) state()['round'];
}

function phase_index(string $phase): int
{
    return (int) array_search($phase, PHASES, true);
}

function registration_open(): bool
{
    $s = state();
    return $s['phase'] === 'REGISTRATION' && (!$s['reg_end'] || time() <= utc_ts($s['reg_end']));
}

function voting_open(): bool
{
    $s = state();
    return $s['phase'] === 'VOTING' && !$s['voting_paused'] && (!$s['voting_end'] || time() <= utc_ts($s['voting_end']));
}

/** Simplified view of voting for screens: unset | upcoming | open | paused | ended */
function voting_state(): string
{
    $s = state();
    return match ($s['phase']) {
        'VOTING' => $s['voting_paused'] ? 'paused' : 'open',
        'CLOSED' => 'ended',
        default => $s['voting_start'] ? 'upcoming' : 'unset',
    };
}

/** unset | upcoming | open | closed */
function registration_state(): string
{
    $s = state();
    return match ($s['phase']) {
        'SETUP' => $s['reg_start'] ? 'upcoming' : 'unset',
        'REGISTRATION' => 'open',
        default => 'closed',
    };
}

/* Roll, candidates and positions are editable only in SETUP and REGISTRATION. */
function election_locked(): bool
{
    return !in_array(phase(), ['SETUP', 'REGISTRATION'], true);
}

function election_milestone(): array
{
    $s = state();
    return match ($s['phase']) {
        'VOTING' => $s['voting_paused']
            ? ['tone' => 'warn', 'label' => 'Voting is paused', 'caption' => 'The electoral committee has paused voting. Please check back shortly.', 'at' => null]
            : ['tone' => 'live', 'label' => 'Voting is live', 'caption' => 'Voting closes in', 'at' => $s['voting_end']],
        'CLOSED' => ['tone' => 'done', 'label' => 'Voting has ended', 'caption' => $s['certified_at'] ? 'Final results have been certified.' : 'Final results will be certified by the electoral committee.', 'at' => null],
        'FREEZE' => $s['voting_start']
            ? ['tone' => 'soon', 'label' => 'Registration closed', 'caption' => 'Voting opens in', 'at' => $s['voting_start']]
            : ['tone' => 'soon', 'label' => 'Registration closed', 'caption' => 'Check the verification list while the committee prepares the ballot.', 'at' => null],
        'REGISTRATION' => ['tone' => 'live', 'label' => 'Registration is open', 'caption' => 'Registration closes in', 'at' => $s['reg_end']],
        default => $s['reg_start']
            ? ['tone' => 'soon', 'label' => 'Registration opens soon', 'caption' => 'Registration opens in', 'at' => $s['reg_start']]
            : ['tone' => 'idle', 'label' => 'Election schedule coming soon', 'caption' => 'The electoral committee will announce dates shortly.', 'at' => null],
    };
}

/**
 * The automatic notice on the voter home page (students get no announcement emails).
 * Returns ['tone' => info|success|warn, 'text' => ...] or null when there is nothing to say.
 */
function election_notice(): ?array
{
    $s = state();
    $when = fn (?string $utc) => fmt_dt((string) $utc, 'l, j F \a\t g:i A');
    switch ($s['phase']) {
        case 'SETUP':
            return $s['reg_start'] ? ['tone' => 'info', 'text' => 'Voter registration opens on ' . $when($s['reg_start']) . '.'] : null;
        case 'REGISTRATION':
            return ['tone' => 'success', 'text' => 'Voter registration is open' . ($s['reg_end'] ? ' until ' . $when($s['reg_end']) : '')
                . '. Register now with your matric number and your own email address.'];
        case 'FREEZE':
            return ['tone' => 'info', 'text' => 'Registration has closed. ' . ($s['voting_start'] ? 'Voting starts on ' . $when($s['voting_start']) . '. ' : '')
                . 'Check the verification list to make sure your registration is correct.'];
        case 'VOTING':
            if ($s['voting_paused']) {
                return ['tone' => 'warn', 'text' => 'Voting has been paused by the electoral committee. Please check back shortly.'];
            }
            $left = $s['voting_end'] ? utc_ts($s['voting_end']) - time() : null;
            if ($left !== null && $left <= CLOSING_SOON_MINUTES * 60) {
                return ['tone' => 'warn', 'text' => 'Voting closes in less than ' . (int) ceil(max($left, 60) / 60) . ' minute' . ($left > 60 ? 's' : '')
                    . ', at ' . fmt_dt((string) $s['voting_end'], 'g:i A') . '. If you registered but have not voted, log in and vote now.'];
            }
            return ['tone' => 'success', 'text' => 'Voting has started' . ($s['voting_end'] ? ' and closes on ' . $when($s['voting_end']) : '')
                . '. Log in with your matric number and password to cast your vote.'];
        default:
            return ['tone' => 'info', 'text' => 'Voting has closed. Thank you for taking part. '
                . ($s['certified_at'] ? 'The official results have been certified.' : 'The electoral committee will publish the certified results.')];
    }
}

/* --- Positions and candidates --------------------------------------------- */

function positions(): array
{
    static $cache = null;
    return $cache ??= db()->query('SELECT * FROM positions ORDER BY sort_order')->fetchAll();
}

/**
 * Ballot structure: [position_id => ['position' => row, 'candidates' => rows]] in hierarchy
 * order, only positions that have candidates.
 */
function ballot_structure(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $structure = [];
    foreach (positions() as $p) {
        $structure[(int) $p['id']] = ['position' => $p, 'candidates' => []];
    }
    foreach (db()->query('SELECT * FROM candidates ORDER BY name') as $c) {
        $structure[(int) $c['position_id']]['candidates'][] = $c;
    }
    return $cache = array_filter($structure, fn ($p) => $p['candidates']);
}

function is_unopposed(array $entry): bool
{
    return count($entry['candidates']) === 1;
}

function position_short(string $position): string
{
    return [
        'Vice President' => 'VP',
        'Secretary General' => 'Sec. Gen.',
        'Assistant Secretary General' => 'Asst. Sec. Gen.',
        'Financial Secretary' => 'Fin. Sec.',
        'Director of Welfare' => 'Welfare',
        'Director of Socials (DOS)' => 'DOS',
        'Director of Games (DOG)' => 'DOG',
        'Public Relation Officer (PRO)' => 'PRO',
    ][$position] ?? $position;
}

/**
 * Validates a complete ballot from raw input [position_id => value].
 * Every position on the ballot must be present; contested positions take a
 * candidate id, unopposed positions take 'yes'/'no' (yes_no mode) or the
 * candidate id (confirm mode). Anything else rejects the whole ballot.
 *
 * @return array{ok: bool, error?: string, ballot?: array<int, array{candidate_id: int, choice: string}>}
 */
function validate_ballot(mixed $raw): array
{
    $structure = ballot_structure();
    if (!$structure) {
        return ['ok' => false, 'error' => 'There are no candidates on the ballot.'];
    }
    if (!is_array($raw)) {
        return ['ok' => false, 'error' => 'Your ballot was empty. Make a choice for every position.'];
    }
    foreach (array_keys($raw) as $key) {
        if (!ctype_digit((string) $key) || !isset($structure[(int) $key])) {
            return ['ok' => false, 'error' => 'Your ballot contained a position that is not on this election. Nothing was recorded.'];
        }
    }
    $ballot = [];
    $missing = [];
    foreach ($structure as $positionId => $entry) {
        $value = $raw[$positionId] ?? $raw[(string) $positionId] ?? null;
        if (!is_string($value) && !is_int($value)) {
            $missing[] = $entry['position']['name'];
            continue;
        }
        $value = (string) $value;
        if (is_unopposed($entry) && UNOPPOSED_MODE === 'yes_no') {
            if (!in_array($value, ['yes', 'no'], true)) {
                return ['ok' => false, 'error' => 'Choose Yes or No for ' . $entry['position']['name'] . '. Nothing was recorded.'];
            }
            $ballot[$positionId] = ['candidate_id' => (int) $entry['candidates'][0]['id'], 'choice' => $value];
            continue;
        }
        $ids = array_map(fn ($c) => (string) $c['id'], $entry['candidates']);
        if (!ctype_digit($value) || !in_array($value, $ids, true)) {
            return ['ok' => false, 'error' => 'Your choice for ' . $entry['position']['name'] . ' is not a candidate for that position. Nothing was recorded.'];
        }
        $ballot[$positionId] = ['candidate_id' => (int) $value, 'choice' => 'select'];
    }
    if ($missing) {
        return ['ok' => false, 'error' => 'You must make a choice for every position. Missing: ' . implode(', ', $missing) . '. Nothing was recorded.'];
    }
    ksort($ballot);
    return ['ok' => true, 'ballot' => $ballot];
}

/** Turns a validated ballot back into form values [position_id => value]. */
function ballot_form_values(array $ballot): array
{
    $values = [];
    foreach ($ballot as $positionId => $sel) {
        $values[$positionId] = $sel['choice'] === 'select' ? (string) $sel['candidate_id'] : $sel['choice'];
    }
    return $values;
}

/* Binds a previewed ballot to this voter, session and election round. */
function ballot_fingerprint(array $ballot, int $voterId): string
{
    return hash_hmac('sha256', json_encode([$ballot, $voterId, election_id(), session_id()]), APP_SECRET);
}

/** Votes cast in the current round. While this is 0 the admin may move phases backwards. */
function votes_this_round(): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM vote_receipts WHERE election_id = ?');
    $stmt->execute([election_id()]);
    return (int) $stmt->fetchColumn();
}

function voter_has_voted(int $voterId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM vote_receipts WHERE voter_id = ? AND election_id = ?');
    $stmt->execute([$voterId, election_id()]);
    return (bool) $stmt->fetchColumn();
}

/* --- Counts: computed only from ballots, shown only from the snapshot ------- */

/** Raw tally straight from the ballots table for the current round. */
function compute_tally(?PDO $pdo = null, ?int $electionId = null): array
{
    $pdo ??= db();
    $electionId ??= election_id();
    $stmt = $pdo->prepare('SELECT COUNT(DISTINCT ballot_id) FROM ballots WHERE election_id = ?');
    $stmt->execute([$electionId]);
    $ballots = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT position_id, candidate_id, choice, COUNT(*) AS n FROM ballots WHERE election_id = ? GROUP BY position_id, candidate_id, choice');
    $stmt->execute([$electionId]);
    $counts = [];
    foreach ($stmt as $r) {
        $counts[(int) $r['position_id']][(int) $r['candidate_id']][$r['choice']] = (int) $r['n'];
    }
    return ['ballots' => $ballots, 'counts' => $counts];
}

/**
 * Counts as displayed. Served from results_snapshot and recomputed from ballots at
 * most every COUNTS_SNAPSHOT_SECONDS, so single votes can't be inferred from jumps.
 */
function results_snapshot(): array
{
    $pdo = db();
    $electionId = election_id();
    $row = $pdo->query('SELECT * FROM results_snapshot WHERE id = 1')->fetch();
    $fresh = $row && (int) $row['election_id'] === $electionId && time() - utc_ts($row['taken_at']) < COUNTS_SNAPSHOT_SECONDS;
    if (!$fresh) {
        $pdo->query("SELECT GET_LOCK('vesa_snapshot', 5)");
        try {
            $row = $pdo->query('SELECT * FROM results_snapshot WHERE id = 1')->fetch();
            $fresh = $row && (int) $row['election_id'] === $electionId && time() - utc_ts($row['taken_at']) < COUNTS_SNAPSHOT_SECONDS;
            if (!$fresh) {
                $tally = compute_tally($pdo, $electionId);
                $pdo->prepare('INSERT INTO results_snapshot (id, election_id, ballot_count, data, taken_at) VALUES (1, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE election_id = VALUES(election_id), ballot_count = VALUES(ballot_count), data = VALUES(data), taken_at = VALUES(taken_at)')
                    ->execute([$electionId, $tally['ballots'], json_encode($tally['counts']), now_sql()]);
                $row = ['ballot_count' => $tally['ballots'], 'data' => json_encode($tally['counts']), 'taken_at' => now_sql()];
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('vesa_snapshot')");
        }
    }
    $counts = [];
    foreach (json_decode($row['data'], true) ?: [] as $pid => $cands) {
        foreach ($cands as $cid => $choices) {
            $counts[(int) $pid][(int) $cid] = $choices;
        }
    }
    return ['ballots' => (int) $row['ballot_count'], 'counts' => $counts, 'taken_at' => $row['taken_at']];
}

/** Builds per-position results (votes, percentages, leader) from a tally or snapshot. */
function build_results(array $tally): array
{
    $results = [];
    foreach (ballot_structure() as $positionId => $entry) {
        $counts = $tally['counts'][$positionId] ?? [];
        $unopposed = is_unopposed($entry) && UNOPPOSED_MODE === 'yes_no';
        $rows = [];
        $total = 0;
        foreach ($entry['candidates'] as $c) {
            $choices = $counts[(int) $c['id']] ?? [];
            $c['votes'] = (int) ($choices['select'] ?? 0) + (int) ($choices['yes'] ?? 0);
            $c['no'] = (int) ($choices['no'] ?? 0);
            $total += $c['votes'] + $c['no'];
            $rows[] = $c;
        }
        usort($rows, fn ($a, $b) => $b['votes'] <=> $a['votes'] ?: strcmp($a['name'], $b['name']));
        $top = $rows[0]['votes'] ?? 0;
        $leaders = count(array_filter($rows, fn ($c) => $c['votes'] === $top));
        foreach ($rows as &$c) {
            $c['percent'] = $total ? round($c['votes'] / $total * 100, 1) : 0.0;
            $c['no_percent'] = $total ? round($c['no'] / $total * 100, 1) : 0.0;
            if ($unopposed) {
                $c['status'] = $c['votes'] > $c['no'] ? 'winner' : ($c['votes'] === $c['no'] && $total > 0 ? 'tie' : 'runner');
            } else {
                $c['status'] = ($top > 0 && $c['votes'] === $top) ? ($leaders > 1 ? 'tie' : 'winner') : 'runner';
            }
        }
        unset($c);
        $results[$positionId] = ['position' => $entry['position']['name'], 'unopposed' => $unopposed, 'total' => $total, 'candidates' => $rows];
    }
    return $results;
}

/** Whether counts may be shown to this viewer right now. */
function counts_visible_to(?array $voter): bool
{
    $s = state();
    if (!$s['counts_visible'] || !in_array($s['phase'], ['VOTING', 'CLOSED'], true)) {
        return false;
    }
    return COUNTS_VISIBILITY === 'public' || ($voter && voter_has_voted((int) $voter['id']));
}

function format_count(int $votes, float $percent): string
{
    return number_format($votes) . ' (' . rtrim(rtrim(number_format($percent, 1), '0'), '.') . '%)';
}

function turnout(): array
{
    $registered = (int) db()->query('SELECT COUNT(*) FROM voters')->fetchColumn();
    $stmt = db()->prepare('SELECT COUNT(*) FROM vote_receipts WHERE election_id = ?');
    $stmt->execute([election_id()]);
    $voted = (int) $stmt->fetchColumn();
    return [
        'eligible' => (int) db()->query('SELECT COUNT(*) FROM roll')->fetchColumn(),
        'registered' => $registered,
        'voted' => $voted,
        'percent' => $registered ? round($voted / $registered * 100, 1) : 0.0,
    ];
}

function candidate_photo(array $c): ?string
{
    $path = $c['image_path'] ?? '';
    return ($path && is_file(dirname(__DIR__) . '/' . $path)) ? $path : null;
}
