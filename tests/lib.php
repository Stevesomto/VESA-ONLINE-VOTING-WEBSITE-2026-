<?php
declare(strict_types=1);

/* Helpers for tests/acceptance.php and tests/load_worker.php (CLI only, local XAMPP). */

const BASE_URL = 'http://localhost/vesa_voting/';
const ROOT_DIR = __DIR__ . '/..';
const TEST_DB = 'vesa_vote_2026_test';
const OUT_DIR = __DIR__ . '/output';
const MAIL_DIR = OUT_DIR . '/mail';
const TEST_PASSWORD = 'Test-Pass-2026';
const MYSQL_BIN = 'C:/xampp/mysql/bin/mysql.exe';
const TEST_ADMIN_PATH = 'test-console-path';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** Stops when the site is already switched to another database (e.g. the demo), so it is not silently switched away. */
function refuse_if_site_switched(string $ownDb): void
{
    $file = ROOT_DIR . '/storage/testing.env';
    if (is_file($file) && !preg_match('/^DB_NAME=' . preg_quote($ownDb, '/') . '$/m', (string) file_get_contents($file))) {
        fwrite(STDERR, "The local site is currently switched to another database (storage/testing.env exists, probably the demo).\n"
            . "Stop it first with: php tests/demo.php --stop\n");
        exit(1);
    }
}

function test_pdo(): PDO
{
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=localhost;dbname=' . TEST_DB . ';charset=utf8mb4', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $stmt = test_pdo()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function scalar(string $sql, array $params = []): mixed
{
    return q($sql, $params)->fetchColumn();
}

final class Client
{
    public string $jar;
    public string $body = '';
    public int $status = 0;
    public ?string $location = null;
    public float $ms = 0;
    public ?string $csrf = null;
    public bool $admin = false;

    public function __construct(public string $name)
    {
        @mkdir(OUT_DIR . '/jars', 0777, true);
        $this->jar = OUT_DIR . '/jars/' . preg_replace('/\W/', '_', $name) . '.txt';
        @unlink($this->jar);
    }

    public function request(string $method, string $path, ?array $data = null): self
    {
        $path = ltrim($path, '/');
        // Committee pages live under the secret folder; "raw:" sends a path unchanged.
        if (str_starts_with($path, 'raw:')) {
            $path = substr($path, 4);
        } elseif (preg_match('/^(admin(_[a-z]+)?|setup|print_winnings)\.php/', $path) || ($path === 'logout.php' && $this->admin)) {
            $path = TEST_ADMIN_PATH . '/' . $path;
        }
        $ch = curl_init(BASE_URL . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_USERAGENT => 'VESA-Acceptance/' . $this->name,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data ?? []));
        }
        $start = microtime(true);
        $raw = (string) curl_exec($ch);
        $this->ms = (microtime(true) - $start) * 1000;
        $this->status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $headers = substr($raw, 0, $headerSize);
        $this->body = substr($raw, $headerSize);
        $this->location = preg_match('/^Location:\s*(\S+)/mi', $headers, $m) ? $m[1] : null;
        if (preg_match('/name="_token" value="([a-f0-9]{64})"/', $this->body, $m)) {
            $this->csrf = $m[1];
        }
        return $this;
    }

    public function get(string $path): self
    {
        return $this->request('GET', $path);
    }

    /** POSTs with this session's CSRF token (fetching a page first if needed). */
    public function post(string $path, array $data, bool $withToken = true, string $tokenPage = 'index.php'): self
    {
        if ($withToken) {
            if ($this->csrf === null) {
                $this->get($tokenPage);
            }
            $data['_token'] = $this->csrf;
        }
        return $this->request('POST', $path, $data);
    }

    public function follow(): self
    {
        return $this->location ? $this->get($this->location) : $this;
    }

    public function messages(): string
    {
        preg_match_all('/class="(?:alert alert--\w+|toast toast--\w+)"[^>]*>.*?<(?:div|span)>(.*?)<\/(?:div|span)>/s', $this->body, $m);
        return trim(html_entity_decode(strip_tags(implode(' | ', $m[1])), ENT_QUOTES));
    }
}

function mail_code(string $email): ?string
{
    $file = MAIL_DIR . '/by_recipient/' . sha1(strtolower($email)) . '.html';
    clearstatcache();
    if (!is_file($file)) {
        return null;
    }
    return preg_match('/letter-spacing:10px[^>]*>(\d{3}) (\d{3})</', (string) file_get_contents($file), $m) ? $m[1] . $m[2] : null;
}

function mail_subject(string $email): ?string
{
    $file = MAIL_DIR . '/by_recipient/' . sha1(strtolower($email)) . '.html';
    clearstatcache();
    return is_file($file) && preg_match('/Subject: (.*?) -->/', (string) file_get_contents($file), $m) ? html_entity_decode($m[1], ENT_QUOTES) : null;
}

function voter_login(Client $c, string $matric, string $email, string $password = TEST_PASSWORD): bool
{
    $c->csrf = null;
    $c->post('index.php', ['matric' => $matric, 'pass' => $password]);
    if ($c->location !== 'login_verify.php') {
        return false;
    }
    $c->post('login_verify.php', ['action' => 'verify', 'code' => (string) mail_code($email)]);
    return $c->location === 'vote.php';
}

function admin_signin(Client $c, string $username, string $email, string $password = TEST_PASSWORD): bool
{
    $c->admin = true;
    $c->csrf = null;
    $c->post('admin.php', ['user' => $username, 'pass' => $password], true, 'admin.php');
    if ($c->location === 'admin.php') {
        return true; // email code switched off for this account
    }
    if ($c->location !== 'admin_verify.php') {
        return false;
    }
    $c->post('admin_verify.php', ['action' => 'verify', 'code' => (string) mail_code($email)]);
    return $c->location === 'admin.php';
}

/** Ballot → preview → reads the preview form back → submits it. Returns the submit response. */
function cast_vote(Client $c, array $votes, ?callable $tamper = null): Client
{
    $c->post('preview_vote.php', ['vote' => $votes]);
    if ($c->location !== 'preview_vote.php') {
        return $c;
    }
    $c->get('preview_vote.php');
    $form = preview_form($c->body);
    if ($tamper) {
        $form = $tamper($form);
    }
    return $c->post('submit_vote.php', $form);
}

function preview_form(string $html): array
{
    preg_match_all('/name="vote\[(\d+)\]" value="([^"]*)"/', $html, $m, PREG_SET_ORDER);
    $votes = [];
    foreach ($m as $row) {
        $votes[(int) $row[1]] = html_entity_decode($row[2]);
    }
    preg_match('/name="preview_token" value="([a-f0-9]{64})"/', $html, $t);
    return ['vote' => $votes, 'preview_token' => $t[1] ?? ''];
}

/** Candidate ids per position for building ballots in tests. */
function ballot_ids(): array
{
    $ids = [];
    foreach (q('SELECT id, position_id FROM candidates ORDER BY id') as $r) {
        $ids[(int) $r['position_id']][] = (int) $r['id'];
    }
    return $ids;
}

function random_ballot(array $ids): array
{
    $vote = [];
    foreach ($ids as $pid => $cands) {
        $vote[$pid] = count($cands) === 1 ? (random_int(0, 3) ? 'yes' : 'no') : (string) $cands[array_rand($cands)];
    }
    return $vote;
}
