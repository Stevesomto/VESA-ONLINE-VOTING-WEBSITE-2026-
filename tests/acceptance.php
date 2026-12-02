<?php
/*
 * Acceptance tests (spec section 12) against a throwaway database, through Apache.
 * Usage (XAMPP running, APP_ENV=development):  php tests/acceptance.php [--skip-load] [--keep-db]
 * Writes docs/TEST_RESULTS.md. Never run against a live election.
 */
require __DIR__ . '/lib.php';

$skipLoad = in_array('--skip-load', $argv, true);
$keepDb = in_array('--keep-db', $argv, true);
$results = [];
$started = microtime(true);

function check(string $id, string $name, bool $pass, string $detail = ''): void
{
    global $results;
    $results[] = ['id' => $id, 'name' => $name, 'pass' => $pass, 'detail' => $detail];
    echo ($pass ? "\e[32mPASS\e[0m" : "\e[31mFAIL\e[0m") . " [$id] $name" . ($detail !== '' ? " — $detail" : '') . PHP_EOL;
}

function sql_fails(string $sql, string $expect = ''): array
{
    try {
        test_pdo()->exec($sql);
        return [false, 'statement succeeded'];
    } catch (PDOException $e) {
        return [$expect === '' || str_contains($e->getMessage(), $expect), $e->getMessage()];
    }
}

function mysql_import(string $sql): void
{
    $file = OUT_DIR . '/import.sql';
    file_put_contents($file, $sql);
    exec('cmd /c ""' . MYSQL_BIN . '" -u root < "' . $file . '"" 2>&1', $out, $code);
    if ($code !== 0) {
        throw new RuntimeException('MySQL import failed: ' . implode("\n", $out));
    }
}

function write_testing_env(array $overrides = []): void
{
    $env = array_merge([
        'DB_NAME' => TEST_DB, 'DB_USER' => 'root', 'DB_PASS' => '', 'DB_REPORT_USER' => 'root', 'DB_REPORT_PASS' => '',
        'DB_ADMIN_USER' => 'root', 'DB_ADMIN_PASS' => '', 'MAIL_DRIVER' => 'log', 'MAIL_LOG_DIR' => str_replace('\\', '/', MAIL_DIR),
        'MAIL_LOG_DELAY_MS' => '0', 'COUNTS_VISIBILITY' => 'public', 'COUNTS_SNAPSHOT_SECONDS' => '60', 'COUNTS_MIN_BALLOTS' => '20',
        'RATE_IP_OTP_PER_HOUR' => '1000000', 'RATE_IP_REGISTER_PER_HOUR' => '1000000', 'RATE_IP_LOGIN_FAIL_15MIN' => '1000000',
        'ADMIN_PATH' => TEST_ADMIN_PATH,
        'RATE_IP_ADMIN_FAIL_15MIN' => '1000000', 'ADMIN_SESSION_ABSOLUTE_MINUTES' => '240', 'ADMIN_SESSION_IDLE_MINUTES' => '240', 'UNOPPOSED_MODE' => 'yes_no',
        'ALLOWED_EMAIL_DOMAINS' => '', 'REG_MAX_PER_DEVICE' => '0',
    ], $overrides);
    $lines = [];
    foreach ($env as $k => $v) {
        $lines[] = "$k=$v";
    }
    file_put_contents(ROOT_DIR . '/storage/testing.env', implode("\n", $lines) . "\n");
}

function utc(int $offsetSeconds = 0): string
{
    return gmdate('Y-m-d H:i:s', time() + $offsetSeconds);
}

function php_script(string $script, string $args = ''): array
{
    exec('"' . PHP_BINARY . '" "' . ROOT_DIR . '/scripts/' . $script . '" ' . $args . ' 2>&1', $out, $code);
    return [$code, implode("\n", $out)];
}

function parallel_posts(array $clients, string $path, array $payloads): array
{
    $mh = curl_multi_init();
    $handles = [];
    foreach ($clients as $i => $c) {
        $ch = curl_init(BASE_URL . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($payloads[$i] + ['_token' => $c->csrf]),
            CURLOPT_COOKIEFILE => $c->jar, CURLOPT_COOKIEJAR => $c->jar, CURLOPT_TIMEOUT => 60,
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$i] = $ch;
    }
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh);
    } while ($running > 0);
    $locations = [];
    foreach ($handles as $i => $ch) {
        $raw = (string) curl_multi_getcontent($ch);
        $locations[$i] = preg_match('/^Location:\s*(\S+)/mi', $raw, $m) ? $m[1] : null;
        curl_multi_remove_handle($mh, $ch);
    }
    curl_multi_close($mh);
    return $locations;
}

$name = fn (int $n): string => 'OKAFOR ' . strtr(sprintf('%04d', $n), '0123456789', 'ABCDEFGHIJ') . ' GRACE';
$dept = 'Computer and Robotics Education';

/* ======================================================================= setup */
refuse_if_site_switched(TEST_DB);
@mkdir(OUT_DIR, 0777, true);
array_map('unlink', glob(MAIL_DIR . '/by_recipient/*') ?: []);
array_map('unlink', glob(MAIL_DIR . '/*.html') ?: []);
array_map('unlink', glob(OUT_DIR . '/jars/*') ?: []);

$exportsBefore = glob(ROOT_DIR . '/storage/exports/*') ?: [];
register_shutdown_function(function () use ($exportsBefore): void {
    foreach (array_diff(glob(ROOT_DIR . '/storage/exports/*') ?: [], $exportsBefore) as $file) {
        @unlink($file);
    }
});
echo "Creating test database " . TEST_DB . "...\n";
$schema = str_replace('vesa_vote_2026_db', TEST_DB, (string) file_get_contents(ROOT_DIR . '/database/vesa_vote_2026_db.sql'));
$triggers = str_replace('vesa_vote_2026_db', TEST_DB, (string) file_get_contents(ROOT_DIR . '/database/triggers.sql'));
mysql_import('DROP DATABASE IF EXISTS ' . TEST_DB . ";\n" . $schema);
mysql_import($triggers);
write_testing_env();
register_shutdown_function(function () use ($keepDb): void {
    @unlink(ROOT_DIR . '/storage/testing.env');
    if (!$keepDb) {
        try {
            test_pdo()->exec('DROP USER IF EXISTS vesa_app_test@localhost');
            test_pdo()->exec('DROP DATABASE IF EXISTS ' . TEST_DB);
        } catch (Throwable $e) {
        }
    }
});

echo "Seeding roll, candidates, voters and officials...\n";
$hash = password_hash(TEST_PASSWORD, PASSWORD_ARGON2ID);
q("UPDATE election_state SET phase = 'REGISTRATION', reg_start = ?, reg_end = ? WHERE id = 1", [utc(-3600), utc(7200)]);
q("INSERT INTO candidates (position_id, name, department, created_at) VALUES
    (1, 'ADA OBI', 'Business Education', UTC_TIMESTAMP()), (1, 'CHIDI EZE', 'Agric Education', UTC_TIMESTAMP()),
    (2, 'MUSA BELLO', 'Industrial and Technical Education', UTC_TIMESTAMP()),
    (3, 'NGOZI OKAFOR', 'Business Education', UTC_TIMESTAMP()), (3, 'TUNDE ADE', 'Agric Education', UTC_TIMESTAMP()), (3, 'KEMI OLA', 'Computer and Robotics Education', UTC_TIMESTAMP())");
$roll = test_pdo()->prepare('INSERT INTO roll (matric_no, full_name, department, claimed_at, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())');
$voter = test_pdo()->prepare('INSERT INTO voters (matric_no, full_name, email, department, level, password_hash, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())');
test_pdo()->beginTransaction();
for ($n = 1; $n <= 60; $n++) {
    $m = sprintf('2024/1000%02d', $n);
    $seeded = $n > 30;
    $roll->execute([$m, $name($n), $dept, $seeded ? utc() : null]);
    if ($seeded) {
        $voter->execute([$m, $name($n), "seed$n@test.local", $dept, '100 Level', $hash]);
    }
}
for ($i = 0; $i < 1000; $i++) {
    $m = sprintf('2025/%06d', $i);
    $roll->execute([$m, 'LOAD ' . strtr(sprintf('%04d', $i), '0123456789', 'ABCDEFGHIJ') . ' VOTER', $dept, utc()]);
    $voter->execute([$m, 'LOAD VOTER ' . $i, sprintf('load%04d@test.local', $i), $dept, '200 Level', $hash]);
}
$admins = test_pdo()->prepare('INSERT INTO admins (username, email, password_hash, role, title, otp_required, created_at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
foreach ([
    'adm' => ['admin', 'IT Specialist', 1],
    'chair' => ['electoral_chair', 'Electoral Committee Chairman', 0],
    'off1' => ['election_official', 'HOD Business Education', 1],
    'off2' => ['election_official', 'Dean of Faculty', 0],
    'obs' => ['observer', 'Staff Adviser', 1],
] as $u => [$role, $title, $otp]) {
    $admins->execute([$u, "$u@test.local", $hash, $role, $title, $otp]);
}
test_pdo()->commit();
$ids = ballot_ids();
$fullBallot = fn (int $pick = 0) => [1 => (string) $ids[1][$pick % 2], 2 => 'yes', 3 => (string) $ids[3][$pick % 3]];

/* =============================================================== REGISTRATION */
echo "\n--- REGISTRATION phase ---\n";
$a = new Client('voterA');
$a->get('register.php');
$a->post('register.php', ['name' => $name(1), 'matric' => '2024/100001', 'email' => 'votera@test.local', 'dept' => $dept, 'level' => '100 Level',
    'pass' => TEST_PASSWORD, 'confirm_pass' => TEST_PASSWORD, 'declare' => '1', 'privacy' => '1'], true, 'register.php');
$a->post('register_verify.php', ['action' => 'verify', 'code' => (string) mail_code('votera@test.local')], true, 'register.php');
$a->follow();
check('REG-1', 'Registration with email OTP creates the account and shows "Registered as: [full name]"',
    str_contains($a->body, 'Registered as:') && str_contains($a->body, $name(1)) && (int) scalar('SELECT COUNT(*) FROM voters WHERE matric_no = ?', ['2024/100001']) === 1
    && scalar('SELECT claimed_at FROM roll WHERE matric_no = ?', ['2024/100001']) !== null);

$attempt = function (string $matric, string $full, string $email) use ($dept): string {
    $c = new Client('reg_' . md5($matric . $email));
    $c->get('index.php');
    $c->post('register.php', ['name' => $full, 'matric' => $matric, 'email' => $email, 'dept' => $dept, 'level' => '100 Level',
        'pass' => TEST_PASSWORD, 'confirm_pass' => TEST_PASSWORD, 'declare' => '1', 'privacy' => '1']);
    return $c->messages();
};
$unknown = $attempt('2024/199999', 'SOMEBODY UNKNOWN PERSON', 'unknown@test.local');
$claimed = $attempt('2024/100001', $name(1), 'other@test.local');
$wrongName = $attempt('2024/100002', 'TOTALLY DIFFERENT NAME', 'wrongname@test.local');
check('AT-1', 'Unknown matric and already-claimed matric fail with identical messages',
    $unknown !== '' && $unknown === $claimed && $claimed === $wrongName, '"' . mb_strimwidth($unknown, 0, 90, '…') . '"');
$noSurname = $attempt('2024/100028', substr($name(28), 7), 'nosurname@test.local');
$short = new Client('reg_short_name');
$short->get('index.php');
$short->post('register.php', ['name' => 'grace okafor', 'matric' => '2024/100028', 'email' => 'shortname@test.local', 'dept' => 'Business Education', 'level' => '100 Level',
    'pass' => TEST_PASSWORD, 'confirm_pass' => TEST_PASSWORD, 'declare' => '1', 'privacy' => '1']);
check('REG-4', 'Name check: surname + one other name in any order passes (student picks any department); first + middle without surname fails',
    $noSurname === $unknown && mail_code('nosurname@test.local') === null && $short->location === 'register_verify.php' && mail_code('shortname@test.local') !== null,
    'without surname: "' . mb_strimwidth($noSurname, 0, 40, '…') . '"');

$shortCode = (string) mail_code('shortname@test.local');
$resume = new Client('reg_resume_new_browser_session');
$resumeForm = $resume->get('register_verify.php')->status === 200 && str_contains($resume->body, 'Enter your code');
$resume->post('register_verify.php', ['action' => 'verify', 'email' => 'shortname@test.local', 'code' => $shortCode === '000000' ? '111111' : '000000'], true, 'register_verify.php');
$wrongResume = $resume->messages();
$resume->post('register_verify.php', ['action' => 'verify', 'email' => 'shortname@test.local', 'code' => $shortCode], true, 'register_verify.php');
$resume->follow();
check('REG-6', 'A student whose phone lost the session can finish registering with their email + code; a wrong code is still refused',
    $resumeForm && str_contains($wrongResume, 'Incorrect code') && str_contains($resume->body, 'Registered as:')
    && (int) scalar('SELECT COUNT(*) FROM voters WHERE email = ?', ['shortname@test.local']) === 1, 'wrong code: "' . $wrongResume . '"');
$disposable = $attempt('2024/100002', $name(2), 'someone@mailinator.com');
check('REG-2', 'Disposable email domains are rejected', str_contains($disposable, 'disposable'));

$p = new Client('privacy_consent');
$p->get('index.php');
$p->post('register.php', ['name' => $name(2), 'matric' => '2024/100002', 'email' => 'noconsent@test.local', 'dept' => $dept, 'level' => '100 Level',
    'pass' => TEST_PASSWORD, 'confirm_pass' => TEST_PASSWORD, 'declare' => '1']);
check('PRIV-1', 'Registration requires agreeing to the privacy notice', str_contains($p->messages(), 'privacy notice') && mail_code('noconsent@test.local') === null);

$probeAdmin = new Client('admin_path');
$direct = $probeAdmin->get('raw:admin.php')->status;
$directSetup = $probeAdmin->get('raw:setup.php')->status;
$wrong = $probeAdmin->get('raw:wrong-folder-guess/admin.php')->status;
$secret = $probeAdmin->get('admin.php');
check('SEC-1', 'The committee console only opens under the secret ADMIN_PATH; admin.php and wrong folders return 404',
    $direct === 404 && $directSetup === 404 && $wrong === 404 && $secret->status === 200 && str_contains($secret->body, 'VESA Admin')
    && str_contains($secret->body, '/vesa_voting/assets/css/app.css'), "admin.php → $direct, setup.php → $directSetup, wrong folder → $wrong, secret → {$secret->status}");
$home = $probeAdmin->get('index.php')->body;
check('SEC-2', 'No voter page links to the committee console', !str_contains($home, 'admin.php') && !str_contains($home, TEST_ADMIN_PATH));

$docs = new Client('docs');
$help = $docs->get('help.php');
$helpOk = $help->status === 200 && str_contains($help->body, 'How to Vote') && str_contains($help->body, 'Key dates');
$privacy = $docs->get('privacy.php');
check('DOC-1', 'How to Vote and Privacy Notice pages render and are linked from every voter page',
    $helpOk && $privacy->status === 200 && str_contains($privacy->body, 'Nigeria Data Protection') && str_contains($home, 'help.php') && str_contains($home, 'privacy.php'));

for ($n = 2; $n <= 25; $n++) {
    $c = new Client("voter$n");
    $c->get('register.php');
    $c->post('register.php', ['name' => $name($n), 'matric' => sprintf('2024/1000%02d', $n), 'email' => "voter$n@test.local", 'dept' => $dept, 'level' => '100 Level',
        'pass' => TEST_PASSWORD, 'confirm_pass' => TEST_PASSWORD, 'declare' => '1', 'privacy' => '1'], true, 'register.php');
    $c->post('register_verify.php', ['action' => 'verify', 'code' => (string) mail_code("voter$n@test.local")], true, 'register.php');
}
check('REG-3', '24 more students registered through the web flow', (int) scalar("SELECT COUNT(*) FROM voters WHERE email REGEXP '^voter[0-9]+@test\\\\.local$'") === 24);

$oneDevice = new Client('one_device_two_accounts');
foreach ([27, 29] as $n) {
    $oneDevice->get('register.php');
    $oneDevice->post('register.php', ['name' => $name($n), 'matric' => sprintf('2024/1000%02d', $n), 'email' => "dev$n@test.local", 'dept' => $dept, 'level' => '100 Level',
        'pass' => TEST_PASSWORD, 'confirm_pass' => TEST_PASSWORD, 'declare' => '1', 'privacy' => '1'], true, 'register.php');
    $oneDevice->post('register_verify.php', ['action' => 'verify', 'code' => (string) mail_code("dev$n@test.local")], true, 'register.php');
    $oneDevice->follow();
}
$sameDevice = (int) scalar("SELECT COUNT(DISTINCT reg_device_hash) FROM voters WHERE matric_no IN ('2024/100027', '2024/100029') AND reg_device_hash IS NOT NULL") === 1;

$c = new Client('csrf');
$c->request('POST', 'index.php', ['matric' => '2024/100031', 'pass' => TEST_PASSWORD]);
$noToken = $c->status;
$c->get('index.php');
$c->request('POST', 'index.php', ['matric' => '2024/100031', 'pass' => TEST_PASSWORD, '_token' => str_repeat('a', 64)]);
check('AT-12', 'Missing or invalid CSRF token is rejected', $noToken === 403 && $c->status === 403 && str_contains($c->body, 'Page expired')
    && (int) scalar("SELECT COUNT(*) FROM security_events WHERE scope = 'voter_login' AND identifier = '2024/100031'") === 0, "missing → $noToken, invalid → {$c->status}");

$lock = new Client('lockout');
for ($i = 0; $i < 5; $i++) {
    $lock->post('index.php', ['matric' => '2024/100031', 'pass' => 'wrong-password-1']);
}
$lock->post('index.php', ['matric' => '2024/100031', 'pass' => TEST_PASSWORD]);
check('LOGIN-1', 'Five failed logins lock the account with exponential back-off (correct password refused)',
    $lock->location === null && str_contains($lock->messages(), 'Too many failed attempts'), $lock->messages());

write_testing_env(['VOTER_LOGIN_OTP' => '0']);
$mailBefore = mail_subject('voter4@test.local');
$noCode = new Client('login_without_code');
$noCode->post('index.php', ['matric' => '2024/100004', 'pass' => 'wrong-password-9']);
$wrongRefused = $noCode->location === null && str_contains($noCode->messages(), 'Invalid Matric or Password');
$noCode->post('index.php', ['matric' => '2024/100004', 'pass' => TEST_PASSWORD]);
$straightIn = $noCode->location === 'vote.php' && str_contains($noCode->follow()->body, 'Logout');
$noMail = mail_subject('voter4@test.local') === $mailBefore;
$logged = str_contains((string) scalar("SELECT details FROM audit_log WHERE actor = 'voter:2024/100004' AND action = 'login' ORDER BY id DESC LIMIT 1"), 'password only');
write_testing_env();
check('LOGIN-2', 'VOTER_LOGIN_OTP=0: voters log in with matric + password only (no email sent, wrong password still refused, audit log notes it)',
    $wrongRefused && $straightIn && $noMail && $logged);

write_testing_env(['REG_MAX_PER_DEVICE' => '1', 'ALLOWED_EMAIL_DOMAINS' => 'unn.edu.ng,gmail.com,yahoo.com,ymail.com']);
$regForm = fn (string $email): array => ['name' => $name(30), 'matric' => '2024/100030', 'email' => $email, 'dept' => $dept, 'level' => '100 Level',
    'pass' => TEST_PASSWORD, 'confirm_pass' => TEST_PASSWORD, 'declare' => '1', 'privacy' => '1'];
$domainHint = str_contains($oneDevice->get('register.php')->body, 'Only @unn.edu.ng, @gmail.com, @yahoo.com or @ymail.com addresses are accepted');
$oneDevice->post('register.php', $regForm('dev30@gmail.com'));
$deviceMsg = $oneDevice->messages();
$badDomain = new Client('reg_bad_domain');
$badDomain->get('register.php');
$badDomain->post('register.php', $regForm('someone@ruutukf.com'));
$domainMsg = $badDomain->messages();
write_testing_env();
check('REG-7', 'A phone that already registered an account cannot register another; only @unn.edu.ng, @gmail.com, @yahoo.com and @ymail.com emails are accepted',
    $domainHint && str_contains($deviceMsg, 'already been registered on this phone') && mail_code('dev30@gmail.com') === null
    && str_contains($domainMsg, 'Use an email address ending in @unn.edu.ng, @gmail.com, @yahoo.com or @ymail.com') && mail_code('someone@ruutukf.com') === null,
    '"' . mb_strimwidth($deviceMsg, 0, 60, '…') . '" / "' . mb_strimwidth($domainMsg, 0, 60, '…') . '"');

/* ===================================================================== FREEZE */
echo "\n--- FREEZE phase ---\n";
q("UPDATE election_state SET phase = 'FREEZE', reg_end = ?, voting_start = ?, voting_end = ? WHERE id = 1", [utc(-60), utc(3600), utc(10800)]);

$late = $attempt('2024/100026', $name(26), 'late@test.local');
check('AT-2a', 'Registration after FREEZE fails', str_contains(strtolower($late), 'closed') && (int) scalar('SELECT COUNT(*) FROM voters WHERE email = ?', ['late@test.local']) === 0, mb_strimwidth($late, 0, 80, '…'));

voter_login($a, '2024/100001', 'votera@test.local');
$a->get('vote.php');
$notStarted = str_contains($a->body, 'Election Not Started') && !str_contains($a->body, 'data-ballot');
$a->post('submit_vote.php', ['vote' => $fullBallot(0), 'preview_token' => str_repeat('0', 64)]);
[$dbBlocked] = sql_fails("INSERT INTO vote_receipts (voter_id, election_id, voted_at, device_hash, ip_address) VALUES (1, 1, UTC_TIMESTAMP(), REPEAT('a', 64), 'x')", 'only be written while voting');
check('AT-2b', 'Voting outside VOTING fails (page, endpoint and database trigger)',
    $notStarted && $a->location === 'vote.php' && (int) scalar('SELECT COUNT(*) FROM vote_receipts') === 0 && $dbBlocked);

[$r1, $m1] = sql_fails("INSERT INTO roll (matric_no, full_name, created_at) VALUES ('2024/999999', 'X Y', UTC_TIMESTAMP())", 'locked after FREEZE');
[$r2] = sql_fails("INSERT INTO candidates (position_id, name, department, created_at) VALUES (4, 'LATE ENTRY', 'x', UTC_TIMESTAMP())", 'locked after FREEZE');
[$r3] = sql_fails("UPDATE roll SET full_name = 'CHANGED NAME' WHERE matric_no = '2024/100001'", 'locked after FREEZE');
check('FRZ-1', 'Roll and candidates are locked after FREEZE (database triggers)', $r1 && $r2 && $r3);

$v = new Client('verification');
$v->get('verification.php?q=2024%2F1000');
$masked = (bool) preg_match('/v\*\*\*a@test\.local/', $v->body);
check('AT-17', 'Verification list shows masked emails only',
    $masked && !str_contains($v->body, 'votera@test.local') && !str_contains($v->body, 'voter2@test.local') && str_contains($v->body, 'not registered'));

$adm = new Client('adm');
$chair = new Client('chair');
$off1 = new Client('off1');
$off2 = new Client('off2');
$admOtp = admin_signin($adm, 'adm', 'adm@test.local') && mail_code('adm@test.local') !== null;
$admOk = $admOtp && admin_signin($off1, 'off1', 'off1@test.local') && mail_code('off1@test.local') !== null;
$noCode = admin_signin($chair, 'chair', 'chair@test.local') && admin_signin($off2, 'off2', 'off2@test.local')
    && mail_code('chair@test.local') === null && mail_code('off2@test.local') === null;
check('ADM-1', 'Admin signs in with password + email code; committee members follow their email-code switch', $admOk && $noCode);
$dash = $adm->get('admin.php')->body;
$regPanel = substr($dash, (int) strpos($dash, 'Suspicious Registrations'));
check('REG-5', 'Dashboard flags suspicious registrations: two accounts on one device, and many from one network close together',
    $sameDevice && str_contains($regPanel, 'Same device') && str_contains($regPanel, '2024/100027') && str_contains($regPanel, '2024/100029')
    && str_contains($regPanel, 'Same network') && str_contains($regPanel, '2024/100002'));

$flagButton = (bool) preg_match('/Suspend all (\d+) flagged accounts/', $regPanel, $fm);
$chair->post('admin_voters.php', ['action' => 'suspend_flagged', 'reason' => 'Chair should not be able to do this']);
$chairBulk = $chair->status;
$adm->post('admin_voters.php', ['action' => 'suspend_flagged', 'scope' => 'email', 'reason' => 'Only non-allowed email domains']);
$emailOnlySkipsDevice = (int) scalar("SELECT COUNT(*) FROM voters WHERE matric_no IN ('2024/100027', '2024/100029') AND is_suspended = 1") === 0;
$adm->post('admin_voters.php', ['action' => 'suspend_flagged', 'scope' => 'all', 'reason' => 'One phone registered several accounts']);
$bulkMsg = $adm->follow()->messages();
$bothSuspended = (int) scalar("SELECT COUNT(*) FROM voters WHERE matric_no IN ('2024/100027', '2024/100029') AND is_suspended = 1 AND suspended_reason LIKE '% [bulk]'") === 2;
$bulkAudited = (int) scalar("SELECT COUNT(*) FROM audit_log WHERE action = 'voter_suspended' AND details LIKE '%(bulk: shared registration device)'") === (int) ($fm[1] ?? -1);
$unsuspendShown = (bool) preg_match('/Unsuspend all (\d+) bulk-suspended accounts/', $adm->get('admin.php')->body, $um);
$adm->post('admin_voters.php', ['action' => 'unsuspend_bulk', 'reason' => 'Bulk suspension reversed for test']);
$unsuspendMsg = $adm->follow()->messages();
$bothActive = (int) scalar("SELECT COUNT(*) FROM voters WHERE matric_no IN ('2024/100027', '2024/100029') AND is_suspended = 0") === 2;
check('ADM-5', 'Admin can bulk-suspend flagged accounts and reverse them in one click (each audited); committee members cannot',
    $flagButton && $chairBulk === 403 && $emailOnlySkipsDevice && $bothSuspended && $bulkAudited && str_contains($bulkMsg, 'suspended and signed out')
    && $unsuspendShown && (int) ($um[1] ?? 0) >= 2 && $bothActive && str_contains($unsuspendMsg, 'unsuspended')
    && !preg_match('/Unsuspend all \d+ bulk-suspended/', $adm->get('admin.php')->body), $bulkMsg . ' | ' . $unsuspendMsg);
$banner = 'Voting has been extended by 1 hour <script>alert(1)</script>';
$adm->post('admin_settings.php', ['action' => 'announcement', 'announcement' => $banner, 'tone' => 'warn']);
$shown = $docs->get('index.php')->body;
$bannerShown = str_contains($shown, 'announcement--warn') && str_contains($shown, 'Voting has been extended by 1 hour') && !str_contains($shown, '<script>alert(1)</script>');
$chair->post('admin_settings.php', ['action' => 'announcement', 'announcement' => 'Chair should not be able to post']);
$chairBanner = $chair->status;
$adm->post('admin_settings.php', ['action' => 'announcement', 'clear' => '1', 'tone' => 'info']);
check('BANNER-1', 'Admin announcement banner shows (escaped) on voter pages, can be removed, and only the admin can post it',
    $bannerShown && $chairBanner === 403 && !str_contains($docs->get('index.php')->body, 'Voting has been extended by 1 hour'));

$adm->post('admin_team.php', ['action' => 'toggle_otp', 'id' => (int) scalar("SELECT id FROM admins WHERE username = 'adm'")]);
check('ADM-3', 'The email code cannot be switched off for an admin account', (int) scalar("SELECT otp_required FROM admins WHERE username = 'adm'") === 1);

$chair->post('admin_approvals.php', ['action' => 'dispute', 'type' => 'change_email', 'matric' => '2024/100040', 'new_email' => 'chair.try@test.local',
    'reason' => 'A committee member trying to start a change', 'confirm_password' => TEST_PASSWORD]);
$chairBlocked = $chair->status === 403 && (int) scalar('SELECT COUNT(*) FROM approval_requests') === 0;
$adm->post('admin_approvals.php', ['action' => 'dispute', 'type' => 'change_email', 'matric' => '2024/100040', 'new_email' => 'seed40.new@test.local',
    'reason' => 'Student lost access to email; verified with ID card in person', 'confirm_password' => 'wrong-password-1']);
$wrongPassword = scalar('SELECT email FROM voters WHERE matric_no = ?', ['2024/100040']);
$adm->post('admin_approvals.php', ['action' => 'dispute', 'type' => 'change_email', 'matric' => '2024/100040', 'new_email' => 'seed40.new@test.local',
    'reason' => 'Student lost access to email; verified with ID card in person', 'confirm_password' => TEST_PASSWORD]);
$afterAdmin = scalar('SELECT email FROM voters WHERE matric_no = ?', ['2024/100040']);
$reqStatus = scalar("SELECT status FROM approval_requests WHERE type = 'change_email' ORDER BY id DESC LIMIT 1");
$adm->post('admin_settings.php', ['action' => 'go_back', 'target' => 'REGISTRATION', 'confirm_password' => TEST_PASSWORD]);
$backOk = scalar('SELECT phase FROM election_state') === 'REGISTRATION' && scalar('SELECT voting_start FROM election_state') === null;
q("UPDATE election_state SET phase = 'FREEZE', reg_end = ?, voting_start = ?, voting_end = ? WHERE id = 1", [utc(-60), utc(3600), utc(10800)]);
check('PH-0', 'Before any vote is cast the admin can move the election back to an earlier phase (later dates cleared)', $backOk);

check('AT-4a', 'A registered email changes only through the admin (with password); committee members cannot change it (admin approves alone by committee decision)',
    $chairBlocked && $wrongPassword === 'seed40@test.local' && $afterAdmin === 'seed40.new@test.local' && $reqStatus === 'executed');

/* ===================================================================== VOTING */
echo "\n--- VOTING phase ---\n";
q("UPDATE election_state SET phase = 'VOTING', voting_start = ? WHERE id = 1", [utc(-30)]);

$o = new Client('otp_wrong');
$o->post('index.php', ['matric' => '2024/100032', 'pass' => TEST_PASSWORD]);
for ($i = 0; $i < 5; $i++) {
    $o->post('login_verify.php', ['action' => 'verify', 'code' => '000000' === mail_code('seed32@test.local') ? '111111' : '000000']);
}
$o->post('login_verify.php', ['action' => 'verify', 'code' => (string) mail_code('seed32@test.local')]);
check('AT-3a', 'The 6th OTP attempt is locked out, even with the correct code', $o->location !== 'vote.php' && str_contains($o->messages(), 'Too many wrong attempts'), $o->messages());

$o = new Client('otp_expired');
$o->post('index.php', ['matric' => '2024/100033', 'pass' => TEST_PASSWORD]);
q("UPDATE otp_codes SET expires_at = ? WHERE email = 'seed33@test.local' AND used_at IS NULL", [utc(-60)]);
$o->post('login_verify.php', ['action' => 'verify', 'code' => (string) mail_code('seed33@test.local')]);
check('AT-3b', 'An expired OTP fails', $o->location !== 'vote.php' && str_contains($o->messages(), 'expired'), $o->messages());

$o = new Client('otp_reuse');
voter_login($o, '2024/100034', 'seed34@test.local');
$oldCode = (string) mail_code('seed34@test.local');
$o->post('logout.php', []);
$o->csrf = null;
$o->post('index.php', ['matric' => '2024/100034', 'pass' => TEST_PASSWORD]);
$o->post('login_verify.php', ['action' => 'verify', 'code' => $oldCode]);
check('AT-3c', 'A used OTP cannot be reused', $o->location !== 'vote.php' && $oldCode !== (string) mail_code('seed34@test.local'));
$o = new Client('otp_wrongcode');
$o->post('index.php', ['matric' => '2024/100035', 'pass' => TEST_PASSWORD]);
$o->post('login_verify.php', ['action' => 'verify', 'code' => '123456' === mail_code('seed35@test.local') ? '654321' : '123456']);
check('AT-3d', 'A wrong OTP fails', $o->location !== 'vote.php' && str_contains($o->messages(), 'Incorrect code'));

$adm->post('admin_settings.php', ['action' => 'toggle_counts', 'return' => 'admin.php']);
$anon = new Client('anon');
$feed = json_decode($anon->get('results_feed.php')->body, true);
check('AT-11a', 'No count is shown below the minimum-ballot threshold (admin toggle ON, 0 ballots)',
    (int) scalar('SELECT counts_visible FROM election_state') === 1 && ($feed['visible'] ?? false) && $feed['below'] === true && $feed['positions'] === []);

$a->get('vote.php');
$a->post('preview_vote.php', ['vote' => [1 => (string) $ids[1][0], 3 => (string) $ids[3][0]]]);
$a->follow();
$previewMissing = $a->messages();
$a->post('submit_vote.php', ['vote' => [1 => (string) $ids[1][0], 3 => (string) $ids[3][0]], 'preview_token' => str_repeat('0', 64)]);
$a->follow();
check('AT-5', 'Submission with a missing category (the unopposed one) is rejected server-side, nothing recorded',
    str_contains($previewMissing, 'every position') && str_contains($a->messages(), 'every position') && (int) scalar('SELECT COUNT(*) FROM ballots') === 0
    && (int) scalar('SELECT COUNT(*) FROM vote_receipts') === 0, $previewMissing);

$a->post('preview_vote.php', ['vote' => [1 => (string) $ids[3][0], 2 => 'yes', 3 => (string) $ids[3][1]]]);
$a->follow();
check('VOTE-1', 'A candidate placed under the wrong position is rejected', str_contains($a->messages(), 'not a candidate for that position'));

$tampers = [
    'changed candidate' => fn ($f) => ['vote' => [1 => (string) $ids[1][1]] + $f['vote']] + $f,
    'changed position' => fn ($f) => ['vote' => [4 => $f['vote'][1], 2 => $f['vote'][2], 3 => $f['vote'][3]]] + $f,
    'changed yes/no' => fn ($f) => ['vote' => [2 => 'no'] + $f['vote']] + $f,
    'forged token' => fn ($f) => ['preview_token' => str_repeat('f', 64)] + $f,
];
$tamperOk = true;
foreach ($tampers as $label => $fn) {
    $a->get('vote.php');
    cast_vote($a, $fullBallot(0), $fn);
    $tamperOk = $tamperOk && $a->location !== 'success.php';
}
check('AT-6', 'Preview matches what is submitted; tampering between preview and submit is rejected',
    $tamperOk && (int) scalar('SELECT COUNT(*) FROM vote_receipts') === 0, implode(', ', array_keys($tampers)));

$a->get('vote.php');
$preview = $a->post('preview_vote.php', ['vote' => $fullBallot(0)])->follow()->body;
$shown = str_contains($preview, 'ADA OBI') && str_contains($preview, 'MUSA BELLO') && str_contains($preview, 'NGOZI OKAFOR');
$a->post('submit_vote.php', preview_form($preview));
check('VOTE-2', 'A complete ballot is accepted: one receipt, one ballot row per position, preview showed every choice',
    $shown && $a->location === 'success.php' && (int) scalar('SELECT COUNT(*) FROM vote_receipts') === 1 && (int) scalar('SELECT COUNT(*) FROM ballots') === 3);
usleep(300000);
check('VOTE-3', 'No email is sent after voting (committee decision: students only receive one-time codes)',
    mail_subject('votera@test.local') === 'Your VESA voting login code', (string) mail_subject('votera@test.local'));

$b1 = new Client('voterB_tab1');
$b2 = new Client('voterB_tab2');
voter_login($b1, '2024/100002', 'voter2@test.local');
voter_login($b2, '2024/100002', 'voter2@test.local');
$forms = [];
foreach ([$b1, $b2] as $i => $c) {
    $c->get('vote.php');
    $forms[$i] = preview_form($c->post('preview_vote.php', ['vote' => $fullBallot(1)])->follow()->body);
}
$locs = parallel_posts([$b1, $b2], 'submit_vote.php', $forms);
$bId = (int) scalar('SELECT id FROM voters WHERE matric_no = ?', ['2024/100002']);
check('AT-7', 'Double vote via two parallel requests: exactly one succeeds',
    (int) scalar('SELECT COUNT(*) FROM vote_receipts WHERE voter_id = ?', [$bId]) === 1 && count(array_filter($locs, fn ($l) => $l === 'success.php')) === 1,
    'responses: ' . implode(', ', array_map(fn ($l) => (string) $l, $locs)));

voter_login($a, '2024/100001', 'votera@test.local');
$a->get('vote.php');
$readOnly = str_contains($a->body, 'You have voted') && !str_contains($a->body, 'data-ballot');
$a->post('submit_vote.php', ['vote' => $fullBallot(1)]);
$a->post('preview_vote.php', ['vote' => $fullBallot(1)]);
check('AT-8', 'A voter who has voted can log in, sees a read-only view, and crafted vote requests are rejected',
    $readOnly && (int) scalar('SELECT COUNT(*) FROM vote_receipts') === 2 && (int) scalar('SELECT COUNT(*) FROM ballots') === 6);

$adm->post('admin_approvals.php', ['action' => 'dispute', 'type' => 'change_email', 'matric' => '2024/100001', 'new_email' => 'hijack@test.local',
    'reason' => 'Trying to change an email after the student voted', 'confirm_password' => TEST_PASSWORD]);
$adm->follow();
check('AT-4b', 'An email change is impossible for a voter who has already voted',
    (int) scalar("SELECT COUNT(*) FROM approval_requests WHERE matric_no = '2024/100001'") === 0 && str_contains($adm->messages(), 'already voted'));

// Same browser (same device cookie) as voter A: sign A out, then voter 3 signs in there.
$shared = new Client('shared_device');
copy($a->jar, $shared->jar);
$shared->get('vote.php');
$shared->post('logout.php', []);
voter_login($shared, '2024/100003', 'voter3@test.local');
$shared->get('vote.php');
cast_vote($shared, $fullBallot(2));
$cId = (int) scalar('SELECT id FROM voters WHERE matric_no = ?', ['2024/100003']);
$suspended = (int) scalar('SELECT is_suspended FROM voters WHERE id = ?', [$cId]) === 1 && (int) scalar('SELECT COUNT(*) FROM vote_receipts WHERE voter_id = ?', [$cId]) === 0;
$chair->post('admin_voters.php', ['action' => 'toggle_suspend', 'id' => $cId, 'reason' => 'Committee member trying to unsuspend']);
$chairCannot = (int) scalar('SELECT is_suspended FROM voters WHERE id = ?', [$cId]) === 1;
$adm->post('admin_voters.php', ['action' => 'toggle_suspend', 'id' => $cId, 'reason' => 'Verified: shared phone with a friend']);
$suspended = $suspended && $chairCannot;
$c3 = new Client('voter3');
voter_login($c3, '2024/100003', 'voter3@test.local');
$c3->get('vote.php');
cast_vote($c3, $fullBallot(2));
check('DEV-1', 'A second account voting on a device that already voted is suspended; only an admin can lift it',
    $suspended && $c3->location === 'success.php');

for ($n = 4; $n <= 25; $n++) {
    $c = new Client("voter$n");
    voter_login($c, sprintf('2024/1000%02d', $n), "voter$n@test.local");
    $c->get('vote.php');
    cast_vote($c, $fullBallot($n));
}
$ballotsNow = (int) scalar('SELECT COUNT(DISTINCT ballot_id) FROM ballots');
q('UPDATE results_snapshot SET taken_at = ? WHERE id = 1', [utc(-600)]);
$feed = json_decode($anon->get('results_feed.php')->body, true);
check('AT-11b', 'Counts appear once at least 20 ballots exist', $ballotsNow >= 20 && $feed['below'] === false && count($feed['positions']) === 3, "$ballotsNow ballots");

$expected = [];
foreach (q('SELECT candidate_id, choice, COUNT(*) n FROM ballots WHERE election_id = 1 GROUP BY candidate_id, choice') as $r) {
    $expected[(int) $r['candidate_id']][$r['choice']] = (int) $r['n'];
}
$match = true;
foreach ($feed['positions'] as $p) {
    foreach ($p['candidates'] as $cand) {
        $yes = ($expected[$cand['id']]['select'] ?? 0) + ($expected[$cand['id']]['yes'] ?? 0);
        $no = $expected[$cand['id']]['no'] ?? 0;
        $match = $match && str_starts_with($cand['label'], $yes . ' (') && ($p['id'] !== 2 || str_starts_with($cand['no_label'], $no . ' ('));
    }
    $match = $match && $p['total'] === $ballotsNow;
}
[$code, $out] = php_script('reconcile_votes.php');
check('AT-10', 'Displayed per-candidate counts equal counts computed from ballots; totals equal reconciliation output',
    $match && $code === 0 && str_contains($out, 'RESULT: OK'), 'reconcile exit ' . $code);
check('FMT-1', 'Counts are shown as "number (percentage)"', (bool) preg_match('/^\d+ \(\d+(\.\d)?%\)$/', $feed['positions'][0]['candidates'][0]['label']), $feed['positions'][0]['candidates'][0]['label']);

q('UPDATE results_snapshot SET taken_at = ? WHERE id = 1', [utc(-600)]);
$before = json_decode($anon->get('results_feed.php')->body, true);
$s42 = new Client('seed42');
voter_login($s42, '2024/100042', 'seed42@test.local');
$s42->get('vote.php');
cast_vote($s42, $fullBallot(0));
$immediate = json_decode($anon->get('results_feed.php')->body, true);
q('UPDATE results_snapshot SET taken_at = ? WHERE id = 1', [utc(-61)]);
$later = json_decode($anon->get('results_feed.php')->body, true);
check('AT-11c', 'Counts update only on the snapshot interval',
    $s42->location === 'success.php' && $immediate['taken'] === $before['taken'] && $immediate['positions'] === $before['positions']
    && $later['positions'][0]['total'] === $before['positions'][0]['total'] + 1,
    sprintf('vote → %s; snapshot %s / %s / %s; position 1 total %d → %d → %d', (string) $s42->location, $before['taken'], $immediate['taken'], $later['taken'],
        $before['positions'][0]['total'], $immediate['positions'][0]['total'], $later['positions'][0]['total']));

write_testing_env(['COUNTS_VISIBILITY' => 'after_vote']);
$s41 = new Client('seed41');
voter_login($s41, '2024/100041', 'seed41@test.local');
$hidden = !str_contains($s41->get('view_results.php')->body, 'votes cast') && json_decode($s41->get('results_feed.php')->body, true)['visible'] === false;
$voterSees = str_contains($c3->get('view_results.php')->body, 'votes cast');
$anonHidden = json_decode($anon->get('results_feed.php')->body, true)['visible'] === false;
write_testing_env();
$anonPublic = json_decode($anon->get('results_feed.php')->body, true)['visible'] === true;
check('AT-9', 'COUNTS_VISIBILITY=after_vote: a voter who has not voted sees no counts (public mode shows them to all)',
    $hidden && $voterSees && $anonHidden && $anonPublic);

$adm->post('admin_settings.php', ['action' => 'toggle_counts', 'return' => 'admin.php']);
$off = json_decode($anon->get('results_feed.php')->body, true)['visible'] === false;
$chair->post('admin_settings.php', ['action' => 'toggle_counts', 'return' => 'admin.php']);
$chairToggle = $chair->status;
$stillOff = json_decode($anon->get('results_feed.php')->body, true)['visible'] === false;
$adm->post('admin_settings.php', ['action' => 'toggle_counts', 'return' => 'admin.php']);
check('ADM-2', 'Only the admin can turn voter-visible counts off and on from the dashboard',
    $off && $chairToggle === 403 && $stillOff && json_decode($anon->get('results_feed.php')->body, true)['visible'] === true);

$reminderFiles = function (): array {
    $to = [];
    foreach (glob(MAIL_DIR . '/*.html') ?: [] as $file) {
        if (preg_match('/To: (.*?) \| Subject: Voting closes at /', (string) file_get_contents($file, false, null, 0, 400), $m)) {
            $to[] = html_entity_decode($m[1], ENT_QUOTES);
        }
    }
    return $to;
};
$buttonShown = str_contains($adm->get('admin.php')->body, 'Send reminder now');
$chair->post('admin_settings.php', ['action' => 'send_reminder', 'return' => 'admin.php']);
$chairReminder = $chair->status;
write_testing_env(['REMINDER_MAX_EMAILS' => '5']);
$adm->post('admin_settings.php', ['action' => 'send_reminder', 'return' => 'admin.php']);
$firstMsg = $adm->follow()->messages();
$reminded = $reminderFiles();
$adm->post('admin_settings.php', ['action' => 'send_reminder', 'return' => 'admin.php']);
$secondMsg = $adm->follow()->messages();
write_testing_env();
$onlyNonVoters = $reminded !== [];
foreach ($reminded as $email) {
    $onlyNonVoters = $onlyNonVoters && (int) scalar('SELECT COUNT(*) FROM voters v JOIN vote_receipts r ON r.voter_id = v.id AND r.election_id = 1 WHERE v.email = ?', [$email]) === 0
        && (int) scalar('SELECT COUNT(*) FROM voters WHERE email = ? AND is_suspended = 0', [$email]) === 1;
}
check('REMIND-1', 'Admin-only "Send reminder now" emails registered students who have not voted (capped), once per election; committee members cannot send it',
    $buttonShown && $chairReminder === 403 && count($reminded) === 5 && count(array_unique($reminded)) === 5 && $onlyNonVoters
    && str_contains($firstMsg, 'Reminder sent to 5') && str_contains($secondMsg, 'already been sent') && count($reminderFiles()) === 5
    && str_contains($adm->get('admin.php')->body, 'It can only be sent once per election'),
    '"' . $firstMsg . '" then "' . $secondMsg . '"');

[$u1, $mu1] = sql_fails("UPDATE ballots SET choice = 'no' LIMIT 1", 'append-only');
[$u2] = sql_fails('DELETE FROM ballots LIMIT 1', 'append-only');
[$u3] = sql_fails('UPDATE vote_receipts SET voted_at = UTC_TIMESTAMP() LIMIT 1', 'append-only');
[$u4] = sql_fails('DELETE FROM vote_receipts LIMIT 1', 'append-only');
check('AT-13a', 'Direct UPDATE/DELETE on ballots and vote_receipts fails through the triggers (even as MySQL root)', $u1 && $u2 && $u3 && $u4, mb_strimwidth($mu1, 0, 80, '…'));
try {
    test_pdo()->exec('DROP USER IF EXISTS vesa_app_test@localhost');
    test_pdo()->exec("CREATE USER vesa_app_test@localhost IDENTIFIED BY 'app-test-pass'");
    test_pdo()->exec('GRANT SELECT, INSERT ON ' . TEST_DB . '.* TO vesa_app_test@localhost');
    $app = new PDO('mysql:host=localhost;dbname=' . TEST_DB, 'vesa_app_test', 'app-test-pass', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $denied = 0;
    foreach (["UPDATE ballots SET choice = 'no'", 'DELETE FROM ballots', 'UPDATE vote_receipts SET ip_address = 1', 'DELETE FROM vote_receipts'] as $stmtSql) {
        try {
            $app->exec($stmtSql);
        } catch (PDOException $e) {
            $denied += str_contains($e->getMessage(), 'command denied') ? 1 : 0;
        }
    }
    check('AT-13b', 'The app DB user (SELECT/INSERT only) is denied UPDATE/DELETE on ballots and vote_receipts', $denied === 4, "permission denied $denied/4");
} catch (PDOException $e) {
    check('AT-13b', 'The app DB user (SELECT/INSERT only) is denied UPDATE/DELETE on ballots and vote_receipts', false,
        'NOT RUN: the local MariaDB could not create a test user (' . mb_strimwidth($e->getMessage(), 0, 90, '…') . '). Run on the server after creating users from database/grants.sql.');
}

$colsOf = fn (string $table) => q('SELECT column_name AS c FROM information_schema.columns WHERE table_schema = ? AND table_name = ? ORDER BY ordinal_position', [TEST_DB, $table])->fetchAll(PDO::FETCH_COLUMN);
$ballotCols = $colsOf('ballots');
$receiptCols = $colsOf('vote_receipts');
$shared = array_values(array_intersect($ballotCols, $receiptCols));
$autoInc = scalar("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = ? AND table_name = 'ballots' AND extra LIKE '%auto_increment%'", [TEST_DB]);
$idLen = (int) scalar('SELECT MIN(LENGTH(ballot_id)) FROM ballots');
check('AT-15', 'Ballots cannot be linked to voters from the database alone',
    $shared === ['election_id'] && !array_intersect($ballotCols, ['voter_id', 'voted_at', 'created_at', 'device_hash', 'ip_address']) && (int) $autoInc === 0 && $idLen === 16,
    'ballot columns: ' . implode(', ', $ballotCols) . '; shared with receipts: ' . implode(', ', $shared));

$probe = new Client('probe');
$probe->post('index.php', ['matric' => "' OR '1'='1' -- ", 'pass' => "' OR '1'='1"]);
$sqli1 = $probe->location === null && str_contains($probe->messages(), 'Invalid Matric or Password');
$probe->get('verification.php?q=' . urlencode("' OR 1=1 -- "));
$sqli2 = $probe->status === 200 && !preg_match('/SQLSTATE|Fatal error|Uncaught/', $probe->body);
$probe->get('verification.php?q=' . urlencode('<script>alert(1)</script>'));
$xss1 = !str_contains($probe->body, '<script>alert(1)</script>') && str_contains($probe->body, '&lt;script&gt;alert(1)&lt;/script&gt;');
$chair->get('admin_audit.php?q=' . urlencode("x' UNION SELECT password_hash FROM admins -- "));
$sqli3 = $chair->status === 200 && !preg_match('/SQLSTATE|Fatal error|argon2id/', $chair->body);
$chair->get('admin_voters.php?q=' . urlencode('"><img src=x onerror=alert(1)>'));
$xss2 = !str_contains($chair->body, '<img src=x onerror=alert(1)>');
check('AT-18', 'SQL injection and XSS probes are neutralised (manual probes; OWASP ZAP not run)', $sqli1 && $sqli2 && $sqli3 && $xss1 && $xss2);

write_testing_env(['MAIL_LOG_DELAY_MS' => '2500']);
$s43 = new Client('seed43');
voter_login($s43, '2024/100043', 'seed43@test.local');
$s43->get('vote.php');
cast_vote($s43, $fullBallot(1));
$submitMs = $s43->ms;
write_testing_env();
check('AT-19a', 'Sending the vote email never blocks the vote (2.5 s mail delay, response returned first)',
    $s43->location === 'success.php' && $submitMs < 2500, round($submitMs) . ' ms');

if (!$skipLoad) {
    echo "\n--- Load test: 1000 voters, 10 parallel workers ---\n";
    $workers = 10;
    $per = 100;
    $procs = [];
    $loadStart = microtime(true);
    for ($w = 0; $w < $workers; $w++) {
        $procs[$w] = proc_open([PHP_BINARY, __DIR__ . '/load_worker.php', (string) ($w * $per), (string) (($w + 1) * $per)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$w]);
    }
    $ok = 0;
    $errors = [];
    $login = [];
    $submit = [];
    foreach ($procs as $w => $proc) {
        $out = stream_get_contents($pipes[$w][1]);
        fclose($pipes[$w][1]);
        fclose($pipes[$w][2]);
        proc_close($proc);
        $stats = json_decode(trim((string) $out), true) ?: ['ok' => 0, 'errors' => ["worker $w crashed: " . substr((string) $out, 0, 200)], 'login_ms' => [], 'submit_ms' => []];
        $ok += $stats['ok'];
        $errors = array_merge($errors, $stats['errors']);
        $login = array_merge($login, $stats['login_ms']);
        $submit = array_merge($submit, $stats['submit_ms']);
    }
    $loadSeconds = microtime(true) - $loadStart;
    sort($submit);
    sort($login);
    $p95 = fn (array $xs) => $xs ? round($xs[(int) floor(count($xs) * 0.95) - 1]) : 0;
    [$code] = php_script('reconcile_votes.php');
    check('AT-19b', '1000 voters log in (password + OTP) and vote with no errors; reconciliation still OK',
        $ok === 1000 && !$errors && $code === 0,
        sprintf('%d/1000 voted in %.0f s (%.1f votes/s); p95 login %d ms, p95 submit %d ms%s', $ok, $loadSeconds, $ok / max(1, $loadSeconds), $p95($login), $p95($submit), $errors ? '; first error: ' . $errors[0] : ''));
}

q('UPDATE election_state SET voting_end = ? WHERE id = 1', [utc(7200)]);
$homeOpen = $anon->get('index.php')->body;
$helpPage = $anon->get('help.php')->body;
q('UPDATE election_state SET voting_end = ? WHERE id = 1', [utc(1800)]);
$homeClosing = $anon->get('index.php')->body;
check('NOTICE-1', 'Home page banner: "Voting has started", then "closes in less than … minutes" in the last hour; only on the home page',
    str_contains($homeOpen, 'announcement--auto') && str_contains($homeOpen, 'Voting has started')
    && str_contains($homeClosing, 'Voting closes in less than') && str_contains($homeClosing, 'If you registered but have not voted')
    && !str_contains($helpPage, 'announcement--auto'));

/* ===================================================================== CLOSED */
echo "\n--- CLOSED phase ---\n";
$adm->post('admin_settings.php', ['action' => 'advance', 'confirm_password' => TEST_PASSWORD]);
check('PH-1', 'Admin closes voting with a logged, forward-only phase change', scalar('SELECT phase FROM election_state') === 'CLOSED');

check('NOTICE-2', 'After voting closes the home page banner says so', str_contains($anon->get('index.php')->body, 'Voting has closed'));
[$back] = sql_fails("UPDATE election_state SET phase = 'VOTING' WHERE id = 1", 'only move forward');
$adm->post('admin_settings.php', ['action' => 'go_back', 'target' => 'VOTING', 'confirm_password' => TEST_PASSWORD]);
check('PH-2', 'Once votes exist the phase cannot move back (admin button refused and database trigger blocks it)',
    $back && scalar('SELECT phase FROM election_state') === 'CLOSED');

$off1->post('admin_results.php', ['action' => 'certify', 'reason' => 'Committee member trying to start certification', 'confirm_password' => TEST_PASSWORD]);
$officialCannotStart = (int) scalar("SELECT COUNT(*) FROM approval_requests WHERE type = 'certify_results'") === 0;
$adm->post('admin_results.php', ['action' => 'certify', 'reason' => 'Final count after close of polls', 'confirm_password' => 'wrong-password-1']);
$notWithWrongPassword = scalar('SELECT certified_at FROM election_state') === null;
$adm->post('admin_results.php', ['action' => 'certify', 'reason' => 'Final count after close of polls', 'confirm_password' => TEST_PASSWORD]);
$state = q('SELECT certified_at, certified_sha256, certified_file FROM election_state')->fetch();
$fileHash = $state['certified_file'] ? hash_file('sha256', ROOT_DIR . '/storage/exports/' . $state['certified_file']) : '';
check('AT-16', 'Final results are certified by the admin with password (committee decision: no second person); committee members cannot certify; SHA-256 published',
    $officialCannotStart && $notWithWrongPassword && $state['certified_at'] !== null && $fileHash === $state['certified_sha256'], (string) $state['certified_sha256']);

$codeSubjects = ['Verify your VESA voter registration', 'Your VESA voting login code', 'Reset your VESA voting password', 'VESA admin sign-in code'];
$otherSubjects = [];
foreach (glob(MAIL_DIR . '/*.html') ?: [] as $file) {
    if (preg_match('/Subject: (.*?) -->/', (string) file_get_contents($file, false, null, 0, 400), $m)) {
        $subject = html_entity_decode($m[1], ENT_QUOTES);
        if (!in_array($subject, $codeSubjects, true) && !str_starts_with($subject, 'Voting closes at ')) {
            $otherSubjects[] = $subject;
        }
    }
}
check('MAIL-1', 'From registration to certified results, students only got one-time codes plus the single admin-sent reminder (no announcements, confirmations or notices)',
    !$otherSubjects && count($reminderFiles()) === 5, $otherSubjects ? 'unexpected: ' . implode(' | ', array_unique($otherSubjects)) : count(glob(MAIL_DIR . '/*.html') ?: []) . ' emails, 5 of them the reminder');

$receiptsBefore = (int) scalar('SELECT COUNT(*) FROM vote_receipts');
$off1->post('admin_settings.php', ['action' => 'reset_votes', 'reason' => 'Committee member trying to reset', 'confirm_password' => TEST_PASSWORD]);
$stillClosed = scalar('SELECT phase FROM election_state') === 'CLOSED' && $off1->status === 403;
$adm->post('admin_settings.php', ['action' => 'reset_votes', 'reason' => 'Test round finished, start the real round', 'confirm_password' => TEST_PASSWORD]);
$st = q('SELECT phase, round FROM election_state')->fetch();
check('RESET-1', 'Reset votes (admin only, with password) starts round 2 and archives old ballots; committee members cannot reset',
    $stillClosed && $st['phase'] === 'FREEZE' && (int) $st['round'] === 2 && (int) scalar('SELECT COUNT(*) FROM vote_receipts') === $receiptsBefore && (int) scalar('SELECT COUNT(*) FROM vote_receipts WHERE election_id = 2') === 0);

$broken = [];
$pages = ['admin.php', 'admin_settings.php', 'admin_students.php', 'admin_candidates.php', 'admin_voters.php', 'admin_voters.php?f=suspended',
    'admin_approvals.php', 'admin_results.php', 'admin_team.php', 'admin_audit.php', 'print_winnings.php'];
foreach ($pages as $page) {
    $adm->get($page);
    if ($adm->status !== 200 || preg_match('/Fatal error|Warning:|Notice:|Deprecated:|Uncaught/', $adm->body)) {
        $broken[] = "admin $page ({$adm->status})";
    }
}
foreach (['admin.php' => 200, 'admin_voters.php' => 200, 'admin_candidates.php' => 200, 'admin_results.php' => 200, 'admin_audit.php' => 200,
    'admin_approvals.php' => 403, 'admin_team.php' => 200, 'print_winnings.php' => 200, 'admin_settings.php' => 403, 'admin_students.php' => 403] as $page => $want) {
    $chair->get($page);
    if ($chair->status !== $want || preg_match('/Fatal error|Warning:|Notice:|Deprecated:|Uncaught/', $chair->body)) {
        $broken[] = "chair $page ({$chair->status}, wanted $want)";
    }
}
$chair->get('admin_voters.php?f=voted');
$chairSeesVoted = str_contains($chair->body, 'Voted') && str_contains($chair->body, 'Remove') === false;
foreach (['index.php', 'register.php', 'forgot_password.php', 'view_results.php', 'verification.php'] as $page) {
    $anon->get($page);
    if ($anon->status !== 200 || preg_match('/Fatal error|Warning:|Notice:|Deprecated:|Uncaught/', $anon->body)) {
        $broken[] = "$page ({$anon->status})";
    }
}
$obs = new Client('observer');
admin_signin($obs, 'obs', 'obs@test.local');
$obs->post('admin_settings.php', ['action' => 'toggle_counts']);
$obsSettings = $obs->status;
$obs->get('admin_approvals.php');
check('SMOKE-1', 'Every page renders without PHP errors; committee members only view (voters with voted status, results, candidates, audit) and cannot change or confirm anything',
    !$broken && $chairSeesVoted && $obsSettings === 403 && $obs->status === 403, $broken ? implode(', ', $broken) : 'observer settings → ' . $obsSettings . ', confirm page → ' . $obs->status);

[$code1, $out1] = php_script('verify_audit_chain.php');
$target = (int) scalar("SELECT MIN(id) FROM audit_log WHERE action = 'voted'");
test_pdo()->exec('DROP TRIGGER audit_no_update');
q("UPDATE audit_log SET details = 'tampered' WHERE id = ?", [$target]);
[$code2, $out2] = php_script('verify_audit_chain.php');
mysql_import($triggers);
check('AT-14', 'Tampering with an audit_log row is detected by verify_audit_chain',
    $code1 === 0 && $code2 === 1 && str_contains($out2, "Row $target"), trim($out2));

[$code, $out] = php_script('publish_verification_list.php');
$csv = glob(ROOT_DIR . '/storage/exports/verification_list_*.csv') ?: [];
$content = $csv ? (string) file_get_contents(end($csv)) : '';
check('SCRIPT-1', 'publish_verification_list writes masked emails only', $code === 0 && str_contains($content, 'v***a@test.local') && !str_contains($content, 'votera@test.local'));
[$code, $out] = php_script('export_results.php', '1');
check('SCRIPT-2', 'export_results writes the round 1 results with a SHA-256', $code === 0 && (bool) preg_match('/SHA-256 [a-f0-9]{64}/', $out));

/* ==================================================================== report */
$passed = count(array_filter($results, fn ($r) => $r['pass']));
$total = count($results);
$md = "# Acceptance test results\n\nRun on " . gmdate('Y-m-d H:i') . " UTC against a throwaway database (`" . TEST_DB . "`) through Apache on XAMPP (PHP " . PHP_VERSION
    . ", MariaDB). Runner: `php tests/acceptance.php`. Duration " . round(microtime(true) - $started) . " s.\n\n**$passed of $total passed.**\n\n| ID | Test | Result | Detail |\n|---|---|---|---|\n";
foreach ($results as $r) {
    $md .= '| ' . $r['id'] . ' | ' . str_replace('|', '\|', $r['name']) . ' | ' . ($r['pass'] ? 'PASS' : '**FAIL**') . ' | ' . str_replace(['|', "\n"], ['\|', ' '], $r['detail']) . " |\n";
}
$md .= "\nNot automated here: OWASP ZAP baseline scan (run against the staging site before launch) and a load test on the real hosting server.\n";
@mkdir(ROOT_DIR . '/docs', 0777, true);
file_put_contents(ROOT_DIR . '/docs/TEST_RESULTS.md', $md);
echo "\n$passed of $total passed. Report written to docs/TEST_RESULTS.md\n";
exit($passed === $total ? 0 : 1);
