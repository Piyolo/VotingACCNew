CREATE TABLE IF NOT EXISTS election_day_drafts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    target_school_year_id INT NOT NULL,
    state LONGTEXT NOT NULL,
    created_by INT NOT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY election_day_drafts_owner_updated (created_by, updated_at),
    CONSTRAINT election_day_drafts_target_year_fkey FOREIGN KEY (target_school_year_id)
        REFERENCES school_years(id),
    CONSTRAINT election_day_drafts_created_by_fkey FOREIGN KEY (created_by)
        REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
