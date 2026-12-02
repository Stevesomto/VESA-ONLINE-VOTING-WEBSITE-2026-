# VESA Online Voting System 2026

Secure online election for the executive council of the Vocational and Technical Students' Association (VESA), University of Nigeria, Nsukka. About 1,000 student voters, identified by matric number.

Plain PHP 8.2+ / MySQL or MariaDB (InnoDB) / PDO. No framework, no build step. PHPMailer 6.9.3 is vendored in `lib/PHPMailer`.

- Gap report against the security specification: [`docs/GAP_REPORT.md`](docs/GAP_REPORT.md)
- Acceptance test results: [`docs/TEST_RESULTS.md`](docs/TEST_RESULTS.md)

---

## 1. How the election works

| Phase | What happens | Enforced by |
|---|---|---|
| 1. SETUP | Admin uploads the roll (CSV) and adds candidates. | App |
| 2. REGISTRATION | Students claim their roll entry with their own email (6-digit code). Voting disabled. Recommended 24–48 h. | App + clock |
| 3. FREEZE | Registration closed. Roll, positions and candidates locked. Public verification list. Disputes handled. Recommended ≥ 12 h. | App + DB triggers |
| 4. VOTING | Each registered voter logs in (password + email code) and votes once. Counts follow the admin toggle. | App + DB triggers |
| 5. CLOSED | No new votes. The admin certifies the results and the final export is published (SHA-256). | App + DB triggers |

Phases change automatically at the scheduled times, or manually from **Election Control** (password required). **Until the first vote is cast** the admin can also move back to any earlier phase with **Go back** (the later dates are cleared so the clock doesn't move it forward again). **Once a vote exists**, phases only move forward: the database trigger `election_state_guard` refuses any backward step unless a new round is started by Reset votes / Wipe everything (admin starts, committee member confirms). All times are stored in UTC and shown in `DISPLAY_TIMEZONE` (Africa/Lagos).

### Ballot
Ten positions in hierarchy order (President → PRO), one selection each. Only positions with candidates appear. **Every position must be answered** — there is no skip. A position with a single candidate is answered **Yes or No** (`UNOPPOSED_MODE=yes_no`). The server rejects the whole ballot if anything is missing or invalid, and records nothing.

### Voting flow
Ballot → **Preview** (display only, with Edit / Confirm and Submit) → **Submit**. Submit re-validates everything from scratch, checks the ballot is exactly the one previewed in this session (HMAC), then in one transaction inserts a row in `vote_receipts` (primary key `voter_id, election_id` makes a second vote impossible) and one row per position in `ballots`. The voter sees a "vote collated" page with the time (no email is sent). Voters who have voted can still log in to a read-only page.

### Live counts
Each contestant shows **both the vote count and the percentage**, e.g. `123 (45.6%)`, plus the position total; unopposed candidates show Yes and No separately; turnout is shown on its own.
- **Admin / Electoral Chair / Official / Observer** always see **Live Standings** on the **Dashboard** (and again under **Results & Certification**) once voting has started. The voter-facing toggle does not hide counts from the committee console.
- The admin turns **Show vote counts to voters** on/off on the dashboard. That switch only controls what students see on the public results page.
- Counts are computed **only** from the `ballots` table. There is no editable counter.
- They come from a snapshot refreshed every `COUNTS_SNAPSHOT_SECONDS` (60 s), never per page load.
- Nothing is shown (to voters **or** on the dashboard Live Standings) until `COUNTS_MIN_BALLOTS` (20) ballots exist. Dashboard turnout stats still update.
- `COUNTS_VISIBILITY=public` (chosen by the committee) shows counts to everyone when the toggle is on; `after_vote` shows them only to voters who have voted.

### Suspended accounts
An Admin can suspend or unsuspend a voter from **Registered Voters**, and can bulk-suspend accounts with emails outside `ALLOWED_EMAIL_DOMAINS` (or all flagged accounts) from the dashboard, with a matching **Unsuspend all bulk-suspended** button. A second account that tries to vote on a device that already voted is suspended automatically.
- Login, registration and forgot-password look up `is_suspended` in the database. A suspended matric/email shows: **Suspended, contact the committee chairman or IT technician for assistance**.
- Suspending a signed-in voter ends their session; the next page load shows the same message.

---

## 2. Local setup (XAMPP)

1. Start **Apache** and **MySQL** in XAMPP.
2. Import the database: phpMyAdmin → **Import** (with no database selected) → `database/vesa_vote_2026_db.sql`.
3. Import the triggers: select `vesa_vote_2026_db` → **SQL** tab → paste `database/triggers.sql`, set **Delimiter** to `$$`, Go. (Command line: `mysql -u root < database/triggers.sql`.)
4. Copy `.env.example` to `.env`, set `APP_ENV=development`, `FORCE_HTTPS=0`, `MAIL_DRIVER=log`, and generate `APP_SECRET`:
   `php -r "echo bin2hex(random_bytes(32));"`
5. Open `http://localhost/vesa_voting/<ADMIN_PATH>/setup.php` once to create the **admin** (IT / setup) account (without `ADMIN_PATH` set, use `/setup.php`). The page locks itself afterwards. Upgrading an older database instead? Run the files in `database/migrations/` in date order.

Students also get a **How to Vote** guide (`help.php`, with live key dates and FAQs) and a **Privacy Notice** (`privacy.php`, Nigeria Data Protection Act 2023); both are linked in every page footer, and registration requires agreeing to the notice. After the election, use **Wipe everything** within the retention period stated in the notice (60 days after certification).
6. Sign in at `/admin.php`. In development mode emails are saved to `storage/mail/` (open the newest `.html` file for the code).

## 3. Deployment on cPanel shared hosting

1. **HTTPS**: enable AutoSSL / Let's Encrypt for the domain. `.htaccess` and `FORCE_HTTPS=1` redirect all HTTP to HTTPS; HSTS is sent on HTTPS.
2. **Upload** every file except `.env`, `tests/output`, `storage/mail/*` to `public_html` (or a subdomain folder).
3. **Secrets outside the web root**: create `vesa_vote.env` in your home folder *one level above* the website folder (e.g. `/home/USER/vesa_vote.env` when the site is in `/home/USER/public_html`). Use `.env.example` as the template with `APP_ENV=production`. Never commit it. (A `.env` inside the site folder also works and is blocked by `.htaccess`, but outside is safer.)
4. **Database** (cPanel → MySQL Databases): create the database, then three users:
   - `…_app` — privileges **SELECT, INSERT, UPDATE, DELETE, LOCK TABLES**. cPanel cannot grant per-table rights, so the triggers are what stop it modifying ballots, receipts and the audit log.
   - `…_report` — **SELECT** only (scripts).
   - `…_admin` — **ALL PRIVILEGES** (only used by "wipe everything"; leave `DB_ADMIN_USER` empty to disable wiping).
   On a VPS use `database/grants.sql` instead, which grants table-level rights (no UPDATE/DELETE on ballots, vote_receipts, audit_log).
   Edit the database name in the two SQL files if cPanel prefixes it (e.g. `user_vesa_vote_2026_db`), then import the schema and the triggers in phpMyAdmin. If the host refuses `CREATE TRIGGER`, ask support to enable the TRIGGER privilege — do not run the election without the triggers.
5. **Email (Harmonweb Professional Email)**: students only receive one-time codes (registration, login, forgot password); admins receive sign-in codes. Create `noreply@yourdomain` in the hosting email service and put its SMTP details in the env file: `MAIL_DRIVER=smtp`, the outgoing server shown in the mailbox settings as `MAIL_HOST`, port 465 + `ssl` or 587 + `tls`, the full address as `MAIL_USERNAME` **and** `MAIL_FROM`. Make sure SPF and DKIM are valid for the domain (cPanel → Email Deliverability) so codes don't land in spam, then run `php scripts/test_mail.php you@example.com`. The host allows about 100–150 emails per day: roughly one email per student per code, so spread registration over enough days and see "Email capacity" below. Any other SMTP provider (e.g. Zoho ZeptoMail, values in `.env.example`) works with the same settings.
6. **PHP settings** (cPanel → MultiPHP INI Editor): PHP 8.2+, `display_errors = Off`, `log_errors = On`, `expose_php = Off`, `session.use_strict_mode = 1`, and if allowed `disable_functions = exec,shell_exec,system,passthru,proc_open,popen`. Set `LOG_DIR` in the env file to a folder outside `public_html`.
7. **Permissions**: files 644, folders 755, `storage/` and `uploads/` writable by PHP only. The env file 600.
8. **phpMyAdmin**: only use the one inside cPanel (behind your cPanel login). Never install a public copy.
9. **Secret admin address**: set `ADMIN_PATH` in the env file (e.g. `committee-947f404ca1`; generate with `php -r "echo 'committee-' . bin2hex(random_bytes(5));"`). The committee console then opens only at `https://yourdomain/<ADMIN_PATH>/admin.php`; `/admin.php`, `/setup.php` and every other admin page return a plain 404. Share the address only with committee members. Also set `COMMITTEE_CONTACT` (shown on the help page).
10. **No cron job is needed**: the site sends no bulk email.
11. **Open `/<ADMIN_PATH>/setup.php`** once, create the admin account, then add the committee under **Committee Team**.
12. **Backups**: cPanel → Backup → download a full database backup, encrypt it (e.g. 7-Zip AES-256 with a strong passphrase) and store it off the server **before registration, before voting, and after closing**.

Not possible in application code on shared hosting (handled by the host or documented here): firewall and fail2ban, the PHP-FPM process user, keeping MySQL off the public internet (cPanel MySQL listens locally by default), off-server log shipping (optional: set `AUDIT_MIRROR_FILE` to a path outside the web root, or `AUDIT_SYSLOG=1`).

**Dependencies**: there is no Composer install, so `composer audit` does not apply; the only third-party code is PHPMailer 6.9.3 in `lib/PHPMailer`. Before launch, check https://github.com/PHPMailer/PHPMailer/security/advisories and replace it with the latest 6.x release if an advisory affects it.

## 4. Committee roles

| Role | Can | Email code at login |
|---|---|---|
| Admin (IT / setup) | Everything: roll, candidates, schedule, phases, vote-count toggle, pause, voters (suspend/unsuspend, remove registration), disputes, certification, reset/wipe, committee accounts. | Always |
| Electoral Chair | View only: dashboard and live standings, registered voters and who has voted, results and winners, candidates, audit log. | Admin's choice |
| Election Official | Same as the Electoral Chair | Admin's choice |
| Observer | Same as the Electoral Chair | Admin's choice |

Every account has a **title** set by the admin (e.g. *HOD Computer Education*, *Electoral Committee Chairman*, *Dean of Faculty*), shown in the console and the audit log.

**Protected actions** (email change, release a claim, certify results, reset votes, wipe everything) are done by the admin alone after re-entering the password, and take effect immediately (committee decision). Each one is recorded with its reason in the hash-chained audit log, which committee members can read. No code path lets anyone edit, add or delete ballots or receipts.

**Email code at login**: admin accounts always need it. For view-only accounts the admin decides with the switch in **Committee Team** (e.g. off for the HOD and Dean). Every sign-in, with or without the code, is in the audit log.

## 5. Phase runbook

**Before registration**
1. Admin creates committee accounts under **Committee Team**: title, role, and whether they need the email code.
2. Admin uploads the roll: **Student Roll → Import** a CSV with *Full Name* (surname first) and *Matric No* (any column order, header optional, extra columns ignored; download the template). The import trims, upper-cases matric numbers, rejects blanks and bad formats, reports duplicates, and runs in one transaction. The uploaded file is read from PHP's temporary file and never stored.
3. Admin adds candidates with photos (**Candidates**).
4. Admin sets the schedule (**Election Control**): registration window (24–48 h), voting window starting ≥ 12 h after registration closes.
5. Take an encrypted backup.

**REGISTRATION** — share the site link. Watch **Registered Voters** and the dashboard. Students who make mistakes can be removed by the Admin (**Remove**, reason required, only if they have not voted).

**FREEZE** (starts automatically when registration closes)
1. Announce the **Verification List** (`/verification.php`, or export the CSV from Results & Certification for notice boards). It shows matric, name and a masked email (`s***n@gmail.com`).
2. Handle disputes (section 6).
3. Take an encrypted backup.

**VOTING** (starts automatically at the voting start time)
- Turn **Show vote counts to voters** on or off from the dashboard toggle. Committee members watch **Dashboard → Live Standings** (not the Candidates page).
- Use the dashboard flagged-account tools to bulk-suspend non-allowed emails if needed; lift them together with **Unsuspend all bulk-suspended**.
- **Emails to voters** (committee decision): **one-time codes** for registration, login and forgot password, plus **one reminder per election** that the admin sends from the dashboard ("Send reminder now", best about an hour before voting closes) to registered, unsuspended students who have not voted. It is capped at `REMINDER_MAX_EMAILS` (default 280, earliest registered first) to stay inside Brevo's free 300 emails a day, goes out in batches of 100 through the Brevo API, and is recorded in the audit log, which is also what stops a second send. No announcement, confirmation or notice emails are sent. Instead the voter **home page** shows an automatic banner that follows the phase: registration opens / is open, registration closed (check the verification list), **voting has started**, **voting closes in less than … minutes** (last `CLOSING_SOON_MINUTES` = 60 minutes, telling registered students who have not voted to vote now), and voting has closed. The admin banner (Election Control → Announcement Banner) still shows on every voter page for anything else. Spread the word through class reps and WhatsApp groups as well, since students only see the banner when they open the site.
- **Email capacity** (committee decision): the hosting email allows about 100 per day, so `VOTER_LOGIN_OTP=0` on the live site: voters log in with matric number + password only (logged as "password only" in the audit log); codes are emailed only for registration, forgot password and admin sign-in. Registration needs about one email per student, so with 100/day a full class list needs many days; `MAIL_DRIVER=brevo` (free plan 300/day, HTTPS API) raises that. Trade-off: on voting day a known or shared password is enough to vote as that student; lockout, the device check, the verification list and immutable ballots remain.
- Post notices to every voter page with **Election Control → Announcement Banner** (e.g. "Voting extended by 1 hour"); remove it when no longer needed.
- Use **Pause voting** only for emergencies; it never affects cast votes.
- Watch **Integrity Checks** on the dashboard (audit chain, reconciliation) and the suspicious-device panel. A second account that votes on a device that already voted is **suspended automatically**; an Admin can lift it after checking identity. Suspended students see the suspension message if they try to log in or register again.

**CLOSED** (automatic at the end time, or **Close voting now**)
1. Run `php scripts/reconcile_votes.php` (or check the dashboard) — must say OK.
2. The admin opens **Results & Certification → Export & Certify Results** and enters the password. The CSV and its SHA-256 are written, and the results are certified and published.
3. Publish the SHA-256 on the notice board.
4. Print / **Save as PDF** the official winners report (`Print Official Winnings`), sign it.
5. Take an encrypted backup.

**Test runs**: after a rehearsal, close voting, then the admin uses **Reset votes**. This starts a new round; old ballots are archived, never deleted. **Wipe everything** (admin, password, admin DB user) empties the roll, voters, candidates and ballots for a new year; committee accounts and the audit log are kept.

## 6. Dispute runbook

A student reports that (a) someone registered with their matric number, or (b) they lost access to the registered email.

1. Verify identity **offline** using the committee's own procedure (ID card, course registration form, in person). The system never changes an email on a student's request alone.
2. The admin opens **Disputes & Approvals → Resolve a dispute**, chooses the case, enters the matric number (and the new email for case b), a reason describing how identity was verified, and the admin password.
3. The action runs immediately and both emails involved are notified:
   - *Release claim*: the impostor's account is deleted and the roll entry is freed; the real student registers again (only possible while registration is open — during FREEZE use an email change instead).
   - *Change email*: the account's email is replaced and its sessions are ended; the student uses **Forgot Password** with the new email.
4. Impossible for any voter who has already voted. Every step is in the audit log.

## 7. Scripts

Run from the site folder (cPanel → Terminal, or locally). They use the read-only report account.

| Script | Purpose |
|---|---|
| `php scripts/verify_audit_chain.php` | Recomputes every audit hash; exit 1 if any row was changed or removed |
| `php scripts/reconcile_votes.php [round]` | Receipts = complete ballot sets; position totals = receipts; snapshot = fresh count |
| `php scripts/export_results.php [round]` | Writes the results CSV to `storage/exports` and prints its SHA-256 |
| `php scripts/reset_admin_password.php [username]` | Forgotten committee password: sets a temporary password and lifts the login lock (no username lists the accounts). Change it under Committee Team after signing in |
| `php scripts/test_mail.php you@example.com` | Sends one test email through the SMTP settings and prints the mail server's replies |
| `php scripts/publish_verification_list.php` | Writes the verification list CSV (masked emails) after registration closes |

## 8. Tests

`php tests/acceptance.php` (local XAMPP, `APP_ENV=development`) builds a throwaway database `vesa_vote_2026_test`, points the site at it through `storage/testing.env` (only honoured in development), runs the spec's acceptance tests through Apache including a 1,000-voter load test, writes `docs/TEST_RESULTS.md`, then removes the test database. `--skip-load` skips the load test. Never run it on the live server.

## 9. Assumptions and deviations (recorded as the spec requires)

- **Roll columns**: full name (surname first) and matric number. Registration requires the exact matric number plus the **surname and at least one other name** (first or middle) from the roll, in any order and letter case; the student chooses their own department. Every failure (unknown, claimed, mismatched) gets **one generic error message**, so nobody can probe the roll.
- **Matric format**: `2024/123456` (4 digits, slash, 5–6 digits), `MATRIC_PATTERN`.
- **Email**: registration accepts domains in `ALLOWED_EMAIL_DOMAINS` (default `unn.edu.ng`, `gmail.com`, `yahoo.com`, `ymail.com`). Known disposable domains are also blocked (`includes/disposable_domains.php`). Accounts already registered with a non-allowed domain can be bulk-suspended from the dashboard.
- **One registration per device** by default (`REG_MAX_PER_DEVICE=1`); shared phones are flagged on the dashboard.
- **Level** is still collected at registration with the original guidance note.
- **Unopposed positions** use Yes/No; an unopposed candidate is "elected" only with more Yes than No.
- **Counts visibility** is `public` by committee decision (spec default is `after_vote`). Trade-off: students who have not voted can see the standings, which may influence them. The snapshot interval and the 20-ballot threshold limit timing inference. Switch to `after_vote` in the env file at any time.
- **Reset votes, Wipe everything and single-admin Remove registration are kept** at the committee's request. Hardening: reset/wipe need the admin password, are impossible while voting is open, are permanently logged; reset never deletes ballots (it starts a new round); wipe uses TRUNCATE through a separate admin DB account. Remove registration is only possible before the voter votes, needs a reason, and is logged. 
- **Phases can move back while no vote exists** (committee decision; the spec makes them irreversible from VOTING). Nothing worth protecting exists before the first ballot, so the admin may undo phase changes after test runs or wrong dates. As soon as the current round has one vote, the database refuses any backward move.
- **Single-admin approval** (committee decision; the spec requires two different officials): Electoral Chair, Election Official and Observer are view-only, and the admin alone carries out disputes, certification, reset and wipe after re-entering the password. Risk accepted by the committee: one compromised or dishonest admin account can change voter emails or reset an election without a second person. Mitigations: admin always signs in with an email code, every action and its reason is in the tamper-evident audit log that committee members can read, and ballots themselves can never be edited or deleted.
- **Email code for committee logins** (deviation from spec §9, committee decision): admin accounts always use it; the admin may switch it off for view-only accounts (e.g. HOD, Dean). Each sign-in records whether a code was used.
- **Second account on a device that already voted** is suspended automatically (not in the spec); only an Admin can lift it. Device = random cookie, so a determined person can clear cookies; shared networks are flagged, not blocked. Suspended matric numbers get an explicit message on login/register (committee decision for support contact), instead of the generic invalid-credentials text.
- **Committee console** (Admin, Chair, Official, Observer) sees Live Standings on the Dashboard once voting starts — same snapshot and 20-ballot threshold as voters — plus Results & Certification for reconciliation. The public counts toggle does not apply to them.
- **Admin sessions**: 15 min idle / 60 min absolute (spec gives 10/30 for voters only; configurable).
- **Registration verification** must finish while registration is open; a code entered after the deadline is refused.
- **Phase changes** happen automatically at scheduled times (logged as actor `system`) as well as manually.

## 10. Documented limitations

Coercion and vote-selling in remote voting, and compromised voter devices, cannot be fully prevented. Self-registration cannot fully prove identity; the published verification list and the dispute process exist to detect and correct impersonation. Live counts increase transparency but can influence later voters and allow timing inference; this is mitigated by the 60-second snapshot, the 20-ballot threshold and the visibility setting. Someone holding the app database password could still insert fake receipts and ballots for registered voters who have not voted (the triggers only allow it during VOTING; with no confirmation email, such a vote is noticed only if the student logs in and sees "you have voted", or through the audit log and reconciliation). On cPanel the app account cannot be restricted per table, so the triggers are the main protection.

---

This online voting system was built for the Vocational and Technical Students' Association (VESA), University of Nigeria, Nsukka, and developed by [Stephen Somtochukwu](https://stephen-somtochukwu.vercel.app/).
