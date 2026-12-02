<?php
/*
 * Local demo election (XAMPP only, APP_ENV=development). Your real database is not touched.
 *   php tests/demo.php          start: creates vesa_vote_2026_demo with candidates and demo voters,
 *                                and points the local site at it
 *   php tests/demo.php --registration   same, but with registration open instead of voting
 *   php tests/demo.php --stop   stop: points the site back at your real database and deletes the demo
 */
require __DIR__ . '/lib.php';

const DEMO_DB = 'vesa_vote_2026_demo';
const DEMO_PASSWORD = 'DemoVote2026';
$envFile = ROOT_DIR . '/storage/testing.env';

if (in_array('--stop', $argv, true)) {
    @unlink($envFile);
    (new PDO('mysql:host=localhost', 'root', ''))->exec('DROP DATABASE IF EXISTS ' . DEMO_DB);
    echo "Demo stopped. The site is using your real database again.\n";
    exit(0);
}

refuse_if_site_switched(DEMO_DB);

$import = function (string $sql): void {
    $file = OUT_DIR . '/demo_import.sql';
    @mkdir(OUT_DIR, 0777, true);
    file_put_contents($file, $sql);
    exec('cmd /c ""' . MYSQL_BIN . '" -u root < "' . $file . '"" 2>&1', $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, implode("\n", $out) . "\n");
        exit(1);
    }
};
$schema = str_replace('vesa_vote_2026_db', DEMO_DB, (string) file_get_contents(ROOT_DIR . '/database/vesa_vote_2026_db.sql'));
$triggers = str_replace('vesa_vote_2026_db', DEMO_DB, (string) file_get_contents(ROOT_DIR . '/database/triggers.sql'));
$import('DROP DATABASE IF EXISTS ' . DEMO_DB . ";\n" . $schema);
$import($triggers);

$pdo = new PDO('mysql:host=localhost;dbname=' . DEMO_DB . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("SET time_zone = '+00:00'");

$candidates = [
    1 => [['OKEKE DANIEL', 'Business Education'], ['EZE CHIAMAKA', 'Computer and Robotics Education'], ['UMEH JOSEPH', 'Industrial and Technical Education']],
    2 => [['NWOSU ADAEZE', 'Agric Education'], ['BELLO MUSA', 'Business Education']],
    3 => [['OKAFOR NGOZI', 'Home Economics and Hospitality Management Education'], ['ADE TUNDE', 'Computer and Robotics Education']],
    4 => [['IBE CHINONSO', 'Agric Education']],
    5 => [['OBI KELECHI', 'Business Education'], ['ONYE AMARACHI', 'Industrial and Technical Education']],
    6 => [['UDE PRECIOUS', 'Computer and Robotics Education'], ['EKE VICTOR', 'Agric Education']],
    7 => [['ANI BLESSING', 'Home Economics and Hospitality Management Education'], ['ORJI SAMUEL', 'Business Education']],
    8 => [['NNAJI FAVOUR', 'Industrial and Technical Education'], ['AGU EMEKA', 'Computer and Robotics Education']],
    9 => [['OKORO DAVID', 'Agric Education']],
    10 => [['CHUKWU GRACE', 'Business Education'], ['EZEH PAUL', 'Computer and Robotics Education'], ['MBAH JOY', 'Home Economics and Hospitality Management Education']],
];
$addCandidate = $pdo->prepare('INSERT INTO candidates (position_id, name, department, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())');
foreach ($candidates as $positionId => $list) {
    foreach ($list as [$name, $dept]) {
        $addCandidate->execute([$positionId, $name, $dept]);
    }
}

$voters = [
    ['2023/123456', 'STEPHEN ANYANWU SOMTOCHUKWU', 'demo1@vesa.test', 'Computer and Robotics Education', '300 Level'],
    ['2023/123457', 'ADA OKONKWO MARY', 'demo2@vesa.test', 'Business Education', '300 Level'],
    ['2024/223344', 'IKE CHIBUZOR JOHN', 'demo3@vesa.test', 'Agric Education', '200 Level'],
];
$hash = password_hash(DEMO_PASSWORD, PASSWORD_ARGON2ID);
$addRoll = $pdo->prepare('INSERT INTO roll (matric_no, full_name, department, claimed_at, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())');
$addVoter = $pdo->prepare('INSERT INTO voters (matric_no, full_name, email, department, level, password_hash, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())');
foreach ($voters as [$matric, $name, $email, $dept, $level]) {
    $addRoll->execute([$matric, $name, $dept]);
    $addVoter->execute([$matric, $name, $email, $dept, $level, $hash]);
}

if (in_array('--registration', $argv, true)) {
    // Registration open for two days; voting not started. One unregistered student to try the form with.
    $pdo->prepare('INSERT INTO roll (matric_no, full_name, department, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())')
        ->execute(['2025/301122', 'NWANKWO CHIOMA FAITH', 'Business Education']);
    $pdo->prepare('UPDATE election_state SET phase = ? WHERE id = 1')->execute(['REGISTRATION']);
    $pdo->exec("UPDATE election_state SET reg_start = UTC_TIMESTAMP() - INTERVAL 1 DAY, reg_end = UTC_TIMESTAMP() + INTERVAL 2 DAY,
        voting_start = UTC_TIMESTAMP() + INTERVAL 3 DAY, voting_end = UTC_TIMESTAMP() + INTERVAL 3 DAY + INTERVAL 6 HOUR WHERE id = 1");
} else {
    // Open voting for two days (phases move forward one at a time, as the triggers require).
    foreach (['REGISTRATION', 'FREEZE', 'VOTING'] as $phase) {
        $pdo->prepare('UPDATE election_state SET phase = ? WHERE id = 1')->execute([$phase]);
    }
    $pdo->exec("UPDATE election_state SET reg_start = UTC_TIMESTAMP() - INTERVAL 2 DAY, reg_end = UTC_TIMESTAMP() - INTERVAL 1 DAY,
        voting_start = UTC_TIMESTAMP() - INTERVAL 10 MINUTE, voting_end = UTC_TIMESTAMP() + INTERVAL 2 DAY, counts_visible = 1 WHERE id = 1");
}

file_put_contents($envFile, "DB_NAME=" . DEMO_DB . "\nDB_USER=root\nDB_PASS=\nDB_REPORT_USER=root\nDB_REPORT_PASS=\nDB_ADMIN_USER=root\nDB_ADMIN_PASS=\nCOUNTS_MIN_BALLOTS=0\n");

echo "Demo election is live on http://localhost/vesa_voting/\n";
foreach ($voters as [$matric, $name]) {
    echo "  $matric  $name  password " . DEMO_PASSWORD . "\n";
}
echo "Login codes are saved in storage/mail/ (newest file). Stop with: php tests/demo.php --stop\n";
