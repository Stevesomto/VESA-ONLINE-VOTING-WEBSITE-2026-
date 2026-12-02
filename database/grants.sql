-- Least-privilege database users. Run as MySQL root on a VPS/dedicated server.
-- Replace the three passwords first. On cPanel shared hosting see README ("Database users on cPanel").

CREATE USER IF NOT EXISTS 'vesa_app'@'localhost' IDENTIFIED BY 'CHANGE_ME_APP';
CREATE USER IF NOT EXISTS 'vesa_report'@'localhost' IDENTIFIED BY 'CHANGE_ME_REPORT';
CREATE USER IF NOT EXISTS 'vesa_admin'@'localhost' IDENTIFIED BY 'CHANGE_ME_ADMIN';

-- App user: read everything, insert everything ...
GRANT SELECT, INSERT ON vesa_vote_2026_db.* TO 'vesa_app'@'localhost';
-- ... update/delete only where the app genuinely needs it.
GRANT UPDATE ON vesa_vote_2026_db.election_state    TO 'vesa_app'@'localhost';
GRANT UPDATE ON vesa_vote_2026_db.results_snapshot  TO 'vesa_app'@'localhost';
GRANT UPDATE ON vesa_vote_2026_db.approval_requests TO 'vesa_app'@'localhost';
GRANT UPDATE, DELETE ON vesa_vote_2026_db.roll            TO 'vesa_app'@'localhost';
GRANT UPDATE, DELETE ON vesa_vote_2026_db.voters          TO 'vesa_app'@'localhost';
GRANT UPDATE, DELETE ON vesa_vote_2026_db.candidates      TO 'vesa_app'@'localhost';
GRANT UPDATE, DELETE ON vesa_vote_2026_db.admins          TO 'vesa_app'@'localhost';
GRANT UPDATE, DELETE ON vesa_vote_2026_db.otp_codes       TO 'vesa_app'@'localhost';
GRANT UPDATE, DELETE ON vesa_vote_2026_db.security_events TO 'vesa_app'@'localhost';
-- Deliberately NOT granted: UPDATE/DELETE on ballots, vote_receipts, audit_log, positions.

-- Report user: read-only, for scripts/ (reconcile, export, verify chain, verification list).
GRANT SELECT ON vesa_vote_2026_db.* TO 'vesa_report'@'localhost';

-- Admin user: used only by the two-official "wipe everything" (TRUNCATE needs DROP).
GRANT ALL PRIVILEGES ON vesa_vote_2026_db.* TO 'vesa_admin'@'localhost';

FLUSH PRIVILEGES;
