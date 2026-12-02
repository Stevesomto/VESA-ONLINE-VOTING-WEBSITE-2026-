-- VESA E-Voting 2026 database schema (MariaDB 10.4+ / MySQL 8+, InnoDB, all times UTC)
-- 1. Import this file        (phpMyAdmin > Import, or: mysql -u root < database/vesa_vote_2026_db.sql)
-- 2. Import triggers.sql     (blocks tampering with ballots, receipts, audit log; locks roll/candidates at FREEZE)
-- 3. Create DB users         (database/grants.sql, or cPanel > MySQL Databases)
-- 4. Open /setup.php once to create the first admin (IT / setup) account.
-- Upgrading an existing database? Run the files in database/migrations/ instead.

CREATE DATABASE IF NOT EXISTS vesa_vote_2026_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE vesa_vote_2026_db;
-- cPanel creates databases in latin1 and refuses CREATE DATABASE, so set it here as well.
SET NAMES utf8mb4;
ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Single row. phase only moves forward, except reset/wipe which must also start a new round.
-- round is the election_id used by receipts and ballots.
CREATE TABLE IF NOT EXISTS election_state (
    id                TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    phase             ENUM('SETUP','REGISTRATION','FREEZE','VOTING','CLOSED') NOT NULL DEFAULT 'SETUP',
    round             INT UNSIGNED NOT NULL DEFAULT 1,
    reg_start         DATETIME NULL,
    reg_end           DATETIME NULL,
    voting_start      DATETIME NULL,
    voting_end        DATETIME NULL,
    voting_paused     TINYINT(1) NOT NULL DEFAULT 0,
    counts_visible    TINYINT(1) NOT NULL DEFAULT 0,
    certified_at      DATETIME NULL,
    certified_sha256  CHAR(64) NULL,
    certified_file    VARCHAR(190) NULL,
    announcement      VARCHAR(400) NOT NULL DEFAULT '',
    announcement_tone ENUM('info','warn','success') NOT NULL DEFAULT 'info',
    updated_at        DATETIME NULL
) ENGINE=InnoDB;
INSERT IGNORE INTO election_state (id) VALUES (1);

-- The official class list uploaded by the admin. claimed_at is set when a voter claims the entry.
CREATE TABLE IF NOT EXISTS roll (
    matric_no   VARCHAR(20)  NOT NULL PRIMARY KEY,
    full_name   VARCHAR(150) NOT NULL,
    department  VARCHAR(120) NULL,
    claimed_at  DATETIME     NULL,
    created_at  DATETIME     NOT NULL
) ENGINE=InnoDB;

-- Voter accounts. One per roll entry, one per email.
CREATE TABLE IF NOT EXISTS voters (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    matric_no         VARCHAR(20)  NOT NULL,
    full_name         VARCHAR(150) NOT NULL,
    email             VARCHAR(150) NOT NULL,
    department        VARCHAR(120) NOT NULL,
    level             VARCHAR(20)  NOT NULL,
    password_hash     VARCHAR(255) NOT NULL,
    email_verified_at DATETIME     NOT NULL,
    is_suspended      TINYINT(1)   NOT NULL DEFAULT 0,
    suspended_reason  VARCHAR(255) NULL,
    session_version   INT UNSIGNED NOT NULL DEFAULT 1,
    created_at        DATETIME     NOT NULL,
    last_login_at     DATETIME     NULL,
    reg_ip            VARCHAR(45)  NULL,
    reg_user_agent    VARCHAR(255) NULL,
    reg_device_hash   CHAR(64)     NULL,
    UNIQUE KEY uq_voters_matric (matric_no),
    UNIQUE KEY uq_voters_email (email),
    KEY idx_voters_reg_ip (reg_ip, created_at),
    KEY idx_voters_reg_device (reg_device_hash),
    CONSTRAINT fk_voters_roll FOREIGN KEY (matric_no) REFERENCES roll (matric_no)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS positions (
    id              TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    name            VARCHAR(80) NOT NULL,
    sort_order      TINYINT UNSIGNED NOT NULL,
    max_selections  TINYINT UNSIGNED NOT NULL DEFAULT 1,
    UNIQUE KEY uq_positions_name (name)
) ENGINE=InnoDB;

INSERT IGNORE INTO positions (id, name, sort_order) VALUES
    (1, 'President', 1),
    (2, 'Vice President', 2),
    (3, 'Secretary General', 3),
    (4, 'Assistant Secretary General', 4),
    (5, 'Financial Secretary', 5),
    (6, 'Treasurer', 6),
    (7, 'Director of Welfare', 7),
    (8, 'Director of Socials (DOS)', 8),
    (9, 'Director of Games (DOG)', 9),
    (10, 'Public Relation Officer (PRO)', 10);

CREATE TABLE IF NOT EXISTS candidates (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    position_id  TINYINT UNSIGNED NOT NULL,
    name         VARCHAR(150) NOT NULL,
    department   VARCHAR(120) NOT NULL,
    image_path   VARCHAR(255) NULL,
    created_at   DATETIME     NOT NULL,
    KEY idx_candidates_position (position_id),
    CONSTRAINT fk_candidates_position FOREIGN KEY (position_id) REFERENCES positions (id)
) ENGINE=InnoDB;

-- Who voted. The primary key makes a second vote in the same election impossible.
-- Shares no key with ballots.
CREATE TABLE IF NOT EXISTS vote_receipts (
    voter_id     INT UNSIGNED NOT NULL,
    election_id  INT UNSIGNED NOT NULL,
    voted_at     DATETIME     NOT NULL,
    device_hash  CHAR(64)     NOT NULL,
    ip_address   VARCHAR(45)  NOT NULL,
    user_agent   VARCHAR(255) NULL,
    PRIMARY KEY (voter_id, election_id),
    KEY idx_receipts_device (election_id, device_hash),
    CONSTRAINT fk_receipts_voter FOREIGN KEY (voter_id) REFERENCES voters (id)
) ENGINE=InnoDB;

-- Secret ballots: random 16-byte id, no voter id, no timestamp, no auto-increment.
-- choice: 'select' for contested positions, 'yes'/'no' for unopposed candidates.
CREATE TABLE IF NOT EXISTS ballots (
    ballot_id     BINARY(16)       NOT NULL,
    election_id   INT UNSIGNED     NOT NULL,
    position_id   TINYINT UNSIGNED NOT NULL,
    candidate_id  INT UNSIGNED     NOT NULL,
    choice        ENUM('select','yes','no') NOT NULL DEFAULT 'select',
    PRIMARY KEY (ballot_id, position_id),
    KEY idx_ballots_tally (election_id, position_id, candidate_id, choice),
    CONSTRAINT fk_ballots_position FOREIGN KEY (position_id) REFERENCES positions (id),
    CONSTRAINT fk_ballots_candidate FOREIGN KEY (candidate_id) REFERENCES candidates (id)
) ENGINE=InnoDB;

-- Cached counts, refreshed at most every COUNTS_SNAPSHOT_SECONDS from the ballots table only.
CREATE TABLE IF NOT EXISTS results_snapshot (
    id            TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    election_id   INT UNSIGNED NOT NULL,
    ballot_count  INT UNSIGNED NOT NULL,
    data          MEDIUMTEXT   NOT NULL,
    taken_at      DATETIME     NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admins (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username         VARCHAR(50)  NOT NULL,
    email            VARCHAR(150) NOT NULL,
    password_hash    VARCHAR(255) NOT NULL,
    role             ENUM('admin','election_official','electoral_chair','observer') NOT NULL,
    title            VARCHAR(80)  NOT NULL DEFAULT '',
    otp_required     TINYINT(1)   NOT NULL DEFAULT 1,
    session_version  INT UNSIGNED NOT NULL DEFAULT 1,
    created_at       DATETIME     NOT NULL,
    last_login_at    DATETIME     NULL,
    UNIQUE KEY uq_admins_username (username),
    UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB;

-- Protected actions: the admin records them, a committee member (chair or official) confirms them.
-- approved_by_1 is the confirming committee member; approved_by_2 is unused (kept for history).
CREATE TABLE IF NOT EXISTS approval_requests (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    type           ENUM('release_claim','change_email','certify_results','reset_votes','wipe_all') NOT NULL,
    matric_no      VARCHAR(20)  NULL,
    voter_id       INT UNSIGNED NULL,
    new_email      VARCHAR(150) NULL,
    reason         TEXT         NOT NULL,
    payload        TEXT         NULL,
    status         ENUM('pending','executed','rejected','failed') NOT NULL DEFAULT 'pending',
    created_by     INT UNSIGNED NOT NULL,
    created_at     DATETIME     NOT NULL,
    approved_by_1  INT UNSIGNED NULL,
    approved_at_1  DATETIME     NULL,
    approved_by_2  INT UNSIGNED NULL,
    approved_at_2  DATETIME     NULL,
    resolved_by    INT UNSIGNED NULL,
    resolved_at    DATETIME     NULL,
    result         TEXT         NULL,
    KEY idx_approvals_status (status, type),
    CONSTRAINT fk_approvals_creator FOREIGN KEY (created_by) REFERENCES admins (id)
) ENGINE=InnoDB;

CREATE OR REPLACE VIEW dispute_log AS
    SELECT * FROM approval_requests WHERE type IN ('release_claim', 'change_email');

-- One-time email codes. Only an HMAC of the code is stored.
CREATE TABLE IF NOT EXISTS otp_codes (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    purpose     ENUM('register','login','reset','admin_login') NOT NULL,
    email       VARCHAR(150) NOT NULL,
    code_hash   CHAR(64)     NOT NULL,
    payload     TEXT         NULL,
    attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at  DATETIME     NOT NULL,
    used_at     DATETIME     NULL,
    ip_address  VARCHAR(45)  NOT NULL,
    created_at  DATETIME     NOT NULL,
    KEY idx_otp_lookup (email, purpose)
) ENGINE=InnoDB;

-- Failed logins, wrong codes and sent codes, used for rate limiting and lockout.
CREATE TABLE IF NOT EXISTS security_events (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    scope       VARCHAR(30)  NOT NULL,
    identifier  VARCHAR(190) NOT NULL,
    ip_address  VARCHAR(45)  NOT NULL,
    created_at  DATETIME     NOT NULL,
    KEY idx_sec_identifier (scope, identifier, created_at),
    KEY idx_sec_ip (scope, ip_address, created_at)
) ENGINE=InnoDB;

-- Hash-chained: hash = SHA-256(prev_hash | action | actor | created_at | details | ip).
-- Verified by scripts/verify_audit_chain.php. Never contains codes, passwords or vote content.
CREATE TABLE IF NOT EXISTS audit_log (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    created_at  VARCHAR(26)  NOT NULL,
    actor       VARCHAR(100) NOT NULL,
    action      VARCHAR(80)  NOT NULL,
    details     TEXT         NOT NULL,
    ip_address  VARCHAR(45)  NOT NULL,
    prev_hash   CHAR(64)     NOT NULL,
    hash        CHAR(64)     NOT NULL,
    KEY idx_audit_action (action)
) ENGINE=InnoDB;
