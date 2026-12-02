<?php
declare(strict_types=1);

/* --- Voters ---------------------------------------------------------------- */

function voter_login(array $voter, string $method = 'password + email code'): void
{
    session_regenerate_id(true);
    unset($_SESSION['otp'], $_SESSION['ballot_preview']);
    $_SESSION['voter'] = ['id' => (int) $voter['id'], 'v' => (int) $voter['session_version'], 'start' => time(), 'last' => time()];
    db()->prepare('UPDATE voters SET last_login_at = ? WHERE id = ?')->execute([now_sql(), $voter['id']]);
    audit('voter:' . $voter['matric_no'], 'login', $method);
}

function current_voter(): ?array
{
    static $voter = false;
    if ($voter !== false) {
        return $voter;
    }
    $voter = null;
    $s = $_SESSION['voter'] ?? null;
    if (!$s) {
        return null;
    }
    if (time() - $s['last'] > VOTER_SESSION_IDLE_MINUTES * 60 || time() - $s['start'] > VOTER_SESSION_ABSOLUTE_MINUTES * 60) {
        unset($_SESSION['voter'], $_SESSION['ballot_preview']);
        flash('info', 'For your security you were logged out. Please log in again.');
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM voters WHERE id = ?');
    $stmt->execute([$s['id']]);
    $row = $stmt->fetch();
    if (!$row || (int) $row['session_version'] !== $s['v'] || $row['is_suspended']) {
        unset($_SESSION['voter'], $_SESSION['ballot_preview']);
        if ($row && $row['is_suspended']) {
            flash('error', ACCOUNT_SUSPENDED_ERROR);
        }
        return null;
    }
    $_SESSION['voter']['last'] = time();
    return $voter = $row;
}

function require_voter(): array
{
    $voter = current_voter();
    if (!$voter) {
        if (!take_flashes_peek()) {
            flash('info', 'Please log in to continue.');
        }
        redirect('index.php');
    }
    return $voter;
}

function take_flashes_peek(): bool
{
    return !empty($_SESSION['flash']);
}

function logout_everything(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
    }
    session_destroy();
    session_start();
    session_regenerate_id(true);
}

/* --- Admins and officials ---------------------------------------------------- */

const ROLE_LABELS = [
    'admin' => 'Admin',
    'electoral_chair' => 'Electoral Chair',
    'election_official' => 'Election Official',
    'observer' => 'Observer',
];

/*
 * setup       – roll, candidates, schedule, phases, counts toggle, voters, suspensions
 * request     – start protected actions (disputes, certification, reset, wipe)
 * team        – create and manage committee accounts
 * countersign – confirm a request still waiting from before approvals became instant
 * view        – dashboard, registered voters, results, candidates, audit log
 */
const ROLE_PERMISSIONS = [
    'admin' => ['setup', 'request', 'countersign', 'team', 'view'],
    'electoral_chair' => ['view'],
    'election_official' => ['view'],
    'observer' => ['view'],
];

function admin_can(array $admin, string $permission): bool
{
    return in_array($permission, ROLE_PERMISSIONS[$admin['role']] ?? [], true);
}

/* "Dr Okeke (HOD)" style label used across the console. */
function admin_label(array $admin): string
{
    return $admin['username'] . (($admin['title'] ?? '') !== '' ? ' (' . $admin['title'] . ')' : '');
}

/* Admin accounts always need the email code; view-only accounts follow their switch. */
function admin_needs_otp(array $admin): bool
{
    return $admin['role'] === 'admin' || (int) $admin['otp_required'] === 1;
}

function admin_login(array $admin): void
{
    session_regenerate_id(true);
    unset($_SESSION['otp']);
    $_SESSION['admin'] = ['id' => (int) $admin['id'], 'v' => (int) $admin['session_version'], 'start' => time(), 'last' => time()];
    db()->prepare('UPDATE admins SET last_login_at = ? WHERE id = ?')->execute([now_sql(), $admin['id']]);
    audit('admin:' . $admin['username'], 'admin_login', ROLE_LABELS[$admin['role']] . (admin_needs_otp($admin) ? ', with email code' : ', password only (email code switched off by admin)'));
}

function current_admin(): ?array
{
    static $admin = false;
    if ($admin !== false) {
        return $admin;
    }
    $admin = null;
    $s = $_SESSION['admin'] ?? null;
    if (!$s) {
        return null;
    }
    if (time() - $s['last'] > ADMIN_SESSION_IDLE_MINUTES * 60 || time() - $s['start'] > ADMIN_SESSION_ABSOLUTE_MINUTES * 60) {
        unset($_SESSION['admin']);
        flash('info', 'For security you were logged out of the admin console. Please sign in again.');
        return null;
    }
    $stmt = db()->prepare('SELECT id, username, email, role, title, otp_required, session_version FROM admins WHERE id = ?');
    $stmt->execute([$s['id']]);
    $row = $stmt->fetch();
    if (!$row || (int) $row['session_version'] !== $s['v']) {
        unset($_SESSION['admin']);
        return null;
    }
    $_SESSION['admin']['last'] = time();
    return $admin = $row;
}

function require_admin(): array
{
    $admin = current_admin();
    if (!$admin) {
        redirect('admin.php');
    }
    return $admin;
}

function require_permission(string $permission): array
{
    $admin = require_admin();
    if (!admin_can($admin, $permission)) {
        audit(admin_actor($admin), 'permission_denied', $permission . ' on ' . basename($_SERVER['SCRIPT_NAME'] ?? ''));
        fatal_page('Not allowed', 'Your role (' . ROLE_LABELS[$admin['role']] . ') cannot do this.', 403);
    }
    return $admin;
}

function admin_actor(array $admin): string
{
    return 'admin:' . $admin['username'];
}

/* Re-check the admin password before sensitive actions. */
function admin_password_ok(array $admin, string $password): bool
{
    $stmt = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $stmt->execute([$admin['id']]);
    return password_verify($password, (string) $stmt->fetchColumn());
}
