-- Adds announcement emails to registered voters (queue + on/off switch).
-- Run once on a database created before 31 Oct 2026.
USE vesa_vote_2026_db;

ALTER TABLE election_state
    ADD COLUMN announce_emails TINYINT(1) NOT NULL DEFAULT 1 AFTER announcement_tone;

CREATE TABLE IF NOT EXISTS mail_campaigns (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event       ENUM('reg_closed','voting_open','reminder','voting_closed','results') NOT NULL,
    round       INT UNSIGNED NOT NULL,
    subject     VARCHAR(200) NOT NULL,
    heading     VARCHAR(120) NOT NULL,
    message     TEXT         NOT NULL,
    link_url    VARCHAR(255) NOT NULL,
    link_label  VARCHAR(60)  NOT NULL,
    created_by  VARCHAR(100) NOT NULL,
    created_at  DATETIME     NOT NULL,
    UNIQUE KEY uq_campaign_event_round (event, round)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mail_queue (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    campaign_id  INT UNSIGNED NOT NULL,
    voter_id     INT UNSIGNED NOT NULL,
    email        VARCHAR(150) NOT NULL,
    name         VARCHAR(150) NOT NULL,
    status       ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_error   VARCHAR(255) NULL,
    sent_at      DATETIME NULL,
    UNIQUE KEY uq_queue_recipient (campaign_id, voter_id),
    KEY idx_queue_status (status, id),
    KEY idx_queue_sent (sent_at),
    CONSTRAINT fk_queue_campaign FOREIGN KEY (campaign_id) REFERENCES mail_campaigns (id)
) ENGINE=InnoDB;
