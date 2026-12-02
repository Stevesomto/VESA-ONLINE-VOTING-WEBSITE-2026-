-- Adds the admin-controlled announcement banner shown on every voter page.
-- Run once on a database created before 31 Oct 2026.
USE vesa_vote_2026_db;

ALTER TABLE election_state
    ADD COLUMN announcement VARCHAR(400) NOT NULL DEFAULT '' AFTER certified_file,
    ADD COLUMN announcement_tone ENUM('info','warn','success') NOT NULL DEFAULT 'info' AFTER announcement;
