-- ============================================================
-- migration_election_target_schoolyear.sql   (PostgreSQL / Neon)
-- ============================================================
-- Phase 2 of the School Year Overhaul. This adds
-- elections.target_school_year_id so an election can declare which
-- school year it belongs to, surfaced in the UI as a "SY <label>" badge.
-- The admin chooses the current calendar school year or a saved year;
-- no future year is created automatically.
--
-- Important: this column is PURELY metadata. It labels an election;
-- it does NOT project students' year levels forward. A student votes
-- as whatever year level they currently are. Year-level tracking is
-- handled entirely by school_year_id + account_status.
--
-- Safe to run more than once. Run AFTER migration_schoolyear.sql.
-- ============================================================

BEGIN;

ALTER TABLE elections ADD COLUMN IF NOT EXISTS target_school_year_id INTEGER;

CREATE INDEX IF NOT EXISTS elections_target_school_year_id_idx
    ON elections (target_school_year_id);

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'elections_target_school_year_id_fkey'
    ) THEN
        ALTER TABLE elections ADD CONSTRAINT elections_target_school_year_id_fkey
            FOREIGN KEY (target_school_year_id) REFERENCES school_years(id);
    END IF;
END $$;

-- ------------------------------------------------------------------
-- Backfill
-- ------------------------------------------------------------------
-- Existing live elections default to the current calendar school year.
-- This backfill runs once; new elections use the admin-selected year.
--
-- Archived elections are deliberately left NULL. They are closed
-- historical records; back-dating them with a guessed target would
-- put a label on the record that was never actually chosen by an
-- admin, and results.php keeps showing archived elections as a
-- permanent public record. A missing badge on a closed election from
-- before this feature existed is the honest outcome.
DO $$
DECLARE
    current_start INTEGER;
    current_id   INTEGER;
BEGIN
    SELECT EXTRACT(YEAR FROM NOW())::INTEGER INTO current_start;

    INSERT INTO school_years (label, start_year, sort_order)
    VALUES (current_start::TEXT || '-' || (current_start + 1)::TEXT, current_start, current_start)
    ON CONFLICT (start_year) DO NOTHING;

    SELECT id INTO current_id FROM school_years WHERE start_year = current_start;

    UPDATE elections
       SET target_school_year_id = current_id
     WHERE target_school_year_id IS NULL
       AND status <> 'archived';
END $$;

COMMIT;

-- ============================================================
-- Verify:
--   SELECT e.id, e.name, e.status, sy.label
--     FROM elections e LEFT JOIN school_years sy ON sy.id = e.target_school_year_id
--    ORDER BY e.id;
-- Expect: every non-archived election points at the current-year row;
-- archived ones show a NULL label.
-- ============================================================
