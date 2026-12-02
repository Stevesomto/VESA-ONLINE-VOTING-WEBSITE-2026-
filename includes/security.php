<?php
declare(strict_types=1);

function send_security_headers(): void
{
    header_remove('X-Powered-By');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function start_secure_session(): void
{
    session_name(is_https() ? '__Host-VESA' : 'VESA_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . csrf_token() . '">';
}

function csrf_verify_request(): void
{
    $sent = $_POST['_token'] ?? '';
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        fatal_page('Page expired', 'Your session expired or the form was tampered with. Go back, refresh the page and try again.', 403);
    }
}

/* --- Rate limiting --------------------------------------------------------- */

function security_event(string $scope, string $identifier): void
{
    $stmt = db()->prepare('INSERT INTO security_events (scope, identifier, ip_address, created_at) VALUES (?, ?, ?, ?)');
    $stmt->execute([$scope, substr($identifier, 0, 190), client_ip(), now_sql()]);

    if (random_int(1, 50) === 1) {
        db()->prepare('DELETE FROM security_events WHERE created_at < ?')->execute([gmdate('Y-m-d H:i:s', time() - 3 * 86400)]);
    }
}

function security_clear(string $scope, string $identifier): void
{
    db()->prepare('DELETE FROM security_events WHERE scope = ? AND identifier = ?')->execute([$scope, $identifier]);
}

function security_count(string $scope, string $identifier, int $minutes): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM security_events WHERE scope = ? AND identifier = ? AND created_at > ?');
    $stmt->execute([$scope, $identifier, gmdate('Y-m-d H:i:s', time() - $minutes * 60)]);
    return (int) $stmt->fetchColumn();
}

function security_count_ip(string $scope, int $minutes): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM security_events WHERE scope = ? AND ip_address = ? AND created_at > ?');
    $stmt->execute([$scope, client_ip(), gmdate('Y-m-d H:i:s', time() - $minutes * 60)]);
    return (int) $stmt->fetchColumn();
}

/*
 * True when the identifier (matric, email, username) or the IP has hit its limit.
 * IP limits are generous because a whole campus network can share one address.
 */
function rate_limited(string $scope, string $identifier, int $maxPerIdentifier, int $maxPerIp, int $minutes): bool
{
    return security_count($scope, $identifier, $minutes) >= $maxPerIdentifier
        || security_count_ip($scope, $minutes) >= $maxPerIp;
}

/**
 * Seconds an account must wait after repeated failed logins. After LOGIN_MAX_FAILURES
 * failures the wait doubles with each further failure: 1, 2, 4, 8 … minutes (max 24 h).
 */
function login_lock_seconds(string $scope, string $identifier): int
{
    $stmt = db()->prepare('SELECT COUNT(*) AS n, MAX(created_at) AS last FROM security_events WHERE scope = ? AND identifier = ? AND created_at > ?');
    $stmt->execute([$scope, $identifier, gmdate('Y-m-d H:i:s', time() - 86400)]);
    $row = $stmt->fetch();
    $failures = (int) $row['n'];
    if ($failures < LOGIN_MAX_FAILURES) {
        return 0;
    }
    $wait = min(86400, 60 * (2 ** ($failures - LOGIN_MAX_FAILURES)));
    return max(0, utc_ts($row['last']) + $wait - time());
}

function wait_text(int $seconds): string
{
    $minutes = (int) ceil($seconds / 60);
    return $minutes >= 60 ? ceil($minutes / 60) . ' hour' . ($minutes >= 120 ? 's' : '') : $minutes . ' minute' . ($minutes === 1 ? '' : 's');
}

/* Spend the same time as a real password check so unknown accounts can't be detected by timing. */
function equalize_login_timing(string $password): void
{
    static $dummy = null;
    $dummy ??= password_hash('not-a-real-account', password_algo());
    password_verify($password, $dummy);
}

/* --- Device fingerprint ------------------------------------------------------ */

/* A random id stored in a long-lived cookie on the voter's browser. */
function device_hash(): string
{
    $id = $_COOKIE['VESA_DEVICE'] ?? '';
    if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/', $id)) {
        $id = bin2hex(random_bytes(32));
        setcookie('VESA_DEVICE', $id, [
            'expires' => time() + 60 * 60 * 24 * 365,
            'path' => '/',
            'secure' => is_https(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        $_COOKIE['VESA_DEVICE'] = $id;
    }
    return hash('sha256', $id);
}

/** True when this browser has already registered REG_MAX_PER_DEVICE accounts. */
function device_registration_limit_reached(): bool
{
    if (REG_MAX_PER_DEVICE <= 0) {
        return false;
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM voters WHERE reg_device_hash = ?');
    $stmt->execute([device_hash()]);
    return (int) $stmt->fetchColumn() >= REG_MAX_PER_DEVICE;
}

const DEVICE_LIMIT_ERROR = 'An account has already been registered on this phone. Each student must register on their own phone. If this is a mistake, contact the electoral committee.';
