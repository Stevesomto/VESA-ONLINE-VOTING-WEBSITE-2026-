<?php
require __DIR__ . '/includes/bootstrap.php';

if ((int) db()->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0) {
    redirect('setup.php');
}

/* --- Login: password, then an email code --- */
if (!current_admin()) {
    $error = '';
    $username = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $username = strtolower(post('user'));
        $password = (string) ($_POST['pass'] ?? '');
        if ($wait = login_lock_seconds('admin_login', $username)) {
            $error = 'Too many failed attempts. Admin login is locked for ' . wait_text($wait) . '.';
        } elseif (security_count_ip('admin_login', 15) >= RATE_IP_ADMIN_FAIL_15MIN) {
            $error = 'Too many failed attempts from this network. Please wait 15 minutes.';
    } else {
            $stmt = db()->prepare('SELECT * FROM admins WHERE username = ?');
            $stmt->execute([$username]);
            $admin = $stmt->fetch();
            if ($admin && password_verify($password, $admin['password_hash'])) {
                security_clear('admin_login', $username);
                if (password_needs_rehash($admin['password_hash'], password_algo())) {
                    db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([hash_password($password), $admin['id']]);
                }
                if (!admin_needs_otp($admin)) {
                    // View-only committee member whose email code the admin switched off.
                    admin_login($admin);
                    redirect('admin.php');
                }
                if ($blocked = otp_send_blocked($admin['email'])) {
                    $error = $blocked;
                } elseif (otp_start('admin_login', $admin['email'], $admin['username'], ['admin_id' => (int) $admin['id']])) {
                    redirect('admin_verify.php');
                } else {
                    $error = 'Could not send the sign-in code email. Check the mail settings in the .env file.';
                }
            } else {
                if (!$admin) {
                    equalize_login_timing($password);
                }
                security_event('admin_login', $username);
                audit('admin:' . $username, 'admin_login_failed');
                $error = 'Incorrect Username or Password';
            }
        }
    }

    page_start('Admin Login', ['nav' => false]);
    ?>
    <div class="admin-login" data-reveal="zoom">
        <div class="admin-login-card">
            <a class="brand" href="<?= e(public_url('index.php')) ?>"><?= brand_mark() ?><span class="brand-text"><strong><?= e(ORG_SHORT) ?></strong> Admin<small>2026</small></span></a>
            <div class="auth-panel-head" data-intro>
                <h2>VESA Admin</h2>
                <p>For the electoral committee only. Every sign-in is recorded in the audit log.</p>
            </div>
            <?= $error ? alert_box('error', e($error)) : '' ?>
            <form method="POST" class="form-grid" data-loading>
                <?= csrf_field() ?>
                <div class="field" data-intro>
                    <label for="user">Username</label>
                    <div class="field-wrap"><span class="field-icon"><?= icon('user') ?></span>
                        <input id="user" name="user" value="<?= e($username) ?>" placeholder="Username" required maxlength="50" autocomplete="username"></div>
                </div>
                <div class="field" data-intro>
                    <label for="f_pass">Password</label>
                    <?= password_input('pass', 'Password', 'current-password') ?>
                </div>
                <button type="submit" class="btn btn-primary btn-lg btn-block" data-intro><?= icon('lock') ?>Login to Dashboard</button>
        </form>
            <a href="<?= e(public_url('index.php')) ?>" class="auth-links"><?= icon('arrow-left') ?> Back to Voter Login</a>
        </div>
    </div>
<?php
    page_end();
        exit;
    }

/* --- Dashboard --- */
$admin = current_admin();
$s = state();
$t = turnout();
$canSetup = admin_can($admin, 'setup');

$sharedDevices = db()->prepare('SELECT device_hash, COUNT(*) AS users, MAX(ip_address) AS ip FROM vote_receipts WHERE election_id = ? GROUP BY device_hash HAVING users > 1 ORDER BY users DESC LIMIT 20');
$sharedDevices->execute([election_id()]);
$sharedDevices = $sharedDevices->fetchAll();
$sharedNetworks = db()->prepare('SELECT ip_address, user_agent, COUNT(*) AS users FROM vote_receipts WHERE election_id = ? GROUP BY ip_address, user_agent HAVING users > 2 ORDER BY users DESC LIMIT 20');
$sharedNetworks->execute([election_id()]);
$sharedNetworks = $sharedNetworks->fetchAll();
$suspended = (int) db()->query('SELECT COUNT(*) FROM voters WHERE is_suspended = 1')->fetchColumn();
$stmt = db()->prepare("SELECT COUNT(*) FROM security_events WHERE scope IN ('voter_login','admin_login','otp_fail') AND created_at > ?");
$stmt->execute([gmdate('Y-m-d H:i:s', time() - 86400)]);
$failures24h = (int) $stmt->fetchColumn();
$pendingApprovals = (int) db()->query("SELECT COUNT(*) FROM approval_requests WHERE status = 'pending'")->fetchColumn();
$recent = db()->query('SELECT * FROM audit_log ORDER BY id DESC LIMIT 8')->fetchAll();
$suspiciousRegs = suspicious_registrations(db(), election_id());
$flagged = $canSetup ? flagged_registrations(db()) : [];
$flaggedWhy = array_count_values(array_column($flagged, 'why'));
$bulkSuspended = $canSetup ? bulk_suspended_voters(db()) : [];
$chain = verify_audit_chain(db('report'));
$recon = reconcile_votes(db('report'), election_id());
$showReminder = $canSetup && in_array($s['phase'], ['VOTING', 'CLOSED'], true);
$reminderSent = $showReminder ? reminder_sent_entry() : null;
$reminderPending = $showReminder ? reminder_pending_count() : 0;

admin_start('Dashboard', 'dashboard');
?>
<section class="panel panel--highlight" data-reveal="up">
    <div class="counts-toggle">
        <div>
            <h2><?= icon('chart') ?>Show vote counts to voters</h2>
            <p>When ON, voters see every contestant's votes as <b>number (percentage)</b>, e.g. <b><?= e(format_count(123, 45.6)) ?></b>, refreshed every <?= COUNTS_SNAPSHOT_SECONDS ?> seconds once at least <?= COUNTS_MIN_BALLOTS ?> ballots exist.
                <?= COUNTS_VISIBILITY === 'public' ? 'Visible to everyone, including students who have not voted yet.' : 'Visible only to voters who have already voted.' ?></p>
        </div>
        <?php if ($canSetup): ?>
            <form method="POST" action="admin_settings.php" data-loading
                  <?= $s['counts_visible'] ? 'data-confirm="Hide vote counts?|Voters will no longer see the counts."' : 'data-confirm="Show vote counts?|Voters will be able to see live counts and percentages."' ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_counts">
                <input type="hidden" name="return" value="admin.php">
                <button type="submit" class="switch <?= $s['counts_visible'] ? 'is-on' : '' ?>" aria-pressed="<?= $s['counts_visible'] ? 'true' : 'false' ?>">
                    <span class="switch-track"><span class="switch-thumb"></span></span>
                    <span class="switch-label"><?= $s['counts_visible'] ? 'ON · voters can see counts' : 'OFF · counts hidden' ?></span>
                </button>
            </form>
        <?php else: ?>
            <span class="badge <?= $s['counts_visible'] ? 'badge--green' : '' ?>"><?= $s['counts_visible'] ? 'Voters can see counts' : 'Counts hidden from voters' ?></span>
    <?php endif; ?>
    </div>
</section>

<div class="stats-grid" data-reveal-stagger>
    <div class="stat-card" data-reveal="up"><?= icon('list') ?><h3>Students on Roll</h3><p data-count="<?= $t['eligible'] ?>">0</p><small>Approved class list</small></div>
    <div class="stat-card stat-card--blue" data-reveal="up"><?= icon('users') ?><h3>Registered Voters</h3><p data-count="<?= $t['registered'] ?>">0</p><small>Email verified accounts</small></div>
    <div class="stat-card stat-card--gold" data-reveal="up"><?= icon('vote') ?><h3>Votes Cast</h3><p data-count="<?= $t['voted'] ?>">0</p><small><?= $t['percent'] ?>% turnout</small></div>
    <div class="stat-card stat-card--red" data-reveal="up"><?= icon('clock') ?><h3>Yet to Vote</h3><p data-count="<?= max(0, $t['registered'] - $t['voted']) ?>">0</p><small><?= $suspended ?> suspended account<?= $suspended === 1 ? '' : 's' ?></small></div>
                    </div>

<?php if ($showReminder): ?>
<section class="panel" data-reveal="up">
    <div class="counts-toggle">
        <div>
            <h2><?= icon('mail') ?>Reminder Email: Voting Closes Soon</h2>
            <?php if ($reminderSent): ?>
                <p><span class="badge badge--green">Sent</span> <?= e(fmt_dt(substr($reminderSent['created_at'], 0, 19), 'j M, g:i A')) ?> by <?= e(substr($reminderSent['actor'], 6)) ?> · <?= e(preg_replace('/^round \d+: /', '', $reminderSent['details'])) ?>. It can only be sent once per election.</p>
            <?php elseif (!voting_open()): ?>
                <p>Available only while voting is open. The reminder was not sent for this election.</p>
            <?php else: ?>
                <p><b><?= $reminderPending ?></b> registered student<?= $reminderPending === 1 ? ' has' : 's have' ?> not voted yet. One email goes to each of them (up to <?= REMINDER_MAX_EMAILS ?>, earliest registered first, because the free email plan allows 300 a day).
                    Best time: about <b>1 hour before voting closes</b><?= $s['voting_end'] ? ' (' . e(fmt_dt(gmdate('Y-m-d H:i:s', utc_ts($s['voting_end']) - 3600), 'g:i A')) . ')' : '' ?>. It can only be sent <b>once</b>.</p>
            <?php endif; ?>
        </div>
        <?php if (!$reminderSent && voting_open()): ?>
            <form method="POST" action="admin_settings.php" data-loading
                  data-confirm="Send the reminder now?|<?= min($reminderPending, REMINDER_MAX_EMAILS) ?> students who registered but have not voted will get one email. This can only be done once.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="send_reminder">
                <input type="hidden" name="return" value="admin.php">
                <button type="submit" class="btn btn-primary" <?= $reminderPending ? '' : 'disabled' ?>><?= icon('mail') ?>Send reminder now</button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<div class="grid-2">
    <div class="stack">
        <section class="panel" data-reveal="up">
            <div class="panel-head">
                <div><h2><?= icon('chart') ?>Live Standings (Sorted by Hierarchy)</h2><p>The same snapshot voters see, straight from the ballots table.</p></div>
                <a class="btn btn-ghost btn-sm" href="print_winnings.php" target="_blank"><?= icon('printer') ?>Official Winnings PDF</a>
            </div>
            <?php if (!ballot_structure()): ?>
                <div class="empty"><?= icon('users') ?><p>No candidates yet. <a href="admin_candidates.php">Add candidates</a>.</p></div>
            <?php elseif (phase_index($s['phase']) < phase_index('VOTING')): ?>
                <div class="empty"><?= icon('clock') ?><p>Counts appear here once voting starts.</p></div>
            <?php else: ?>
                <?php render_results(false); ?>
            <?php endif; ?>
        </section>

        <section class="panel panel--danger" data-reveal="up">
            <div class="panel-head">
                <div><h2><?= icon('fingerprint') ?>Security: Suspicious Device Activity</h2><p><?= $suspended ?> suspended · <?= $failures24h ?> failed logins or wrong codes in the last 24 hours</p></div>
                <a class="btn btn-ghost btn-sm" href="admin_voters.php?f=suspended">Review suspended</a>
            </div>
            <?php if (!$sharedDevices && !$sharedNetworks): ?>
                <div class="empty"><?= icon('shield') ?><p>No fraudulent attempts detected.</p></div>
            <?php else: ?>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Signal</th><th>Device / Network</th><th>Accounts</th></tr></thead>
                    <tbody>
                    <?php foreach ($sharedDevices as $row): ?>
                        <tr><td><span class="badge badge--red">Same device</span></td><td class="mono"><?= e(substr($row['device_hash'], 0, 16)) ?>… · <?= e($row['ip']) ?></td><td class="num"><?= $row['users'] ?></td></tr>
                    <?php endforeach; ?>
                    <?php foreach ($sharedNetworks as $row): ?>
                        <tr><td><span class="badge badge--amber">Same network + browser</span></td><td class="mono"><?= e($row['ip_address']) ?> · <?= e(mb_strimwidth((string) $row['user_agent'], 0, 60, '…')) ?></td><td class="num"><?= $row['users'] ?></td></tr>
                            <?php endforeach; ?>
                    </tbody>
                </table></div>
                <p class="hint">"Same network + browser" can be innocent on campus Wi-Fi.</p>
            <?php endif; ?>
        </section>

        <section class="panel" data-reveal="up">
            <div class="panel-head">
                <div><h2><?= icon('alert') ?>Suspicious Registrations</h2><p>Several accounts registered on one device, or from one network within 30 minutes of each other. Check these students before voting opens.</p></div>
            </div>
            <?php if ($flagged): ?>
                <?php $badEmailCount = count(array_filter($flagged, fn (array $r): bool => (bool) $r['bad_email'])); ?>
                <form method="POST" action="admin_voters.php" class="form-grid" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="suspend_flagged">
                    <?= alert_box('error', '<strong>' . count($flagged) . ' active account' . (count($flagged) === 1 ? '' : 's') . ' flagged:</strong> '
                        . (int) (($flaggedWhy['device'] ?? 0) + ($flaggedWhy['device + email'] ?? 0)) . ' share a phone with another account, '
                        . (int) (($flaggedWhy['email'] ?? 0) + ($flaggedWhy['device + email'] ?? 0)) . ' use an email outside ' . e(ALLOWED_EMAIL_DOMAINS ? allowed_domains_text() : 'the allowed list') . '.') ?>
                    <div class="field">
                        <label for="flag_reason">Reason (saved in the audit log)</label>
                        <input id="flag_reason" name="reason" required minlength="5" maxlength="200" value="Registered on a shared phone or with a non-allowed email address">
                    </div>
                    <?php if ($badEmailCount): ?>
                        <button type="submit" name="scope" value="email" class="btn btn-danger"
                                data-confirm="Suspend <?= $badEmailCount ?> accounts?|Only accounts with an email outside <?= e(allowed_domains_text()) ?>. You can reverse them together with Unsuspend all bulk-suspended."><?= icon('ban') ?>Suspend <?= $badEmailCount ?> with non-allowed emails only</button>
                    <?php endif; ?>
                    <button type="submit" name="scope" value="all" class="btn btn-ghost"
                            data-confirm="Suspend all <?= count($flagged) ?> flagged accounts?|This includes accounts that only share a phone. You can reverse them together with Unsuspend all bulk-suspended."><?= icon('ban') ?>Suspend all <?= count($flagged) ?> flagged accounts</button>
                </form>
            <?php endif; ?>
            <?php if ($bulkSuspended): ?>
                <form method="POST" action="admin_voters.php" class="form-grid" data-loading style="margin-top:14px">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="unsuspend_bulk">
                    <?= alert_box('info', '<strong>' . count($bulkSuspended) . ' bulk-suspended account' . (count($bulkSuspended) === 1 ? '' : 's') . ' can be reversed in one click.</strong> Accounts you unsuspended or suspended one by one are not included.') ?>
                    <div class="field">
                        <label for="unsuspend_reason">Reason (saved in the audit log)</label>
                        <input id="unsuspend_reason" name="reason" required minlength="5" maxlength="200" value="Bulk suspension reversed">
                    </div>
                    <button type="submit" class="btn btn-primary"
                            data-confirm="Unsuspend all <?= count($bulkSuspended) ?> bulk-suspended accounts?|They will be able to log in and vote again."><?= icon('check') ?>Unsuspend all <?= count($bulkSuspended) ?> bulk-suspended accounts</button>
                </form>
            <?php endif; ?>
            <?php if (!$suspiciousRegs): ?>
                <div class="empty"><?= icon('shield') ?><p>No suspicious registration patterns found.</p></div>
            <?php else: ?>
                <div class="reg-groups">
                <?php foreach ($suspiciousRegs as $g):
                    $first = reset($g['voters']);
                    $last = end($g['voters']); ?>
                    <div class="reg-group">
                        <div class="reg-group-head">
                            <?php if ($g['type'] === 'device'): ?>
                                <span class="badge badge--red">Same device</span>
                            <?php else: ?>
                                <span class="badge badge--amber">Same network<?= $g['same_browser'] ? ' + browser' : '' ?></span>
                            <?php endif; ?>
                            <strong><?= count($g['voters']) ?> accounts</strong>
                            <span class="muted"><?= e(fmt_dt($first['created_at'], 'j M, g:i A')) ?><?= $first !== $last ? ' – ' . e(fmt_dt($last['created_at'], 'g:i A')) : '' ?></span>
                            <span class="mono muted"><?= e((string) $first['reg_ip']) ?></span>
                        </div>
                        <ul class="reg-group-list">
                            <?php foreach ($g['voters'] as $v): ?>
                                <li>
                                    <a href="admin_voters.php?q=<?= urlencode($v['matric_no']) ?>"><strong><?= e($v['full_name']) ?></strong></a>
                                    <span class="mono"><?= e($v['matric_no']) ?></span>
                                    <span class="muted"><?= e(mask_email($v['email'])) ?> · <?= e(fmt_dt($v['created_at'], 'g:i A')) ?></span>
                                    <?= $v['has_voted'] ? '<span class="badge badge--green">Voted</span>' : '' ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
                </div>
                <p class="hint">Friends registering together on hostel Wi-Fi or the same mobile network is common and innocent. Ask the students to confirm in person with their ID cards. If a registration is fake, use <a href="admin_approvals.php">Disputes &amp; Approvals → Release registration</a> before voting opens.</p>
            <?php endif; ?>
        </section>
    </div>

    <div class="stack">
        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('shield') ?>Integrity Checks</h2></div>
            <div class="check-list">
                <div class="check-item <?= $chain['ok'] ? 'is-ok' : 'is-bad' ?>"><?= icon($chain['ok'] ? 'check' : 'alert') ?><div><strong>Audit chain</strong><span><?= e($chain['message']) ?></span></div></div>
                <div class="check-item <?= $recon['ok'] ? 'is-ok' : 'is-bad' ?>"><?= icon($recon['ok'] ? 'check' : 'alert') ?><div><strong>Vote reconciliation</strong>
                    <span><?= $recon['ok'] ? e("{$recon['receipts']} receipts = {$recon['complete_sets']} complete ballots. Snapshot {$recon['snapshot']}.") : e(implode(' ', $recon['issues'])) ?></span></div></div>
                <div class="check-item <?= $pendingApprovals ? 'is-warn' : 'is-ok' ?>"><?= icon($pendingApprovals ? 'clock' : 'check') ?><div><strong>Pending confirmations</strong><span><?= $pendingApprovals ? $pendingApprovals . ' older request(s) still waiting. <a href="admin_approvals.php">Confirm or reject</a>' : 'Nothing waiting.' ?></span></div></div>
            </div>
        </section>

        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('calendar') ?>Election Timeline</h2><a class="btn btn-ghost btn-sm" href="admin_settings.php">Manage</a></div>
            <dl class="kv">
                <dt>Phase</dt><dd><?= admin_state_pill() ?></dd>
                <dt>Registration</dt><dd><?= e(fmt_dt($s['reg_start'])) ?> → <?= e(fmt_dt($s['reg_end'])) ?></dd>
                <dt>Voting</dt><dd><?= e(fmt_dt($s['voting_start'])) ?> → <?= e(fmt_dt($s['voting_end'])) ?></dd>
                <dt>Counts</dt><dd><?= $s['counts_visible'] ? '<span class="badge badge--green">Visible</span>' : '<span class="badge">Hidden</span>' ?></dd>
                <dt>Certified</dt><dd><?= $s['certified_at'] ? '<span class="badge badge--green">' . e(fmt_dt($s['certified_at'])) . '</span>' : '<span class="badge">Not yet</span>' ?></dd>
            </dl>
        </section>

        <section class="panel" data-reveal="right">
            <div class="panel-head"><h2><?= icon('file') ?>Recent Activity</h2><a class="btn btn-ghost btn-sm" href="admin_audit.php">Audit log</a></div>
            <?php if (!$recent): ?>
                <div class="empty"><p>No activity yet.</p></div>
            <?php else: ?>
                <ul class="activity">
                    <?php foreach ($recent as $a): ?>
                        <li><strong><?= e(str_replace('_', ' ', $a['action'])) ?></strong><span><?= e($a['actor']) ?> · <?= e(fmt_dt(substr($a['created_at'], 0, 19), 'j M, g:i A')) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php admin_end(); ?>
