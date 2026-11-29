-- ============================================================
-- migration_election_target_schoolyear.mysql.sql   (MySQL / MariaDB)
-- ============================================================
-- MariaDB counterpart of migration_election_target_schoolyear.sql.
-- Same end state and intent — see that file for the full rationale.
--
-- Safe to run more than once. Run AFTER migration_schoolyear.mysql.sql.
-- ============================================================

DROP PROCEDURE IF EXISTS voting_add_constraint_if_missing;
DELIMITER //
CREATE PROCEDURE voting_add_constraint_if_missing(
    IN table_name VARCHAR(64), IN constraint_name VARCHAR(64), IN definition TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE()
           AND TABLE_NAME = table_name
           AND CONSTRAINT_NAME = constraint_name
    ) THEN
        SET @ddl = CONCAT('ALTER TABLE `', table_name, '` ADD CONSTRAINT `', constraint_name, '` ', definition);
        PREPARE stmt FROM @ddl;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END//
DELIMITER ;

ALTER TABLE elections
    ADD COLUMN IF NOT EXISTS target_school_year_id INT NULL;

CREATE INDEX IF NOT EXISTS elections_target_school_year_id_idx
    ON elections (target_school_year_id);

CALL voting_add_constraint_if_missing(
    'elections', 'elections_target_school_year_id_fkey',
    'FOREIGN KEY (target_school_year_id) REFERENCES school_years(id)'
);

DROP PROCEDURE IF EXISTS voting_add_constraint_if_missing;

-- ------------------------------------------------------------------
-- Backfill
-- ------------------------------------------------------------------
-- Existing live elections default to the current calendar school year.
-- This backfill runs once; new elections use the admin-selected year.
--
-- Archived elections are deliberately left NULL. They are closed
-- historical records; back-dating them with a guessed target would
-- stamp a label on the record that no admin ever actually chose, and
-- results.php keeps showing archived elections as a permanent public
-- record. A missing badge on a closed election that predates this
-- feature is the honest outcome.
SET @current_start = YEAR(CURDATE());

INSERT IGNORE INTO school_years (label, start_year, sort_order)
VALUES (CONCAT(@current_start, '-', @current_start + 1), @current_start, @current_start);

UPDATE elections e
  JOIN school_years sy ON sy.start_year = @current_start
   SET e.target_school_year_id = sy.id
 WHERE e.target_school_year_id IS NULL
   AND e.status <> 'archived';

-- ============================================================
-- Verify:
--   SELECT e.id, e.name, e.status, sy.label
--     FROM elections e LEFT JOIN school_years sy ON sy.id = e.target_school_year_id
--    ORDER BY e.id;
-- ============================================================
