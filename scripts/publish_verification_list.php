<?php
/*
 * Writes the verification list (matric, full name, MASKED email or "not registered")
 * to storage/exports. Refuses to run before registration has closed.
 * Usage: php scripts/publish_verification_list.php [--force]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

$pdo = db('report');
$phase = (string) $pdo->query('SELECT phase FROM election_state WHERE id = 1')->fetchColumn();
if (array_search($phase, PHASES, true) < array_search('FREEZE', PHASES, true) && !in_array('--force', $argv, true)) {
    fwrite(STDERR, "Registration is still open (phase $phase). Publish after it closes, or pass --force.\n");
    exit(1);
}
$list = publish_verification_list($pdo);
audit('cli', 'verification_list_exported', "{$list['file']} sha256 {$list['sha256']}");

echo "File:   {$list['path']} ({$list['rows']} rows)\n";
echo "SHA-256 {$list['sha256']}\n";
