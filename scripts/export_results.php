<?php
/*
 * Writes the results CSV (from ballots only) to storage/exports and prints its SHA-256.
 * Certification itself happens in the admin console (two officials).
 * Usage: php scripts/export_results.php [round]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

$pdo = db('report');
$round = isset($argv[1]) ? (int) $argv[1] : (int) $pdo->query('SELECT round FROM election_state WHERE id = 1')->fetchColumn();
$export = export_results($pdo, $round);
audit('cli', 'results_exported', "{$export['file']} sha256 {$export['sha256']}");

echo "File:   {$export['path']}\n";
echo "SHA-256 {$export['sha256']}\n";
