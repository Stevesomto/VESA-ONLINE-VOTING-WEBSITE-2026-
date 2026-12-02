-- Records where each registration came from (network, browser, device) for the
-- "Suspicious registrations" report on the dashboard.
-- Run once on a database created before 6 Nov 2026.
USE vesa_vote_2026_db;

ALTER TABLE voters
    ADD COLUMN reg_ip          VARCHAR(45)  NULL AFTER last_login_at,
    ADD COLUMN reg_user_agent  VARCHAR(255) NULL AFTER reg_ip,
    ADD COLUMN reg_device_hash CHAR(64)     NULL AFTER reg_user_agent,
    ADD KEY idx_voters_reg_ip (reg_ip, created_at),
    ADD KEY idx_voters_reg_device (reg_device_hash);

-- Existing voters: take the network address from their "registered" audit entry.
UPDATE voters v
JOIN (
    SELECT SUBSTRING(actor, 7) AS matric_no, MAX(id) AS id
    FROM audit_log WHERE action = 'registered' AND actor LIKE 'voter:%' GROUP BY actor
) last_reg ON last_reg.matric_no = v.matric_no
JOIN audit_log a ON a.id = last_reg.id
SET v.reg_ip = a.ip_address
WHERE v.reg_ip IS NULL;
