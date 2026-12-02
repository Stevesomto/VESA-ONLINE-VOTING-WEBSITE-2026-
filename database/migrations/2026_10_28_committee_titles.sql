-- Adds a title (HOD, Chairman, Dean ...) and an email-code switch to committee accounts.
-- Run once on a database created before 28 Oct 2026 (phpMyAdmin > SQL, or mysql -u root < this file).
USE vesa_vote_2026_db;

ALTER TABLE admins
    ADD COLUMN title VARCHAR(80) NOT NULL DEFAULT '' AFTER role,
    ADD COLUMN otp_required TINYINT(1) NOT NULL DEFAULT 1 AFTER title;

-- Admin accounts always sign in with an email code.
UPDATE admins SET otp_required = 1 WHERE role = 'admin';
