ALTER TABLE users ADD COLUMN IF NOT EXISTS program_id INTEGER;
CREATE INDEX IF NOT EXISTS users_program_id_idx ON users (program_id);

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conname = 'users_program_id_fkey' AND conrelid = 'users'::regclass
    ) THEN
        ALTER TABLE users ADD CONSTRAINT users_program_id_fkey
            FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE RESTRICT;
    END IF;
END
$$;
