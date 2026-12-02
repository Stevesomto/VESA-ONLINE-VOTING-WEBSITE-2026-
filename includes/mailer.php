<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

require_once dirname(__DIR__) . '/lib/PHPMailer/Exception.php';
require_once dirname(__DIR__) . '/lib/PHPMailer/PHPMailer.php';
require_once dirname(__DIR__) . '/lib/PHPMailer/SMTP.php';

const MAIL_LOGO_CID = 'vesalogo';

function smtp_mailer(): PHPMailer
{
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = MAIL_HOST;
    $mail->Port = MAIL_PORT;
    $mail->SMTPAuth = true;
    $mail->Username = MAIL_USERNAME;
    $mail->Password = MAIL_PASSWORD;
    $mail->SMTPSecure = MAIL_ENCRYPTION === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
    $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';
    return $mail;
}

/*
 * Students receive one-time codes (registration, login, password reset) and, once per round, the
 * "voting closes soon" reminder the admin sends from the dashboard; admins receive sign-in codes.
 */
function send_mail(string $to, string $subject, string $html, string $text): bool
{
    $logoFile = dirname(__DIR__) . '/assets/img/vesa-logo.jpg';
    if (MAIL_DRIVER === 'log') {
        // Saved emails are opened locally, so point the logo at the site instead of an attachment.
        $html = str_replace('cid:' . MAIL_LOGO_CID, APP_URL . '/assets/img/vesa-logo.jpg', $html);
        if (APP_ENV === 'production') {
            error_log('MAIL_DRIVER is "log" in production; email to ' . mask_email($to) . ' was not sent.');
            return false;
        }
        if (MAIL_LOG_DELAY_MS > 0) {
            usleep(MAIL_LOG_DELAY_MS * 1000);
        }
        $dir = MAIL_LOG_DIR;
        if (!is_dir($dir . '/by_recipient')) {
            mkdir($dir . '/by_recipient', 0700, true);
        }
        $file = $dir . '/' . local_now('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.html';
        $meta = '<!-- To: ' . e($to) . ' | Subject: ' . e($subject) . ' -->' . PHP_EOL;
        // Latest email per recipient, so local testing can find a code quickly.
        file_put_contents($dir . '/by_recipient/' . sha1(strtolower($to)) . '.html', $meta . $html, LOCK_EX);
        return file_put_contents($file, $meta . $html) !== false;
    }

    if (MAIL_DRIVER === 'brevo') {
        return brevo_send($to, $subject, $html, $text);
    }

    $mail = smtp_mailer();
    try {
        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($to);
        $mail->isHTML(true);
        if (is_file($logoFile)) {
            // Embedded inline so the logo shows even when the mail app blocks remote images.
            $mail->addEmbeddedImage($logoFile, MAIL_LOGO_CID, 'vesa-logo.jpg', PHPMailer::ENCODING_BASE64, 'image/jpeg');
        }
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = $text;
        return $mail->send();
    } catch (MailException $e) {
        error_log('Mail to ' . mask_email($to) . ' failed: ' . $mail->ErrorInfo);
        return false;
    }
}

/**
 * Sends through Brevo's transactional email API over HTTPS. The sender (MAIL_FROM) must be a
 * verified sender or on a domain authenticated in Brevo. Returns [ok, error message].
 */
function brevo_request(string $to, string $subject, string $html, string $text): array
{
    return brevo_post(['to' => [['email' => $to]], 'subject' => $subject, 'htmlContent' => $html, 'textContent' => $text]);
}

function brevo_post(array $message): array
{
    // The API cannot embed attachments inline, so the logo is loaded from the site.
    $message['htmlContent'] = str_replace('cid:' . MAIL_LOGO_CID, APP_URL . '/assets/img/vesa-logo.jpg', $message['htmlContent']);
    $payload = json_encode(['sender' => ['name' => MAIL_FROM_NAME, 'email' => MAIL_FROM]] + $message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['accept: application/json', 'content-type: application/json', 'api-key: ' . BREVO_API_KEY],
    ]);
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    if ($status >= 200 && $status < 300) {
        return [true, ''];
    }
    return [false, $curlError !== '' ? "connection error: $curlError" : "HTTP $status: " . substr($body, 0, 300)];
}

function brevo_send(string $to, string $subject, string $html, string $text): bool
{
    [$ok, $error] = brevo_request($to, $subject, $html, $text);
    if (!$ok) {
        error_log('Mail to ' . mask_email($to) . ' failed (Brevo API): ' . $error);
    }
    return $ok;
}

function mail_layout(string $heading, string $bodyHtml): string
{
    $title = e(ELECTION_TITLE);
    $org = e(ORG_NAME . ' (' . ORG_SHORT . ')');
    $uni = e(UNIVERSITY);
    return <<<HTML
<!DOCTYPE html>
<html><body style="margin:0;padding:0;background:#eef4f1;font-family:Segoe UI,Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef4f1;padding:32px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 10px 30px rgba(6,78,59,.12);">
<tr><td style="background:#064e3b;background:linear-gradient(135deg,#064e3b,#047857);padding:24px 32px;color:#ffffff;">
<table role="presentation" cellpadding="0" cellspacing="0"><tr>
<td style="padding-right:16px;vertical-align:middle;"><img src="cid:vesalogo" width="64" height="64" alt="VESA" style="display:block;width:64px;height:64px;border-radius:14px;background:#ffffff;padding:4px;"></td>
<td style="vertical-align:middle;">
<div style="font-size:13px;letter-spacing:2px;text-transform:uppercase;opacity:.8;">{$title}</div>
<div style="font-size:22px;font-weight:700;margin-top:6px;">{$heading}</div>
</td></tr></table>
</td></tr>
<tr><td style="padding:28px 32px;font-size:15px;line-height:1.6;">{$bodyHtml}</td></tr>
<tr><td style="padding:18px 32px;background:#f8faf9;font-size:12px;color:#64748b;line-height:1.5;">
{$org}<br>{$uni}<br>This is an automated message. Never share your codes or password with anyone, including committee members.
</td></tr>
</table></td></tr></table>
</body></html>
HTML;
}

function send_code_email(string $to, string $name, string $purpose, string $code): bool
{
    [$subject, $heading, $intro] = match ($purpose) {
        'register' => ['Verify your VESA voter registration', 'Confirm your email', 'Use this code to finish registering as a voter.'],
        'login' => ['Your VESA voting login code', 'Your login code', 'Someone (hopefully you) is signing in to cast a vote. Enter this code to continue.'],
        'reset' => ['Reset your VESA voting password', 'Password reset code', 'Use this code to set a new password for your voter account.'],
        'admin_login' => ['VESA admin sign-in code', 'Admin sign-in code', 'Enter this code to open the VESA admin console.'],
    };
    $minutes = OTP_TTL_MINUTES;
    $safeName = e($name);
    $spaced = implode(' ', str_split($code, 3));

    $body = <<<HTML
<p style="margin:0 0 12px;">Hello {$safeName},</p>
<p style="margin:0 0 22px;">{$intro}</p>
<div style="text-align:center;margin:0 0 22px;">
<span style="display:inline-block;font-size:34px;font-weight:800;letter-spacing:10px;color:#064e3b;background:#ecfdf5;border:1px dashed #10b981;border-radius:14px;padding:14px 26px;">{$spaced}</span>
</div>
<p style="margin:0 0 8px;">The code expires in <strong>{$minutes} minutes</strong> and can only be used once.</p>
<p style="margin:0;color:#b91c1c;">If you did not request this, ignore this email and tell the electoral committee immediately.</p>
HTML;

    $text = "Hello {$name},\n\n{$intro}\n\nCode: {$code}\n\nIt expires in {$minutes} minutes. If you did not request this, tell the electoral committee immediately.";
    return send_mail($to, $subject, mail_layout($heading, $body), $text);
}

/** Sends the same message to many recipients, each in their own copy. Returns how many were accepted. */
function send_bulk_mail(array $emails, string $subject, string $html, string $text): int
{
    $sent = 0;
    if (MAIL_DRIVER !== 'brevo') {
        foreach ($emails as $to) {
            $sent += send_mail($to, $subject, $html, $text) ? 1 : 0;
        }
        return $sent;
    }
    // One API call per 100 recipients (Brevo "messageVersions"), so a few hundred emails take seconds.
    foreach (array_chunk($emails, 100) as $chunk) {
        [$ok, $error] = brevo_post([
            'subject' => $subject,
            'htmlContent' => $html,
            'textContent' => $text,
            'messageVersions' => array_map(fn (string $to): array => ['to' => [['email' => $to]]], $chunk),
        ]);
        if ($ok) {
            $sent += count($chunk);
        } else {
            error_log('Reminder to ' . count($chunk) . ' voters failed (Brevo API): ' . $error);
        }
    }
    return $sent;
}

/* --- "Voting closes soon" reminder: once per round, sent by the admin ------------------------- */

const REMINDER_WHERE = 'v.is_suspended = 0 AND NOT EXISTS (SELECT 1 FROM vote_receipts r WHERE r.voter_id = v.id AND r.election_id = ?)';

function reminder_pending_count(): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM voters v WHERE ' . REMINDER_WHERE);
    $stmt->execute([election_id()]);
    return (int) $stmt->fetchColumn();
}

/** The audit entry of this round's reminder, or null if it has not been sent. */
function reminder_sent_entry(): ?array
{
    $stmt = db('report')->prepare("SELECT created_at, actor, details FROM audit_log WHERE action = 'reminder_sent' AND details LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute(['round ' . election_id() . ':%']);
    return $stmt->fetch() ?: null;
}

/** Returns [ok, message for the admin]. */
function send_vote_reminder(array $admin): array
{
    if (!voting_open()) {
        return [false, 'The reminder can only be sent while voting is open.'];
    }
    $pdo = db();
    if ((int) $pdo->query("SELECT GET_LOCK('vesa_vote_reminder', 0)")->fetchColumn() !== 1) {
        return [false, 'The reminder is already being sent. Refresh the page in a minute.'];
    }
    try {
        if (reminder_sent_entry()) {
            return [false, 'The reminder has already been sent for this election.'];
        }
        $stmt = $pdo->prepare('SELECT v.email FROM voters v WHERE ' . REMINDER_WHERE . ' ORDER BY v.created_at, v.id LIMIT ' . max(0, REMINDER_MAX_EMAILS));
        $stmt->execute([election_id()]);
        $emails = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!$emails) {
            return [false, 'Every registered student has voted. No reminder is needed.'];
        }
        $pending = reminder_pending_count();

        $end = state()['voting_end'];
        $when = $end ? 'today at ' . fmt_dt($end, 'g:i A') : 'soon';
        $close = e($when);
        $url = e(APP_URL . '/index.php');
        $body = <<<HTML
<p style="margin:0 0 12px;">Dear VESA student,</p>
<p style="margin:0 0 18px;">Voting in the <strong>VESA Executive Election 2026</strong> closes <strong>{$close}</strong>. Our records show you registered but have <strong>not voted yet</strong>.</p>
<div style="text-align:center;margin:0 0 20px;">
<a href="{$url}" style="display:inline-block;background:#047857;color:#ffffff;text-decoration:none;font-weight:700;font-size:16px;border-radius:12px;padding:14px 30px;">Vote now</a>
</div>
<p style="margin:0 0 8px;">Log in with your <strong>matric number and password</strong>. Forgot your password? Use "Forgot Password?" on the login page.</p>
<p style="margin:0;color:#64748b;">If you have just voted, you can ignore this email.</p>
HTML;
        $text = "Dear VESA student,\n\nVoting in the VESA Executive Election 2026 closes $when. Our records show you registered but have not voted yet.\n\n"
            . 'Vote now: ' . APP_URL . "/index.php\nLog in with your matric number and password.\n\nIf you have just voted, you can ignore this email.";
        $subject = $end ? 'Voting closes at ' . fmt_dt($end, 'g:i A') . ' today: you have not voted yet' : 'Voting closes soon: you have not voted yet';

        @set_time_limit(300);
        $sent = send_bulk_mail($emails, $subject, mail_layout('Your vote is still waiting', $body), $text);
        $failed = count($emails) - $sent;
        $round = 'round ' . election_id();
        if ($sent === 0) {
            audit(admin_actor($admin), 'reminder_failed', "$round: none of " . count($emails) . ' emails were accepted');
            return [false, 'The reminder could not be sent. Check the email settings (Brevo) and try again.'];
        }
        audit(admin_actor($admin), 'reminder_sent', "$round: $sent sent" . ($failed ? ", $failed failed" : '') . "; $pending registered students had not voted");
        $skipped = $pending - count($emails);
        return [true, "Reminder sent to $sent student" . ($sent === 1 ? '' : 's') . '.'
            . ($failed ? " $failed could not be sent." : '')
            . ($skipped > 0 ? " $skipped more had not voted but were over the daily email limit." : '')];
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('vesa_vote_reminder')");
    }
}