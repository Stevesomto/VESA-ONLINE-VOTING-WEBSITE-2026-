<?php
require __DIR__ . '/includes/bootstrap.php';

$admin = require_permission('setup');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    $return = post('return') === 'admin.php' ? 'admin.php' : 'admin_settings.php';
    $actor = admin_actor($admin);
    $s = state();

    if (in_array($action, ['reset_votes', 'wipe_all'], true)) {
        require_permission('request');
        if (!admin_password_ok($admin, (string) ($_POST['confirm_password'] ?? ''))) {
            flash('error', 'Wrong password. Nothing was requested.');
        } else {
            [$ok, $msg] = approval_submit($admin, $action, post('reason'));
            flash($ok ? 'success' : 'error', $msg);
        }
        redirect('admin_settings.php');
    }

    require_permission('setup');

    if ($action === 'toggle_counts') {
        $new = $s['counts_visible'] ? 0 : 1;
        db()->prepare('UPDATE election_state SET counts_visible = ?, updated_at = ? WHERE id = 1')->execute([$new, now_sql()]);
        audit($actor, 'counts_visibility', $new ? 'shown to voters' : 'hidden from voters');
        flash('success', $new ? 'Vote counts are now visible to voters.' : 'Vote counts are now hidden from voters.');
        redirect($return);
    }

    if ($action === 'send_reminder') {
        [$ok, $msg] = send_vote_reminder($admin);
        flash($ok ? 'success' : 'error', $msg);
        redirect($return);
    }

    if ($action === 'announcement') {
        $text = post('clear') === '1' ? '' : mb_substr(trim(post('announcement')), 0, 400);
        $tone = in_array(post('tone'), ['info', 'warn', 'success'], true) ? post('tone') : 'info';
        db()->prepare('UPDATE election_state SET announcement = ?, announcement_tone = ?, updated_at = ? WHERE id = 1')->execute([$text, $tone, now_sql()]);
        audit($actor, $text === '' ? 'announcement_removed' : 'announcement_posted', $text);
        flash('success', $text === '' ? 'Announcement removed from voter pages.' : 'Announcement is now showing at the top of every voter page.');
        redirect('admin_settings.php');
    }

    if ($action === 'schedule') {
        $regStart = local_input_to_utc(post('reg_start'));
        $regEnd = local_input_to_utc(post('reg_end'));
        $voteStart = local_input_to_utc(post('voting_start'));
        $voteEnd = local_input_to_utc(post('voting_end'));
        $phase = $s['phase'];

        // Fields that already passed their phase keep their stored value.
        if (phase_index($phase) >= phase_index('REGISTRATION')) {
            $regStart = $s['reg_start'];
        }
        if (phase_index($phase) >= phase_index('FREEZE')) {
            $regEnd = $s['reg_end'];
        }
        if (phase_index($phase) >= phase_index('VOTING')) {
            $voteStart = $s['voting_start'];
        }
        if ($phase === 'CLOSED') {
            $voteEnd = $s['voting_end'];
        }

        $error = match (true) {
            !$regStart || !$regEnd => 'Set both registration times.',
            utc_ts($regEnd) <= utc_ts($regStart) => 'Registration must end after it starts.',
            ($voteStart xor $voteEnd) => 'Set both voting times, or leave both empty for now.',
            $voteStart && utc_ts($voteStart) < utc_ts($regEnd) => 'Voting must start after registration closes (the FREEZE phase sits in between).',
            $voteStart && utc_ts($voteEnd) <= utc_ts($voteStart) => 'Voting must end after it starts.',
            $phase === 'VOTING' && utc_ts($voteEnd) <= time() => 'While voting is open the closing time must be in the future. Use "Close voting now" to end it.',
            default => null,
        };
        if ($error) {
            flash('error', $error);
            redirect('admin_settings.php');
        }
        db()->prepare('UPDATE election_state SET reg_start = ?, reg_end = ?, voting_start = ?, voting_end = ?, updated_at = ? WHERE id = 1')
            ->execute([$regStart, $regEnd, $voteStart, $voteEnd, now_sql()]);
        audit($actor, 'schedule_saved', "registration $regStart → $regEnd UTC; voting " . ($voteStart ?: '-') . ' → ' . ($voteEnd ?: '-') . ' UTC');
        $gap = $voteStart ? (utc_ts($voteStart) - utc_ts($regEnd)) / 3600 : null;
        flash('success', 'Schedule saved. Phases change automatically at these times.' . ($gap !== null && $gap < FREEZE_MIN_HOURS ? ' Warning: the freeze before voting is under ' . FREEZE_MIN_HOURS . ' hours, which leaves little time for disputes.' : ''));
        redirect('admin_settings.php');
    }

    if ($action === 'advance') {
        if (!admin_password_ok($admin, (string) ($_POST['confirm_password'] ?? ''))) {
            flash('error', 'Wrong password. The phase was not changed.');
            redirect('admin_settings.php');
        }
        $next = PHASES[phase_index($s['phase']) + 1] ?? null;
        $now = now_sql();
        $sql = match ($next) {
            'REGISTRATION' => ['UPDATE election_state SET phase = ?, reg_start = ?, reg_end = COALESCE(reg_end, ?), updated_at = ? WHERE id = 1 AND phase = ?', [$next, $now, gmdate('Y-m-d H:i:s', time() + 86400), $now, $s['phase']]],
            'FREEZE' => ['UPDATE election_state SET phase = ?, reg_end = ?, updated_at = ? WHERE id = 1 AND phase = ?', [$next, $now, $now, $s['phase']]],
            'VOTING' => $s['voting_end'] && utc_ts($s['voting_end']) > time()
                ? ['UPDATE election_state SET phase = ?, voting_start = ?, voting_paused = 0, updated_at = ? WHERE id = 1 AND phase = ?', [$next, $now, $now, $s['phase']]]
                : null,
            'CLOSED' => ['UPDATE election_state SET phase = ?, voting_end = ?, updated_at = ? WHERE id = 1 AND phase = ?', [$next, $now, $now, $s['phase']]],
            default => null,
        };
        if ($next === 'VOTING' && !ballot_structure()) {
            $sql = null;
            flash('error', 'Add candidates before opening voting.');
        } elseif (!$sql) {
            flash('error', $next === 'VOTING' ? 'Set a future voting end time first.' : 'The election cannot move further.');
        } else {
            db()->prepare($sql[0])->execute($sql[1]);
            audit($actor, 'phase_changed', "{$s['phase']} → $next (manual)");
            state(true);
            flash('success', "The election is now in the $next phase.");
        }
        redirect('admin_settings.php');
    }

    if ($action === 'go_back') {
        $target = post('target');
        $from = $s['phase'];
        if (!admin_password_ok($admin, (string) ($_POST['confirm_password'] ?? ''))) {
            flash('error', 'Wrong password. The phase was not changed.');
        } elseif (votes_this_round() > 0) {
            flash('error', 'Votes have already been cast, so the election cannot go back. After closing, use Reset votes instead.');
        } elseif (!in_array($target, PHASES, true) || phase_index($target) >= phase_index($from)) {
            flash('error', 'Choose an earlier phase.');
        } else {
            // Clear the dates from the target phase onwards, otherwise the clock would move it forward again at once.
            $clear = match ($target) {
                'SETUP' => 'reg_start = NULL, reg_end = NULL, voting_start = NULL, voting_end = NULL',
                'REGISTRATION' => 'reg_start = COALESCE(reg_start, ?), reg_end = NULL, voting_start = NULL, voting_end = NULL',
                'FREEZE' => 'voting_start = NULL, voting_end = NULL',
                'VOTING' => 'voting_end = NULL',
            };
            $params = $target === 'REGISTRATION' ? [now_sql()] : [];
            db()->prepare("UPDATE election_state SET phase = ?, $clear, voting_paused = 0, certified_at = NULL, certified_sha256 = NULL, certified_file = NULL, updated_at = ? WHERE id = 1 AND phase = ?")
                ->execute(array_merge([$target], $params, [now_sql(), $from]));
            audit($actor, 'phase_changed', "$from → $target (moved back by admin; no votes cast)");
            flash('success', "The election is back in the $target phase. Set the new dates under Schedule.");
        }
        redirect('admin_settings.php');
    }

    if ($action === 'pause') {
        if ($s['phase'] !== 'VOTING') {
            flash('error', 'Voting is not open.');
        } else {
            $new = $s['voting_paused'] ? 0 : 1;
            db()->prepare('UPDATE election_state SET voting_paused = ?, updated_at = ? WHERE id = 1')->execute([$new, now_sql()]);
            audit($actor, $new ? 'voting_paused' : 'voting_resumed');
            flash('success', $new ? 'Voting paused. Nobody can submit a ballot until you resume it.' : 'Voting resumed.');
        }
        redirect('admin_settings.php');
    }

    redirect('admin_settings.php');
}

$s = state();
$canSetup = admin_can($admin, 'setup');
$canOfficial = admin_can($admin, 'request');
$dis = $canSetup ? '' : 'disabled';
$next = PHASES[phase_index($s['phase']) + 1] ?? null;
$roundVotes = votes_this_round();
$homeNotice = election_notice();
$phaseHelp = [
    'SETUP' => 'Upload the roll and add candidates.',
    'REGISTRATION' => 'Students claim their roll entry with a verified email. Voting is disabled.',
    'FREEZE' => 'Roll, candidates and positions are locked. The verification list is public. Handle disputes now.',
    'VOTING' => 'Registered voters vote once. Counts follow the visibility toggle.',
    'CLOSED' => 'No new votes. The admin certifies and publishes the final results.',
];

admin_start('Election Control', 'settings');
?>
<section class="panel" data-reveal="up">
    <div class="panel-head"><div><h2><?= icon('settings') ?>Election Phases</h2><p>Until the first vote is cast you can move back to any earlier phase. Once votes exist, phases only move forward. Every change is recorded in the audit log.</p></div><?= admin_state_pill() ?></div>
    <ol class="phase-track">
        <?php foreach (PHASES as $i => $p): $cls = $i < phase_index($s['phase']) ? 'is-done' : ($p === $s['phase'] ? 'is-current' : ''); ?>
            <li class="<?= $cls ?>"><b><?= $i + 1 ?></b><strong><?= e(ucfirst(strtolower($p))) ?></strong><span><?= e($phaseHelp[$p]) ?></span></li>
        <?php endforeach; ?>
    </ol>
    <?php if ($next && $canSetup): ?>
        <form method="POST" class="advance-form" data-loading data-danger
              data-confirm="Move to <?= e($next) ?> now?|You can move back only while no vote has been cast<?= $next === 'FREEZE' ? '. The roll and candidates will be locked and registration closes immediately' : '' ?><?= $next === 'VOTING' ? '. The ballot opens to all registered voters immediately' : '' ?><?= $next === 'CLOSED' ? '. No more votes will be accepted' : '' ?>.">
            <?= csrf_field() ?><input type="hidden" name="action" value="advance">
            <input type="password" name="confirm_password" placeholder="Your password" required autocomplete="current-password">
            <button type="submit" class="btn btn-primary"><?= icon('arrow-right') ?><?= $next === 'CLOSED' ? 'Close voting now' : 'Start ' . e(ucfirst(strtolower($next))) . ' now' ?></button>
        </form>
        <p class="hint">Phases also change automatically at the scheduled times below.</p>
    <?php endif; ?>

    <?php if ($canSetup && $s['phase'] !== 'SETUP'): ?>
        <?php if ($roundVotes === 0): ?>
            <div class="go-back">
                <h4><?= icon('arrow-left') ?>Go back to an earlier phase</h4>
                <p>No votes have been cast yet, so you can undo phase changes (for example after a test run or a wrong date). Dates from that phase onwards are cleared so you can set new ones.</p>
                <form method="POST" class="advance-form" data-loading data-confirm="Go back?|The election moves back and the later dates are cleared. Set new dates under Schedule.">
                    <?= csrf_field() ?><input type="hidden" name="action" value="go_back">
                    <select name="target" required>
                        <?php foreach (array_slice(PHASES, 0, phase_index($s['phase'])) as $p): ?>
                            <option value="<?= e($p) ?>"><?= e(ucfirst(strtolower($p))) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="password" name="confirm_password" placeholder="Your password" required autocomplete="current-password">
                    <button type="submit" class="btn btn-ghost"><?= icon('refresh') ?>Go back</button>
                </form>
            </div>
        <?php else: ?>
            <p class="hint"><?= icon('lock') ?> <?= $roundVotes ?> vote<?= $roundVotes === 1 ? ' has' : 's have' ?> been cast, so the election can no longer go back. After closing, use <strong>Reset votes</strong> to start a new round.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<div class="grid-2 grid-2--even">
    <div class="stack">
        <section class="panel" data-reveal="up">
            <div class="panel-head"><div><h2><?= icon('calendar') ?>Schedule</h2><p>Times are <?= e(DISPLAY_TIMEZONE) ?> and stored in UTC. Leave at least <?= FREEZE_MIN_HOURS ?> hours of FREEZE between registration and voting for disputes.</p></div></div>
            <form method="POST" class="form-grid" data-loading>
                <?= csrf_field() ?><input type="hidden" name="action" value="schedule">
                <div class="form-grid form-grid--2">
                    <div class="field"><label for="reg_start">Registration opens</label><input id="reg_start" type="datetime-local" name="reg_start" value="<?= e(utc_to_local_input($s['reg_start'])) ?>" <?= $dis ?> <?= phase_index($s['phase']) >= 1 ? 'disabled' : '' ?>></div>
                    <div class="field"><label for="reg_end">Registration closes</label><input id="reg_end" type="datetime-local" name="reg_end" value="<?= e(utc_to_local_input($s['reg_end'])) ?>" <?= $dis ?> <?= phase_index($s['phase']) >= 2 ? 'disabled' : '' ?>></div>
                    <div class="field"><label for="voting_start">Voting opens</label><input id="voting_start" type="datetime-local" name="voting_start" value="<?= e(utc_to_local_input($s['voting_start'])) ?>" <?= $dis ?> <?= phase_index($s['phase']) >= 3 ? 'disabled' : '' ?>></div>
                    <div class="field"><label for="voting_end">Voting closes</label><input id="voting_end" type="datetime-local" name="voting_end" value="<?= e(utc_to_local_input($s['voting_end'])) ?>" <?= $dis ?> <?= phase_index($s['phase']) >= 4 ? 'disabled' : '' ?>></div>
                </div>
                <button type="submit" class="btn btn-primary btn-block" <?= $dis ?>><?= icon('check') ?>Save Schedule</button>
            </form>
        </section>

        <section class="panel" data-reveal="up">
            <div class="panel-head"><h2><?= icon('pause') ?>Emergency Pause</h2></div>
            <p class="hint">Pausing stops new ballots during VOTING without changing the phase. Already-cast votes are never affected.</p>
            <form method="POST" data-loading <?= $s['voting_paused'] ? '' : 'data-confirm="Pause voting?|Voters will see a paused screen until you resume."' ?>>
                <?= csrf_field() ?><input type="hidden" name="action" value="pause">
                <button type="submit" class="btn btn-block <?= $s['voting_paused'] ? 'btn-primary' : 'btn-ghost' ?>" <?= $canSetup && $s['phase'] === 'VOTING' ? '' : 'disabled' ?>><?= icon($s['voting_paused'] ? 'play' : 'pause') ?><?= $s['voting_paused'] ? 'Resume voting' : 'Pause voting' ?></button>
            </form>
        </section>
    </div>

    <div class="stack">
        <section class="panel" data-reveal="right">
            <div class="panel-head"><div><h2><?= icon('home') ?>Home Page Notice</h2><p>Shown automatically on the voter home page and changes with the phase: registration open, voting has started, voting closes in under <?= CLOSING_SOON_MINUTES ?> minutes, voting closed. Students only receive emails for their one-time codes.</p></div></div>
            <?php if ($homeNotice): ?>
                <p class="hint">Showing now:</p>
                <?= alert_box($homeNotice['tone'] === 'success' ? 'success' : $homeNotice['tone'], e($homeNotice['text'])) ?>
            <?php else: ?>
                <p class="hint">Nothing is showing now (no dates set yet).</p>
            <?php endif; ?>
        </section>

        <section class="panel" data-reveal="right">
            <div class="panel-head"><div><h2><?= icon('info') ?>Announcement Banner</h2><p>Shown at the top of every voter page, e.g. "Voting has been extended by 1 hour."</p></div>
                <?= trim($s['announcement']) !== '' ? '<span class="badge badge--green">Showing</span>' : '<span class="badge">Off</span>' ?></div>
            <form method="POST" class="form-grid" data-loading>
                <?= csrf_field() ?><input type="hidden" name="action" value="announcement">
                <textarea name="announcement" maxlength="400" placeholder="Type the message students should see (max 400 characters)"><?= e($s['announcement']) ?></textarea>
                <select name="tone">
                    <option value="info" <?= $s['announcement_tone'] === 'info' ? 'selected' : '' ?>>Blue · information</option>
                    <option value="warn" <?= $s['announcement_tone'] === 'warn' ? 'selected' : '' ?>>Gold · important notice</option>
                    <option value="success" <?= $s['announcement_tone'] === 'success' ? 'selected' : '' ?>>Green · good news</option>
                </select>
                <div class="form-grid form-grid--2">
                    <button type="submit" class="btn btn-primary"><?= icon('check') ?>Publish</button>
                    <button type="submit" name="clear" value="1" class="btn btn-ghost" <?= trim($s['announcement']) === '' ? 'disabled' : '' ?>><?= icon('x') ?>Remove</button>
                </div>
            </form>
        </section>

        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('chart') ?>Vote Count Visibility</h2></div>
            <p class="hint">Also on the dashboard. Counts show as <b><?= e(format_count(123, 45.6)) ?></b>, refresh every <?= COUNTS_SNAPSHOT_SECONDS ?> s and stay hidden below <?= COUNTS_MIN_BALLOTS ?> ballots.</p>
            <form method="POST" data-loading>
                <?= csrf_field() ?><input type="hidden" name="action" value="toggle_counts">
                <button type="submit" class="switch <?= $s['counts_visible'] ? 'is-on' : '' ?>" <?= $dis ?>>
                    <span class="switch-track"><span class="switch-thumb"></span></span>
                    <span class="switch-label"><?= $s['counts_visible'] ? 'ON · voters can see counts' : 'OFF · counts hidden' ?></span>
                </button>
            </form>
        </section>

        <section class="panel panel--danger" data-reveal="right">
            <div class="panel-head"><h2><?= icon('alert') ?>Reset Election Data</h2></div>
            <p class="hint">These take effect <strong>immediately</strong> after you enter your password, and are permanently recorded in the audit log.</p>
            <div class="stack">
                <div class="danger-zone">
                    <h4>Reset votes (new round)</h4>
                    <p>Only after voting is CLOSED, e.g. after a test run. Starts a new round so every voter can vote again. Old ballots are archived, never deleted.</p>
                    <form method="POST" class="form-grid" data-confirm="Reset votes now?|A new round starts immediately and every voter can vote again. Old ballots are archived." data-danger>
                        <?= csrf_field() ?><input type="hidden" name="action" value="reset_votes">
                        <input name="reason" placeholder="Reason (required)" required minlength="10" maxlength="500" <?= $canOfficial ? '' : 'disabled' ?>>
                        <input type="password" name="confirm_password" placeholder="Your password" required autocomplete="current-password" <?= $canOfficial ? '' : 'disabled' ?>>
                        <button class="btn btn-danger btn-block" type="submit" <?= $canOfficial && $s['phase'] === 'CLOSED' ? '' : 'disabled' ?>><?= icon('refresh') ?>Reset Votes</button>
                    </form>
                </div>
                <div class="danger-zone">
                    <h4>Wipe everything for a new election</h4>
                    <p>Not possible while voting is open. Deletes ballots, voters, the roll, candidates and photos. Admin accounts and the audit log are kept.</p>
                    <form method="POST" class="form-grid" data-confirm="Wipe everything now?|Ballots, voters, the roll and candidates are deleted immediately. This cannot be undone." data-danger>
                        <?= csrf_field() ?><input type="hidden" name="action" value="wipe_all">
                        <input name="reason" placeholder="Reason (required)" required minlength="10" maxlength="500" <?= $canOfficial ? '' : 'disabled' ?>>
                        <input type="password" name="confirm_password" placeholder="Your password" required autocomplete="current-password" <?= $canOfficial ? '' : 'disabled' ?>>
                        <button class="btn btn-danger btn-block" type="submit" <?= $canOfficial && $s['phase'] !== 'VOTING' ? '' : 'disabled' ?>><?= icon('trash') ?>Wipe Everything</button>
                    </form>
                </div>
            </div>
        </section>
    </div>
</div>
<?php admin_end(); ?>
