<?php
/*
 * Application settings. Contains NO secrets: passwords and keys are read from
 * the environment / .env file (see .env.example and includes/env.php).
 */
require __DIR__ . '/env.php';

define('APP_ENV', (string) env('APP_ENV', 'production'));
define('APP_URL', rtrim((string) env('APP_URL', 'http://localhost/vesa_voting'), '/'));
define('APP_SECRET', (string) env('APP_SECRET', ''));
define('DISPLAY_TIMEZONE', (string) env('DISPLAY_TIMEZONE', 'Africa/Lagos'));
define('FORCE_HTTPS', env_bool('FORCE_HTTPS', APP_ENV === 'production'));

/* Secret folder name for the committee console, e.g. committee-947f404ca1.
   When set, admin pages only open at /<ADMIN_PATH>/admin.php; /admin.php shows Not Found. */
$adminPath = strtolower(trim((string) env('ADMIN_PATH', ''), '/ '));
define('ADMIN_PATH', preg_match('/^[a-z0-9-]{8,64}$/', $adminPath) ? $adminPath : '');
unset($adminPath);

/* Shown on the help page so students know whom to contact (phone, WhatsApp, office). */
define('COMMITTEE_CONTACT', (string) env('COMMITTEE_CONTACT', 'the VESA Electoral Committee office'));

define('ELECTION_TITLE', (string) env('ELECTION_TITLE', 'VESA Executive Election 2026'));
define('ORG_SHORT', 'VESA');
define('ORG_NAME', "Vocational and Technical Students' Association");
define('UNIVERSITY', 'University of Nigeria, Nsukka');

/* Database accounts: app (day-to-day), report (read-only scripts), admin (reset/wipe only). */
define('DB_HOST', (string) env('DB_HOST', 'localhost'));
define('DB_NAME', (string) env('DB_NAME', 'vesa_vote_2026_db'));
define('DB_USER', (string) env('DB_USER', 'root'));
define('DB_PASS', (string) env('DB_PASS', ''));
define('DB_REPORT_USER', (string) env('DB_REPORT_USER', DB_USER));
define('DB_REPORT_PASS', (string) env('DB_REPORT_PASS', DB_PASS));
define('DB_ADMIN_USER', (string) env('DB_ADMIN_USER', ''));
define('DB_ADMIN_PASS', (string) env('DB_ADMIN_PASS', ''));

define('MAIL_DRIVER', (string) env('MAIL_DRIVER', 'log'));
define('MAIL_HOST', (string) env('MAIL_HOST', ''));
define('MAIL_PORT', env_int('MAIL_PORT', 465));
define('MAIL_ENCRYPTION', (string) env('MAIL_ENCRYPTION', 'ssl'));
define('MAIL_USERNAME', (string) env('MAIL_USERNAME', ''));
define('MAIL_PASSWORD', (string) env('MAIL_PASSWORD', ''));
define('MAIL_FROM', (string) env('MAIL_FROM', 'noreply@example.com'));
define('MAIL_FROM_NAME', (string) env('MAIL_FROM_NAME', 'VESA Electoral Committee'));
/* 0 = voters log in with matric number + password only (no emailed code). Registration,
   forgot-password and admin sign-in codes are always sent. */
define('VOTER_LOGIN_OTP', env_bool('VOTER_LOGIN_OTP', true));
/* MAIL_DRIVER=brevo sends through Brevo's HTTPS API (for hosts that block outgoing SMTP). */
define('BREVO_API_KEY', (string) env('BREVO_API_KEY', ''));
/* The one-off "voting closes soon" reminder stays under Brevo's free 300 emails a day, leaving room for codes. */
define('REMINDER_MAX_EMAILS', env_int('REMINDER_MAX_EMAILS', 280));

/* Election rules */
define('MATRIC_PATTERN', (string) env('MATRIC_PATTERN', '/^\d{4}\/\d{5,6}$/'));
/* Only tokens shaped like a domain count, so a setting pasted onto the same line is ignored. */
define('ALLOWED_EMAIL_DOMAINS', array_values(array_filter(
    preg_split('/[\s,]+/', strtolower((string) env('ALLOWED_EMAIL_DOMAINS', 'unn.edu.ng,gmail.com,yahoo.com,ymail.com'))) ?: [],
    fn (string $d): bool => (bool) preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d)
)));
/* Accounts one browser/phone may register (0 = no limit). */
define('REG_MAX_PER_DEVICE', env_int('REG_MAX_PER_DEVICE', 1));
define('BLOCK_DISPOSABLE_EMAIL', env_bool('BLOCK_DISPOSABLE_EMAIL', true));
define('UNOPPOSED_MODE', env('UNOPPOSED_MODE', 'yes_no') === 'confirm' ? 'confirm' : 'yes_no');
define('COUNTS_VISIBILITY', env('COUNTS_VISIBILITY', 'public') === 'after_vote' ? 'after_vote' : 'public');
define('COUNTS_SNAPSHOT_SECONDS', max(60, min(300, env_int('COUNTS_SNAPSHOT_SECONDS', 60))));
define('COUNTS_MIN_BALLOTS', max(0, env_int('COUNTS_MIN_BALLOTS', 20)));
define('FREEZE_MIN_HOURS', env_int('FREEZE_MIN_HOURS', 12));

/* One-time codes */
define('OTP_TTL_MINUTES', 15);
define('OTP_MAX_ATTEMPTS', 5);
define('OTP_MAX_SENDS_PER_HOUR', 3);
define('OTP_RESEND_SECONDS', 60);

/* Sessions */
define('VOTER_SESSION_IDLE_MINUTES', 10);
define('VOTER_SESSION_ABSOLUTE_MINUTES', 30);
define('ADMIN_SESSION_IDLE_MINUTES', env_int('ADMIN_SESSION_IDLE_MINUTES', 15));
define('ADMIN_SESSION_ABSOLUTE_MINUTES', env_int('ADMIN_SESSION_ABSOLUTE_MINUTES', 60));
define('LOGIN_MAX_FAILURES', 5);

/* Per-IP ceilings. Generous because a campus network can share one public IP. */
define('RATE_IP_OTP_PER_HOUR', env_int('RATE_IP_OTP_PER_HOUR', 600));
define('RATE_IP_REGISTER_PER_HOUR', env_int('RATE_IP_REGISTER_PER_HOUR', 300));
define('RATE_IP_LOGIN_FAIL_15MIN', env_int('RATE_IP_LOGIN_FAIL_15MIN', 150));
define('RATE_IP_ADMIN_FAIL_15MIN', env_int('RATE_IP_ADMIN_FAIL_15MIN', 30));

/* Development-only mail log options (ignored in production). */
define('MAIL_LOG_DIR', (string) env('MAIL_LOG_DIR', dirname(__DIR__) . '/storage/mail'));
define('MAIL_LOG_DELAY_MS', env_int('MAIL_LOG_DELAY_MS', 0));

/* Audit mirror: optional append-only copy outside the web root, and/or syslog. */
define('AUDIT_MIRROR_FILE', (string) env('AUDIT_MIRROR_FILE', ''));
define('AUDIT_SYSLOG', env_bool('AUDIT_SYSLOG', false));
