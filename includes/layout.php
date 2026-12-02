<?php
declare(strict_types=1);

const LOGO_PATH = 'img/vesa-logo.jpg';

function brand_mark(): string
{
    return '<img class="brand-mark" src="' . e(asset(LOGO_PATH)) . '" alt="VESA logo" width="48" height="48">';
}

function page_start(string $title, array $o = []): void
{
    $o += ['nav' => true, 'active' => '', 'body' => '', 'notice' => false];
    $voter = $o['nav'] ? current_voter() : null;
    $links = [
        'login' => ['index.php', 'Login', 'user'],
        'register' => ['register.php', 'Register', 'plus'],
        'results' => ['view_results.php', 'Results', 'chart'],
    ];
    if ($o['nav'] && phase_index(phase()) >= phase_index('FREEZE')) {
        $links['verify'] = ['verification.php', 'Verification List', 'list'];
    }
    if ($voter) {
        unset($links['login'], $links['register']);
        $links = ['ballot' => ['vote.php', 'My Ballot', 'vote']] + $links;
    }
    $links['help'] = ['help.php', 'How to Vote', 'info'];
    $announcement = $o['nav'] ? state() : null;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#064e3b">
    <meta name="robots" content="noindex">
    <title><?= e($title) ?> · <?= e(ORG_SHORT) ?> E-Voting 2026</title>
    <link rel="icon" type="image/jpeg" href="<?= e(asset(LOGO_PATH)) ?>">
    <link rel="apple-touch-icon" href="<?= e(asset(LOGO_PATH)) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script src="<?= e(asset('js/boot.js')) ?>"></script>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="<?= e($o['body']) ?>" data-server-time="<?= time() * 1000 ?>">
<div class="preloader" aria-hidden="true"><div><?= brand_mark() ?><p><?= e(ORG_SHORT) ?> E-Voting</p></div></div>
<div class="scroll-progress" aria-hidden="true"><span></span></div>
<div class="bg-orbs" aria-hidden="true"><span></span><span></span><span></span></div>

<?php if ($o['nav']): ?>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="<?= $voter ? 'vote.php' : 'index.php' ?>">
            <?= brand_mark() ?>
            <span class="brand-text"><strong><?= e(ORG_SHORT) ?></strong> E-Voting<small>2026</small></span>
        </a>
        <button class="nav-toggle" type="button" aria-label="Open menu" aria-expanded="false" data-nav-toggle><?= icon('menu') ?></button>
        <nav class="nav" data-nav>
            <?php foreach ($links as $key => [$href, $label, $ico]): ?>
                <a href="<?= $href ?>" class="<?= $o['active'] === $key ? 'is-active' : '' ?>"><?= icon($ico) ?><?= e($label) ?></a>
            <?php endforeach; ?>
            <?php if ($voter): ?>
                <form method="POST" action="logout.php" class="nav-logout">
                    <?= csrf_field() ?>
                    <button type="submit"><?= icon('logout') ?>Logout</button>
                </form>
            <?php endif; ?>
        </nav>
    </div>
</header>
<?php if ($announcement && trim($announcement['announcement']) !== ''): ?>
<div class="announcement announcement--<?= e($announcement['announcement_tone']) ?>" role="status">
    <div class="announcement-inner"><?= icon($announcement['announcement_tone'] === 'warn' ? 'alert' : ($announcement['announcement_tone'] === 'success' ? 'check' : 'info')) ?><p><?= nl2br(e($announcement['announcement'])) ?></p></div>
</div>
<?php endif; ?>
<?php if (!empty($o['notice']) && ($notice = election_notice())): ?>
<div class="announcement announcement--<?= e($notice['tone']) ?> announcement--auto" role="status">
    <div class="announcement-inner"><?= icon($notice['tone'] === 'warn' ? 'clock' : ($notice['tone'] === 'success' ? 'vote' : 'info')) ?><p><?= e($notice['text']) ?></p></div>
</div>
<?php endif; ?>
<?php endif; ?>

<main class="page">
<?php render_flashes(); ?>
    <?php
}

function page_end(): void
{
    ?>
</main>
<footer class="site-footer" data-reveal>
    <p>This online voting system was built for the <?= e(ORG_NAME) ?> (<?= e(ORG_SHORT) ?>), University of Nigeria, Nsukka, and developed by <a href="https://stephen-somtochukwu.vercel.app/" target="_blank" rel="noopener">Stephen Somtochukwu</a>.</p>
    <p class="footer-links"><a href="<?= e(public_url('help.php')) ?>">How to Vote</a> · <a href="<?= e(public_url('privacy.php')) ?>">Privacy Notice</a></p>
</footer>
<div class="modal" data-modal hidden>
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="modal-title">
        <div class="modal-icon"><?= icon('alert') ?></div>
        <h3 id="modal-title" data-modal-title>Are you sure?</h3>
        <p data-modal-text></p>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-cancel>Cancel</button>
            <button type="button" class="btn btn-primary" data-modal-ok>Yes, continue</button>
        </div>
    </div>
</div>
</body>
</html>
    <?php
}

function render_flashes(): void
{
    $flashes = take_flashes();
    if (!$flashes) {
        return;
    }
    $icons = ['success' => 'check', 'error' => 'alert', 'info' => 'info'];
    echo '<div class="toasts" aria-live="polite">';
    foreach ($flashes as $f) {
        $type = isset($icons[$f['type']]) ? $f['type'] : 'info';
        echo '<div class="toast toast--' . $type . '" data-toast>' . icon($icons[$type])
            . '<span>' . e($f['message']) . '</span>'
            . '<button type="button" class="toast-close" aria-label="Dismiss" data-toast-close>' . icon('x') . '</button></div>';
    }
    echo '</div>';
}

function alert_box(string $type, string $message): string
{
    $icons = ['success' => 'check', 'error' => 'alert', 'info' => 'info', 'warn' => 'alert'];
    return '<div class="alert alert--' . e($type) . '" role="alert">' . icon($icons[$type] ?? 'info') . '<div>' . $message . '</div></div>';
}

function countdown(?string $at, string $onDone = '', bool $light = false): string
{
    if (!$at) {
        return '';
    }
    $units = ['d' => 'Days', 'h' => 'Hours', 'm' => 'Mins', 's' => 'Secs'];
    $html = '<div class="countdown' . ($light ? ' countdown--light' : '') . '" data-countdown="' . e(iso_dt($at)) . '" data-done="' . e($onDone) . '">';
    foreach ($units as $key => $label) {
        $html .= '<div class="countdown-unit"><b data-unit="' . $key . '">00</b><span>' . $label . '</span></div>';
    }
    return $html . '</div>';
}

function election_status_card(): string
{
    $m = election_milestone();
    $html = '<div class="status-card status-card--' . e($m['tone']) . '" data-reveal="up">'
        . '<span class="status-pill"><i></i>' . e($m['label']) . '</span>'
        . '<p>' . e($m['caption']) . '</p>';
    if ($m['at']) {
        $html .= countdown($m['at'], 'reload') . '<small>' . e(fmt_dt($m['at'])) . '</small>';
    }
    return $html . '</div>';
}

function candidate_avatar(array $c): string
{
    $photo = candidate_photo($c);
    return '<div class="candidate-photo">'
        . ($photo ? '<img src="' . e($photo) . '" alt="Photo of ' . e($c['name']) . '" loading="lazy">' : '')
        . '<span class="candidate-initials" aria-hidden="true">' . e(initials($c['name'])) . '</span></div>';
}

/**
 * Live counts from the snapshot: each candidate as "123 (45.6%)", the position total,
 * Yes/No for unopposed candidates, and turnout shown separately. Polls the feed when live.
 */
function render_results(bool $live, string $winnerLabel = 'Leading'): void
{
    $snap = results_snapshot();
    $t = turnout();
    $below = $snap['ballots'] < COUNTS_MIN_BALLOTS;
    ?>
    <div data-live-results="<?= $live ? 'results_feed.php' : '' ?>" data-interval="<?= COUNTS_SNAPSHOT_SECONDS * 1000 ?>" data-below="<?= $below ? '1' : '0' ?>" data-taken="<?= e($snap['taken_at']) ?>">
        <div class="stat-row" data-reveal-stagger>
            <div class="stat" data-reveal="up"><span>Registered voters</span><b data-stat="registered"><?= number_format($t['registered']) ?></b></div>
            <div class="stat" data-reveal="up"><span>Voted</span><b data-stat="voted"><?= number_format($t['voted']) ?></b></div>
            <div class="stat" data-reveal="up"><span>Turnout</span><b data-stat="percent"><?= $t['percent'] ?>%</b></div>
            <div class="stat" data-reveal="up"><span>Counts updated</span><b class="stat-time" data-stat="time"><?= e(fmt_dt($snap['taken_at'], 'g:i A')) ?></b></div>
        </div>
        <p class="hint text-center">Counts come straight from the ballot box and refresh every <?= COUNTS_SNAPSHOT_SECONDS ?> seconds. Turnout is shown separately.</p>

        <?php if ($below): ?>
            <section class="state-screen state-screen--inline" data-reveal="up">
                <div class="state-icon state-icon--info"><?= icon('lock') ?></div>
                <h2>Counts appear after <?= COUNTS_MIN_BALLOTS ?> ballots</h2>
                <p>To protect ballot secrecy, no counts are shown until at least <?= COUNTS_MIN_BALLOTS ?> ballots have been cast.</p>
            </section>
        <?php else: ?>
            <?php foreach (build_results($snap) as $pid => $r): ?>
                <section class="result-position" data-reveal="up" data-result-position="<?= (int) $pid ?>">
                    <div class="result-position-head">
                        <h3><?= e($r['position']) ?><?= $r['unopposed'] ? ' <span class="badge">Unopposed · Yes/No</span>' : '' ?></h3>
                        <span><b data-total><?= number_format($r['total']) ?></b> votes cast</span>
                    </div>
                    <div class="result-rows">
                        <?php foreach ($r['candidates'] as $c): ?>
                            <div class="result-row <?= $c['status'] === 'winner' ? 'result-row--winner' : '' ?>" data-candidate="<?= (int) $c['id'] ?>">
                                <?= candidate_avatar($c) ?>
                                <div>
                                    <div class="result-name"><?= e($c['name']) ?><span data-badge><?= result_badge($c['status'], $winnerLabel) ?></span></div>
                                    <?php if ($r['unopposed']): ?>
                                        <div class="yn-line"><span>Yes</span><div class="bar"><div class="bar-fill" data-kind="yes" data-value="<?= $c['percent'] ?>"></div></div><b data-label="yes"><?= format_count($c['votes'], $c['percent']) ?></b></div>
                                        <div class="yn-line yn-line--no"><span>No</span><div class="bar"><div class="bar-fill bar-fill--no" data-kind="no" data-value="<?= $c['no_percent'] ?>"></div></div><b data-label="no"><?= format_count($c['no'], $c['no_percent']) ?></b></div>
                                    <?php else: ?>
                                        <div class="bar"><div class="bar-fill" data-kind="yes" data-value="<?= $c['percent'] ?>"></div></div>
                                    <?php endif; ?>
                                </div>
                                <div class="result-votes"><?php if (!$r['unopposed']): ?><span data-label="yes"><?= format_count($c['votes'], $c['percent']) ?></span><?php endif; ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php
}

function result_badge(string $status, string $winnerLabel): string
{
    return match ($status) {
        'winner' => '<span class="badge badge--winner">' . icon('award') . e($winnerLabel) . '</span>',
        'tie' => '<span class="badge badge--tie">Tie</span>',
        default => '',
    };
}

/* Gradient side panel used on login, registration and recovery pages. */
function auth_hero(string $eyebrow, string $heading, string $text): void
{
    ?>
    <aside class="auth-hero">
        <div class="auth-hero-inner">
            <img class="hero-logo" src="<?= e(asset(LOGO_PATH)) ?>" alt="VESA logo" width="88" height="88" data-intro>
            <span class="eyebrow" data-intro><?= icon('sparkles') ?><?= e($eyebrow) ?></span>
            <h1 data-intro><?= e($heading) ?></h1>
            <p class="lead" data-intro><?= e($text) ?></p>
            <?= election_status_card() ?>
            <ul class="trust-list" data-reveal-stagger>
                <li data-reveal="up"><?= icon('shield') ?><span><strong>One student, one vote.</strong> Every ballot is verified against the official VESA list.</span></li>
                <li data-reveal="up"><?= icon('lock') ?><span><strong>Secret ballot.</strong> Your choices are never linked to your name.</span></li>
                <li data-reveal="up"><?= icon('mail') ?><span><strong>Email verified.</strong> Codes go only to the email you own.</span></li>
            </ul>
        </div>
    </aside>
    <?php
}

function password_input(string $name, string $placeholder, string $autocomplete, bool $meter = false): string
{
    $id = 'f_' . $name;
    return '<div class="field-wrap field-wrap--action">'
        . '<span class="field-icon">' . icon('lock') . '</span>'
        . '<input type="password" id="' . $id . '" name="' . e($name) . '" placeholder="' . e($placeholder) . '" autocomplete="' . e($autocomplete) . '" required maxlength="72"' . ($meter ? ' data-strength' : '') . '>'
        . '<button type="button" class="field-action" aria-label="Show password" data-toggle-password="' . $id . '">' . icon('eye', 'when-hidden') . icon('eye-off', 'when-shown') . '</button>'
        . '</div>'
        . ($meter ? '<div class="strength" data-strength-for="' . $id . '"><span></span><small>Use 8+ characters with letters and numbers</small></div>' : '');
}

/* Shared six-box code form used by every email verification step. */
function otp_form(string $purpose, string $buttonLabel): void
{
    $wait = otp_resend_wait($purpose);
    ?>
    <form method="POST" class="otp-form" data-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="verify">
        <label class="sr-only" for="otp_code">6-digit code</label>
        <div class="otp-boxes" data-otp>
            <?php for ($i = 0; $i < 6; $i++): ?>
                <input type="text" inputmode="numeric" maxlength="1" pattern="\d" aria-label="Digit <?= $i + 1 ?>" autocomplete="<?= $i === 0 ? 'one-time-code' : 'off' ?>">
            <?php endfor; ?>
            <input type="hidden" name="code" id="otp_code">
        </div>
        <button type="submit" class="btn btn-primary btn-block btn-lg"><?= icon('shield') ?><?= e($buttonLabel) ?></button>
    </form>
    <form method="POST" class="resend-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resend">
        <span>Didn't get the code? Check your spam folder or</span>
        <button type="submit" class="link-btn" data-cooldown="<?= $wait ?>">send a new code</button>
    </form>
    <?php if (APP_ENV === 'development' && MAIL_DRIVER === 'log'): ?>
        <p class="dev-note"><?= icon('info') ?><span>Development mode: emails are saved in <code>storage/mail/</code> instead of being sent.</span></p>
    <?php endif;
}

/* --- Admin console layout ---------------------------------------------------- */

function admin_start(string $title, string $active): void
{
    $admin = require_admin();
    $pending = (int) db()->query("SELECT COUNT(*) FROM approval_requests WHERE status = 'pending'")->fetchColumn();
    $items = [
        'dashboard' => ['admin.php', 'Dashboard', 'home'],
        'settings' => ['admin_settings.php', 'Election Control', 'settings'],
        'students' => ['admin_students.php', 'Student Roll', 'list'],
        'candidates' => ['admin_candidates.php', 'Candidates', 'users'],
        'voters' => ['admin_voters.php', 'Registered Voters', 'user'],
        'approvals' => ['admin_approvals.php', 'Disputes & Approvals' . ($pending ? " ($pending)" : ''), 'shield'],
        'results' => ['admin_results.php', 'Results & Certification', 'award'],
        'team' => ['admin_team.php', admin_can($admin, 'team') ? 'Committee Team' : 'My Account', 'key'],
        'audit' => ['admin_audit.php', 'Audit Log', 'file'],
    ];
    if (!admin_can($admin, 'setup')) {
        unset($items['settings'], $items['students']);
    }
    if (!admin_can($admin, 'request') && !admin_can($admin, 'countersign')) {
        unset($items['approvals']);
    }
    if (admin_can($admin, 'countersign') && !admin_can($admin, 'request')) {
        $items['approvals'][1] = 'Confirm Requests' . ($pending ? " ($pending)" : '');
    }
    page_start($title, ['nav' => false, 'body' => 'admin-body']);
    ?>
    <div class="admin-shell">
        <aside class="admin-sidebar" data-sidebar>
            <a class="brand brand--light" href="admin.php"><?= brand_mark() ?><span class="brand-text"><strong><?= e(ORG_SHORT) ?></strong> Admin<small>2026</small></span></a>
            <nav class="admin-nav">
                <?php foreach ($items as $key => [$href, $label, $ico]): ?>
                    <a href="<?= $href ?>" class="<?= $active === $key ? 'is-active' : '' ?>"><?= icon($ico) ?><span><?= e($label) ?></span></a>
                <?php endforeach; ?>
                <a href="print_winnings.php" target="_blank"><?= icon('printer') ?><span>Print Official Winnings</span></a>
            </nav>
            <div class="admin-sidebar-foot">
                <div class="admin-user">
                    <span class="avatar"><?= e(initials($admin['username'] . ' ' . $admin['role'])) ?></span>
                    <div><strong><?= e($admin['username']) ?></strong><?php if ($admin['title'] !== ''): ?><small class="admin-title"><?= e($admin['title']) ?></small><?php endif; ?><span class="role-badge role-badge--<?= e($admin['role']) ?>"><?= e(ROLE_LABELS[$admin['role']]) ?></span></div>
                </div>
                <form method="POST" action="logout.php"><?= csrf_field() ?><input type="hidden" name="admin" value="1">
                    <button class="btn btn-ghost-light btn-block" type="submit"><?= icon('logout') ?>Logout System</button>
                </form>
            </div>
        </aside>
        <div class="admin-main">
            <header class="admin-topbar">
                <button class="nav-toggle nav-toggle--dark" type="button" aria-label="Open menu" data-sidebar-toggle><?= icon('menu') ?></button>
                <div>
                    <span class="eyebrow eyebrow--dark">VESA Admin Console</span>
                    <h1><?= e($title) ?></h1>
                </div>
                <?= admin_state_pill() ?>
            </header>
            <div class="admin-content">
    <?php
}

function admin_end(): void
{
    ?>
            </div>
        </div>
    </div>
    <?php
    page_end();
}

function admin_state_pill(): string
{
    $s = state();
    [$tone, $label] = match ($s['phase']) {
        'SETUP' => ['idle', 'Phase 1 · Setup'],
        'REGISTRATION' => ['soon', 'Phase 2 · Registration'],
        'FREEZE' => ['soon', 'Phase 3 · Freeze'],
        'VOTING' => $s['voting_paused'] ? ['warn', 'Phase 4 · Voting paused'] : ['live', 'Phase 4 · Voting live'],
        default => ['done', 'Phase 5 · Closed'],
    };
    return '<span class="status-pill status-pill--' . $tone . '"><i></i>' . e($label) . ($s['round'] > 1 ? ' · round ' . (int) $s['round'] : '') . '</span>';
}
