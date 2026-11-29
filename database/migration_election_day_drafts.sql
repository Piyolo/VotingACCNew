BEGIN;

CREATE TABLE IF NOT EXISTS election_day_drafts (
    id                    SERIAL PRIMARY KEY,
    title                 VARCHAR(120) NOT NULL,
    target_school_year_id INTEGER NOT NULL REFERENCES school_years(id),
    state                 JSONB NOT NULL,
    created_by            INTEGER NOT NULL REFERENCES admins(id) ON DELETE CASCADE,
    created_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS election_day_drafts_owner_updated
    ON election_day_drafts (created_by, updated_at DESC);

COMMIT;
