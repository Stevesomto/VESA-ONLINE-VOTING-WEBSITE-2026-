<?php
/*
 * Verifies the hash-chained audit log. Exit code 0 = intact, 1 = tampering detected.
 * Usage: php scripts/verify_audit_chain.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

$result = verify_audit_chain(db('report'));
echo ($result['ok'] ? 'OK: ' : 'TAMPERING DETECTED: ') . $result['message'] . PHP_EOL;
exit($result['ok'] ? 0 : 1);
