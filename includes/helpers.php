<?php
declare(strict_types=1);

/**
 * Database connections. 'app' is the normal least-privilege account, 'audit' is a
 * second app connection so audit rows are committed independently of any open
 * transaction, 'report' is read-only, 'admin' is only used for two-official wipes.
 */
function db(string $role = 'app'): PDO
{
    static $pool = [];
    if (isset($pool[$role])) {
        return $pool[$role];
    }
    [$user, $pass] = match ($role) {
        'report' => [DB_REPORT_USER, DB_REPORT_PASS],
        'admin' => [DB_ADMIN_USER, DB_ADMIN_PASS],
        default => [DB_USER, DB_PASS],
    };
    if ($role === 'admin' && $user === '') {
        throw new RuntimeException('DB_ADMIN_USER is not configured.');
    }
    try {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $pdo->exec("SET time_zone = '+00:00'");
    } catch (PDOException $e) {
        error_log('Database connection failed (' . $role . '): ' . $e->getMessage());
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Database connection failed: ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }
        $detail = APP_ENV === 'development'
            ? 'Could not connect to database "' . DB_NAME . '": ' . $e->getMessage()
            : 'The voting system is temporarily unavailable. Please try again in a few minutes.';
        fatal_page('Service unavailable', $detail, 503);
    }
    return $pool[$role] = $pdo;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

/* --- Time: stored as UTC, shown in DISPLAY_TIMEZONE ------------------------ */

function now_sql(): string
{
    return gmdate('Y-m-d H:i:s');
}

function utc_ts(?string $sql): ?int
{
    return $sql ? (new DateTimeImmutable($sql, new DateTimeZone('UTC')))->getTimestamp() : null;
}

function fmt_dt(?string $sql, string $format = 'D, j M Y · g:i A'): string
{
    if (!$sql) {
        return 'Not set';
    }
    return (new DateTimeImmutable($sql, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(DISPLAY_TIMEZONE))->format($format);
}

function local_now(string $format = 'j M Y \a\t g:i A'): string
{
    return (new DateTimeImmutable('now', new DateTimeZone(DISPLAY_TIMEZONE)))->format($format);
}

function iso_dt(?string $sql): string
{
    return $sql ? (new DateTimeImmutable($sql, new DateTimeZone('UTC')))->format(DATE_ATOM) : '';
}

/* <input type="datetime-local"> values are typed in local time. */
function local_input_to_utc(string $value): ?string
{
    $tz = new DateTimeZone(DISPLAY_TIMEZONE);
    $dt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value, $tz) ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $value, $tz);
    return $dt ? $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null;
}

function utc_to_local_input(?string $sql): string
{
    return $sql ? fmt_dt($sql, 'Y-m-d\TH:i') : '';
}

/* --- Flash messages ------------------------------------------------------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

/* --- Request helpers ------------------------------------------------------ */

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? (PHP_SAPI === 'cli' ? 'cli' : '0.0.0.0')), 0, 45);
}

function user_agent(): string
{
    return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function post(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/* --- Validation ----------------------------------------------------------- */

function normalize_matric(string $matric): string
{
    return strtoupper(preg_replace('/\s+/', '', $matric));
}

function valid_matric(string $matric): bool
{
    return (bool) preg_match(MATRIC_PATTERN, $matric);
}

function normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function email_problem(string $email): ?string
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        return 'Enter a valid email address.';
    }
    $domain = substr(strrchr($email, '@'), 1);
    if (ALLOWED_EMAIL_DOMAINS && !in_array($domain, ALLOWED_EMAIL_DOMAINS, true)) {
        return 'Use an email address ending in ' . allowed_domains_text() . '.';
    }
    if (BLOCK_DISPOSABLE_EMAIL && is_disposable_domain($domain)) {
        return 'Temporary or disposable email addresses are not allowed. Use your personal email.';
    }
    return null;
}

/** "@unn.edu.ng, @gmail.com or @yahoo.com" */
function allowed_domains_text(): string
{
    $list = array_map(fn (string $d): string => '@' . $d, ALLOWED_EMAIL_DOMAINS);
    $last = array_pop($list);
    return $list ? implode(', ', $list) . ' or ' . $last : (string) $last;
}

function is_disposable_domain(string $domain): bool
{
    static $list = null;
    $list ??= array_flip(require __DIR__ . '/disposable_domains.php');
    $parts = explode('.', strtolower($domain));
    while (count($parts) >= 2) {
        if (isset($list[implode('.', $parts)])) {
            return true;
        }
        array_shift($parts);
    }
    return false;
}

function password_problem(string $password): ?string
{
    if (strlen($password) < 10) {
        return 'Password must be at least 10 characters long.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must contain both letters and numbers.';
    }
    if (strlen($password) > 128) {
        return 'Password must be 128 characters or fewer.';
    }
    return null;
}

function hash_password(string $password): string
{
    return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

function password_algo(): string|int|null
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

function name_tokens(string $name): array
{
    $clean = preg_replace("/['’`]/u", '', $name);
    $clean = strtolower(preg_replace('/[^a-z\s]/i', ' ', $clean));
    $tokens = array_filter(preg_split('/\s+/', $clean), fn ($t) => strlen($t) >= 2);
    return array_values(array_unique($tokens));
}

/*
 * The surname (the first name on the class list) must match, plus at least one
 * other name from the list (first or middle). Order and letter case do not matter.
 */
function names_match(string $entered, string $official): bool
{
    $typed = name_tokens($entered);
    $listed = name_tokens($official);
    if (!$typed || !$listed || !in_array($listed[0], $typed, true)) {
        return false;
    }
    $others = array_slice($listed, 1);
    return !$others || array_intersect($others, $typed);
}

/* s***n@gmail.com — never reveal the full address. */
function mask_email(string $email): string
{
    [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $first = substr($user, 0, 1);
    $last = strlen($user) > 1 ? substr($user, -1) : '';
    return $first . '***' . $last . '@' . $domain;
}

function initials(string $name): string
{
    $parts = name_tokens($name);
    $first = $parts[0][0] ?? '?';
    $second = isset($parts[1]) ? $parts[1][0] : '';
    return strtoupper($first . $second);
}

/* --- Hash-chained audit log ------------------------------------------------ */

function audit_hash(string $prev, string $action, string $actor, string $at, string $details, string $ip): string
{
    return hash('sha256', json_encode([$prev, $action, $actor, $at, $details, $ip], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * Appends an entry to the audit chain on its own connection, so the row is kept
 * even if the caller's transaction rolls back. Never pass codes, passwords or
 * vote choices in $details.
 */
function audit(string $actor, string $action, string $details = ''): void
{
    $pdo = db('audit');
    $pdo->query("SELECT GET_LOCK('vesa_audit_chain', 10)");
    try {
        $prev = $pdo->query('SELECT hash FROM audit_log ORDER BY id DESC LIMIT 1')->fetchColumn() ?: str_repeat('0', 64);
        $at = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $ip = client_ip();
        $actor = substr($actor, 0, 100);
        $hash = audit_hash($prev, $action, $actor, $at, $details, $ip);
        $pdo->prepare('INSERT INTO audit_log (created_at, actor, action, details, ip_address, prev_hash, hash) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$at, $actor, $action, $details, $ip, $prev, $hash]);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('vesa_audit_chain')");
    }

    $line = json_encode(['at' => $at, 'actor' => $actor, 'action' => $action, 'details' => $details, 'ip' => $ip, 'hash' => $hash]);
    if (AUDIT_MIRROR_FILE !== '') {
        @file_put_contents(AUDIT_MIRROR_FILE, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
    if (AUDIT_SYSLOG) {
        openlog('vesa_vote', LOG_PID, LOG_USER);
        syslog(LOG_NOTICE, $line);
        closelog();
    }
}

/* --- Misc ---------------------------------------------------------------- */

/* Web path of the site folder, e.g. "/vesa_voting" (empty when installed at the domain root). */
function base_path(): string
{
    $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    return rtrim($dir, '/.');
}

/* Absolute link to a public page, safe to use from inside the secret admin folder. */
function public_url(string $page): string
{
    return base_path() . '/' . ltrim($page, '/');
}

function asset(string $path): string
{
    $file = dirname(__DIR__) . '/assets/' . $path;
    $version = is_file($file) ? (string) filemtime($file) : '1';
    return base_path() . '/assets/' . $path . '?v=' . $version;
}

function is_admin_script(): bool
{
    return (bool) preg_match('/^(admin(_[a-z]+)?|setup|print_winnings)\.php$/', basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
}

/* Looks exactly like Apache's own 404, so the admin console's existence isn't revealed. */
function not_found(): never
{
    http_response_code(404);
    header('Content-Type: text/html; charset=iso-8859-1');
    echo "<!DOCTYPE HTML PUBLIC \"-//IETF//DTD HTML 2.0//EN\">\n<html><head>\n<title>404 Not Found</title>\n</head><body>\n<h1>Not Found</h1>\n<p>The requested URL was not found on this server.</p>\n</body></html>\n";
    exit;
}

function fatal_page(string $title, string $message, int $status = 500): never
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $title . ': ' . $message . PHP_EOL);
        exit(1);
    }
    http_response_code($status);
    if (function_exists('page_start') && !headers_sent()) {
        page_start($title, ['nav' => false]);
        echo '<section class="state-screen" data-reveal><div class="state-icon state-icon--danger">' . icon('alert') . '</div>'
            . '<h1>' . e($title) . '</h1><p>' . e($message) . '</p>'
            . '<a class="btn btn-ghost" href="' . e(public_url('index.php')) . '">' . icon('arrow-left') . ' Back to Home</a></section>';
        page_end();
    } else {
        echo '<h1>' . e($title) . '</h1><p>' . e($message) . '</p>';
    }
    exit;
}
