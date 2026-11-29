SET @has_program_id := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'program_id'
);
SET @add_program_id := IF(@has_program_id = 0, 'ALTER TABLE users ADD COLUMN program_id INT NULL AFTER department', 'SELECT 1');
PREPARE add_program_id FROM @add_program_id;
EXECUTE add_program_id;
DEALLOCATE PREPARE add_program_id;

SET @has_program_index := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'users_program_id_idx'
);
SET @add_program_index := IF(@has_program_index = 0, 'ALTER TABLE users ADD KEY users_program_id_idx (program_id)', 'SELECT 1');
PREPARE add_program_index FROM @add_program_index;
EXECUTE add_program_index;
DEALLOCATE PREPARE add_program_index;

SET @has_program_fk := (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND CONSTRAINT_NAME = 'users_program_id_fkey'
);
SET @add_program_fk := IF(@has_program_fk = 0, 'ALTER TABLE users ADD CONSTRAINT users_program_id_fkey FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE RESTRICT', 'SELECT 1');
PREPARE add_program_fk FROM @add_program_fk;
EXECUTE add_program_fk;
DEALLOCATE PREPARE add_program_fk;
