<?php
/*
 * Sends one test email through the SMTP settings in the env file (e.g. Zoho) and
 * prints the conversation with the mail server, so login or "relaying" errors are visible.
 * Usage: php scripts/test_mail.php you@example.com
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\SMTP;

$to = normalize_email($argv[1] ?? '');
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php scripts/test_mail.php you@example.com\n");
    exit(1);
}
if (MAIL_DRIVER === 'brevo') {
    echo 'Brevo API, from ' . MAIL_FROM . ', key ' . (BREVO_API_KEY === '' ? 'MISSING' : 'set (' . strlen(BREVO_API_KEY) . ' characters)') . "\n";
    [$ok, $error] = brevo_request($to, 'VESA e-voting test email', '<p>If you can read this, the voting site can send email. Sent ' . e(local_now('j M Y, g:i A')) . '.</p>', 'If you can read this, the voting site can send email.');
    if (!$ok) {
        fwrite(STDERR, "Failed: $error\n");
        exit(1);
    }
    echo "Sent to $to. Check the inbox and the spam folder.\n";
    exit(0);
}
if (MAIL_DRIVER !== 'smtp') {
    fwrite(STDERR, "MAIL_DRIVER is \"" . MAIL_DRIVER . "\". Set MAIL_DRIVER=smtp or brevo in the env file to test real sending.\n");
    exit(1);
}

echo 'Server: ' . MAIL_HOST . ':' . MAIL_PORT . ' (' . MAIL_ENCRYPTION . "), login " . MAIL_USERNAME . ', from ' . MAIL_FROM . "\n\n";

$mail = smtp_mailer();
$mail->SMTPDebug = SMTP::DEBUG_SERVER;
$mail->Debugoutput = 'echo';
try {
    $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
    $mail->addAddress($to);
    $mail->Subject = 'VESA e-voting test email';
    $mail->Body = 'If you can read this, the voting site can send email. Sent ' . local_now('j M Y, g:i A') . '.';
    $mail->send();
    echo "\nSent to $to. Check the inbox and the spam folder.\n";
} catch (MailException $e) {
    fwrite(STDERR, "\nFailed: " . $mail->ErrorInfo . "\n");
    exit(1);
}
