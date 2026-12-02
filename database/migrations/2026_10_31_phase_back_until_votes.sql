-- Lets the admin move the election back to an earlier phase while no votes exist.
-- Simply re-import database/triggers.sql (it drops and recreates every trigger):
--   mysql -u root vesa_vote_2026_db < database/triggers.sql
-- In phpMyAdmin: SQL tab, paste database/triggers.sql, set Delimiter to $$, Go.
SELECT 'Re-import database/triggers.sql to apply this change' AS note;
