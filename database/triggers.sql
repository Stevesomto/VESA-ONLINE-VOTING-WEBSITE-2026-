-- Tamper protection. Import AFTER vesa_vote_2026_db.sql.
-- In phpMyAdmin: select the database, open the SQL tab, paste this file and set Delimiter to $$
-- Command line: mysql -u root vesa_vote_2026_db < database/triggers.sql

USE vesa_vote_2026_db;

DROP TRIGGER IF EXISTS ballots_no_update;
DROP TRIGGER IF EXISTS ballots_no_delete;
DROP TRIGGER IF EXISTS ballots_insert_guard;
DROP TRIGGER IF EXISTS receipts_no_update;
DROP TRIGGER IF EXISTS receipts_no_delete;
DROP TRIGGER IF EXISTS receipts_insert_guard;
DROP TRIGGER IF EXISTS audit_no_update;
DROP TRIGGER IF EXISTS audit_no_delete;
DROP TRIGGER IF EXISTS roll_insert_lock;
DROP TRIGGER IF EXISTS roll_update_lock;
DROP TRIGGER IF EXISTS roll_delete_lock;
DROP TRIGGER IF EXISTS candidates_insert_lock;
DROP TRIGGER IF EXISTS candidates_update_lock;
DROP TRIGGER IF EXISTS candidates_delete_lock;
DROP TRIGGER IF EXISTS positions_insert_lock;
DROP TRIGGER IF EXISTS positions_update_lock;
DROP TRIGGER IF EXISTS positions_delete_lock;
DROP TRIGGER IF EXISTS election_state_guard;

DELIMITER $$

/* Ballots and receipts are append-only. TRUNCATE (admin DB user only, used by the
   two-official "wipe everything") is the single way to empty them. */
CREATE TRIGGER ballots_no_update BEFORE UPDATE ON ballots FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ballots are append-only'$$
CREATE TRIGGER ballots_no_delete BEFORE DELETE ON ballots FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ballots are append-only'$$
CREATE TRIGGER receipts_no_update BEFORE UPDATE ON vote_receipts FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'vote_receipts are append-only'$$
CREATE TRIGGER receipts_no_delete BEFORE DELETE ON vote_receipts FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'vote_receipts are append-only'$$
CREATE TRIGGER audit_no_update BEFORE UPDATE ON audit_log FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log is append-only'$$
CREATE TRIGGER audit_no_delete BEFORE DELETE ON audit_log FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log is append-only'$$

/* Ballots and receipts may only be written for the current round while voting is open,
   and a ballot row must name a candidate that really stands for that position. */
CREATE TRIGGER ballots_insert_guard BEFORE INSERT ON ballots FOR EACH ROW
BEGIN
    IF NOT EXISTS (SELECT 1 FROM election_state WHERE id = 1 AND phase = 'VOTING' AND voting_paused = 0 AND round = NEW.election_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ballots can only be cast while voting is open';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM candidates WHERE id = NEW.candidate_id AND position_id = NEW.position_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'candidate does not stand for this position';
    END IF;
END$$
CREATE TRIGGER receipts_insert_guard BEFORE INSERT ON vote_receipts FOR EACH ROW
BEGIN
    IF NOT EXISTS (SELECT 1 FROM election_state WHERE id = 1 AND phase = 'VOTING' AND voting_paused = 0 AND round = NEW.election_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'receipts can only be written while voting is open';
    END IF;
END$$

/* Roll, candidates and positions are frozen from FREEZE onwards.
   Only roll.claimed_at may change later (claims and approved disputes). */
CREATE TRIGGER roll_insert_lock BEFORE INSERT ON roll FOR EACH ROW
BEGIN
    IF (SELECT phase FROM election_state WHERE id = 1) NOT IN ('SETUP', 'REGISTRATION') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'the roll is locked after FREEZE';
    END IF;
END$$
CREATE TRIGGER roll_update_lock BEFORE UPDATE ON roll FOR EACH ROW
BEGIN
    IF (SELECT phase FROM election_state WHERE id = 1) NOT IN ('SETUP', 'REGISTRATION')
       AND (NEW.matric_no <> OLD.matric_no OR NEW.full_name <> OLD.full_name OR NOT (NEW.department <=> OLD.department)) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'the roll is locked after FREEZE';
    END IF;
END$$
CREATE TRIGGER roll_delete_lock BEFORE DELETE ON roll FOR EACH ROW
BEGIN
    IF (SELECT phase FROM election_state WHERE id = 1) NOT IN ('SETUP', 'REGISTRATION') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'the roll is locked after FREEZE';
    END IF;
END$$
CREATE TRIGGER candidates_insert_lock BEFORE INSERT ON candidates FOR EACH ROW
BEGIN
    IF (SELECT phase FROM election_state WHERE id = 1) NOT IN ('SETUP', 'REGISTRATION') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'candidates are locked after FREEZE';
    END IF;
END$$
CREATE TRIGGER candidates_update_lock BEFORE UPDATE ON candidates FOR EACH ROW
BEGIN
    IF (SELECT phase FROM election_state WHERE id = 1) NOT IN ('SETUP', 'REGISTRATION') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'candidates are locked after FREEZE';
    END IF;
END$$
CREATE TRIGGER candidates_delete_lock BEFORE DELETE ON candidates FOR EACH ROW
BEGIN
    IF (SELECT phase FROM election_state WHERE id = 1) NOT IN ('SETUP', 'REGISTRATION') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'candidates are locked after FREEZE';
    END IF;
END$$
CREATE TRIGGER positions_insert_lock BEFORE INSERT ON positions FOR EACH ROW
BEGIN
    IF (SELECT phase FROM election_state WHERE id = 1) NOT IN ('SETUP', 'REGISTRATION') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'positions are locked after FREEZE';
    END IF;
END$$
CREATE TRIGGER positions_update_lock BEFORE UPDATE ON positions FOR EACH ROW
BEGIN
    IF (SELECT phase FROM election_state WHERE id = 1) NOT IN ('SETUP', 'REGISTRATION') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'positions are locked after FREEZE';
    END IF;
END$$
CREATE TRIGGER positions_delete_lock BEFORE DELETE ON positions FOR EACH ROW
BEGIN
    IF (SELECT phase FROM election_state WHERE id = 1) NOT IN ('SETUP', 'REGISTRATION') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'positions are locked after FREEZE';
    END IF;
END$$

/* Phases may move back only while the current round has no votes. Once a vote exists,
   going back requires a new round (reset/wipe, confirmed by a committee member),
   so an election with votes can never be silently reopened or rewound. */
CREATE TRIGGER election_state_guard BEFORE UPDATE ON election_state FOR EACH ROW
BEGIN
    DECLARE has_votes INT DEFAULT 0;
    SELECT COUNT(*) INTO has_votes FROM vote_receipts WHERE election_id = OLD.round;
    IF FIELD(NEW.phase, 'SETUP','REGISTRATION','FREEZE','VOTING','CLOSED') < FIELD(OLD.phase, 'SETUP','REGISTRATION','FREEZE','VOTING','CLOSED')
       AND NEW.round <> OLD.round + 1 AND has_votes > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'election phase can only move forward once votes exist';
    END IF;
    IF NEW.round < OLD.round THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'election round cannot go back';
    END IF;
    IF OLD.phase IN ('VOTING', 'CLOSED') AND NEW.round = OLD.round AND has_votes > 0
       AND (NOT (NEW.voting_start <=> OLD.voting_start)) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'voting start time is locked once votes exist';
    END IF;
END$$

DELIMITER ;
