<?php
declare(strict_types=1);

/*
 * One-time 6-digit codes sent by email. The pending flow (which code, which
 * email) lives in $_SESSION['otp'][$purpose]; the database only keeps an HMAC.
 * Rules: random_int, HMAC-SHA256 with APP_SECRET, 15 minute expiry, single use,
 * 5 verify attempts, max 3 sends per hour per email and per matric.
 */

function otp_hash(string $purpose, string $email, string $code): string
{
    return hash_hmac('sha256', $purpose . '|' . $email . '|' . $code, APP_SECRET);
}

/** Returns an error message when this email, matric or IP has requested too many codes. */
function otp_send_blocked(string $email, ?string $matric = null): ?string
{
    $limited = security_count('otp_send', 'email:' . $email, 60) >= OTP_MAX_SENDS_PER_HOUR
        || ($matric !== null && security_count('otp_send', 'matric:' . $matric, 60) >= OTP_MAX_SENDS_PER_HOUR)
        || security_count_ip('otp_send', 60) >= RATE_IP_OTP_PER_HOUR;
    return $limited ? 'Too many codes have been requested. Please wait an hour and try again.' : null;
}

/** Creates a code, emails it, and remembers the pending flow in the session. */
function otp_start(string $purpose, string $email, string $name, array $payload = [], ?string $matric = null): bool
{
    $pdo = db();
    $pdo->prepare('UPDATE otp_codes SET used_at = ? WHERE email = ? AND purpose = ? AND used_at IS NULL')
        ->execute([now_sql(), $email, $purpose]);

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $stmt = $pdo->prepare('INSERT INTO otp_codes (purpose, email, code_hash, payload, expires_at, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $purpose,
        $email,
        otp_hash($purpose, $email, $code),
        $payload ? json_encode($payload) : null,
        gmdate('Y-m-d H:i:s', time() + OTP_TTL_MINUTES * 60),
        client_ip(),
        now_sql(),
    ]);
    $id = (int) $pdo->lastInsertId();

    security_event('otp_send', 'email:' . $email);
    if ($matric !== null) {
        security_event('otp_send', 'matric:' . $matric);
    }

    $_SESSION['otp'][$purpose] = ['id' => $id, 'email' => $email, 'name' => $name, 'matric' => $matric, 'sent' => time()];

    return send_code_email($email, $name, $purpose, $code);
}

function otp_pending(string $purpose): ?array
{
    return $_SESSION['otp'][$purpose] ?? null;
}

function otp_resend_wait(string $purpose): int
{
    $p = otp_pending($purpose);
    return $p ? max(0, OTP_RESEND_SECONDS - (time() - $p['sent'])) : 0;
}

/**
 * Checks a code for the pending flow.
 * Returns ['ok' => true, 'payload' => array] or ['ok' => false, 'error' => string].
 */
function otp_verify(string $purpose, string $code): array
{
    $pending = otp_pending($purpose);
    if (!$pending) {
        return ['ok' => false, 'error' => 'Your verification session has expired. Please start again.'];
    }
    return otp_check($purpose, $pending, $code);
}

/**
 * Checks a code by email when the browser has lost its session (phones often drop
 * it while the student switches to the mail app). The per-code attempt limit and
 * expiry still apply because they live on the otp_codes row.
 */
function otp_verify_by_email(string $purpose, string $email, string $code): array
{
    if (security_count_ip('otp_fail', 60) >= RATE_IP_OTP_PER_HOUR) {
        return ['ok' => false, 'error' => 'Too many wrong attempts. Please wait an hour and try again.'];
    }
    $stmt = db()->prepare('SELECT id FROM otp_codes WHERE purpose = ? AND email = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1');
    $stmt->execute([$purpose, $email]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        security_event('otp_fail', $email);
        audit('email:' . mask_email($email), 'otp_failed', "$purpose: no pending code for this email");
        return ['ok' => false, 'error' => 'Incorrect or expired code. Check the email address, or fill in the registration form again to get a new code.'];
    }
    return otp_check($purpose, ['id' => (int) $id, 'email' => $email], $code);
}

function otp_check(string $purpose, array $pending, string $code): array
{
    $code = preg_replace('/\D/', '', $code);

    $pdo = db();
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM otp_codes WHERE id = ? AND purpose = ? AND email = ? FOR UPDATE');
    $stmt->execute([$pending['id'], $purpose, $pending['email']]);
    $row = $stmt->fetch();

    $fail = function (string $message, string $why) use ($pdo, $pending, $purpose): array {
        $pdo->commit();
        security_event('otp_fail', $pending['email']);
        audit(($pending['matric'] ?? null) ? 'voter:' . $pending['matric'] : 'email:' . mask_email($pending['email']), 'otp_failed', "$purpose: $why");
        return ['ok' => false, 'error' => $message];
    };

    if (!$row || $row['used_at']) {
        return $fail('Incorrect or expired code. Request a new code.', 'used or unknown');
    }
    if (utc_ts($row['expires_at']) < time()) {
        return $fail('This code has expired. Request a new code.', 'expired');
    }
    if ((int) $row['attempts'] >= OTP_MAX_ATTEMPTS) {
        return $fail('Too many wrong attempts. Request a new code.', 'locked');
    }
    if (strlen($code) !== 6 || !hash_equals($row['code_hash'], otp_hash($purpose, $pending['email'], $code))) {
        $pdo->prepare('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
        $left = OTP_MAX_ATTEMPTS - (int) $row['attempts'] - 1;
        return $fail($left > 0 ? "Incorrect code. {$left} attempt" . ($left === 1 ? '' : 's') . ' left.' : 'Too many wrong attempts. Request a new code.', 'wrong code');
    }

    $pdo->prepare('UPDATE otp_codes SET used_at = ? WHERE id = ?')->execute([now_sql(), $row['id']]);
    $pdo->commit();
    unset($_SESSION['otp'][$purpose]);

    return ['ok' => true, 'payload' => $row['payload'] ? json_decode($row['payload'], true) : []];
}

/** Handles the "send a new code" button shared by every verification page. */
function otp_resend(string $purpose): void
{
    $pending = otp_pending($purpose);
    if (!$pending) {
        return;
    }
    if (otp_resend_wait($purpose) > 0) {
        flash('error', 'Please wait a moment before requesting another code.');
        return;
    }
    if ($blocked = otp_send_blocked($pending['email'], $pending['matric'] ?? null)) {
        flash('error', $blocked);
        return;
    }
    if ($pending['id'] === 0) {
        // Password reset for an unknown email: behave exactly like a real resend.
        $_SESSION['otp'][$purpose]['sent'] = time();
        security_event('otp_send', 'email:' . $pending['email']);
        flash('success', 'A new code has been sent to ' . mask_email($pending['email']) . '.');
        return;
    }
    $stmt = db()->prepare('SELECT payload FROM otp_codes WHERE id = ? AND purpose = ? AND email = ?');
    $stmt->execute([$pending['id'], $purpose, $pending['email']]);
    $stored = $stmt->fetchColumn();
    if ($stored === false) {
        unset($_SESSION['otp'][$purpose]);
        flash('error', 'Your verification session has expired. Please start again.');
        return;
    }
    $payload = json_decode((string) $stored, true) ?: [];

    if (otp_start($purpose, $pending['email'], $pending['name'], $payload, $pending['matric'] ?? null)) {
        flash('success', 'A new code has been sent to ' . mask_email($pending['email']) . '.');
    } else {
        flash('error', 'We could not send the email right now. Please try again shortly.');
    }
}
