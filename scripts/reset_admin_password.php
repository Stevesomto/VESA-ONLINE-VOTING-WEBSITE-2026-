<?php
/*
 * Resets a committee account's password when it has been forgotten.
 * Only someone with access to the server (cPanel Terminal or the local computer) can run it.
 * Usage: php scripts/reset_admin_password.php            lists the committee usernames
 *        php scripts/reset_admin_password.php USERNAME   sets a new temporary password and lifts the login lock
 * Sign in with the temporary password (plus the email code), then change it under Committee Team.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

$username = strtolower(trim($argv[1] ?? ''));
if ($username === '') {
    echo "Committee accounts:\n";
    foreach (db()->query('SELECT username, role, title, email FROM admins ORDER BY id') as $a) {
        echo "  {$a['username']}  ({$a['title']}, {$a['role']})  " . mask_email($a['email']) . "\n";
    }
    echo "Usage: php scripts/reset_admin_password.php USERNAME\n";
    exit(0);
}

$stmt = db()->prepare('SELECT * FROM admins WHERE username = ?');
$stmt->execute([$username]);
$admin = $stmt->fetch();
if (!$admin) {
    fwrite(STDERR, "No committee account called \"$username\". Run without a username to list them.\n");
    exit(1);
}

$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz';
$temporary = '';
for ($i = 0; $i < 8; $i++) {
    $temporary .= $alphabet[random_int(0, strlen($alphabet) - 1)];
}
$temporary .= '-' . random_int(1000, 9999);

db()->prepare('UPDATE admins SET password_hash = ?, session_version = session_version + 1 WHERE id = ?')
    ->execute([hash_password($temporary), $admin['id']]);
security_clear('admin_login', $username);
audit('server', 'admin_password_reset', "$username (temporary password set from the server; login lock cleared)");

echo "Password reset for {$admin['username']} ({$admin['title']}).\n";
echo "Temporary password: $temporary\n";
echo "Sign in with it" . (admin_needs_otp($admin) ? ' and the email code sent to ' . mask_email($admin['email']) : '') . ", then change it under Committee Team.\n";
