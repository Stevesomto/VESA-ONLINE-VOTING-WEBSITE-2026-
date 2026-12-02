-- Students now receive only one-time codes by email; election notices appear as a banner
-- on the home page. Removes the announcement email queue. Optional: the app no longer uses
-- these tables, so an older database works without running this.
USE vesa_vote_2026_db;

DROP TABLE IF EXISTS mail_queue;
DROP TABLE IF EXISTS mail_campaigns;
ALTER TABLE election_state DROP COLUMN IF EXISTS announce_emails;
