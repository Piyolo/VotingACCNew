-- ============================================================
-- VOTING SYSTEM - MYSQL / MARIADB SCHEMA (XAMPP)
-- ============================================================
-- Current schema for local XAMPP development. This file is the
-- POST-migration shape: it already includes everything the three
-- school-year migrations add (school_years, users.school_year_id,
-- users.account_status, elections.target_school_year_id, the
-- widened faculty columns and candidates.department), so a fresh
-- install needs NO migrations.
--
-- Use this file for a NEW database. To bring an EXISTING database up
-- to date instead, run the migrations in order:
--     migration_schoolyear.mysql.sql
--     migration_election_target_schoolyear.mysql.sql
--     migration_faculty_full_name.mysql.sql
-- (The Postgres equivalents are the same names without .mysql.)
--
-- Includes a minimal DEMO SEED so a fresh install is immediately explorable:
--   6 faculties, 12 listed programs, 4 year levels, current 2026-2027 school year
--   1 demo student - guided-tour login: 987654321 / password123
--   1 admin       - admin panel: admin / admin123
-- database/demo_seed.php creates the optional full local election history.
--
-- Load it with:
--   C:\xampp\mysql\bin\mysql.exe -u root < schema.mysql.sql
--
-- To reset to an empty database instead, delete everything below the
-- "DEMO SEED DATA" marker near the end of this file.
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS voting_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE voting_app;

-- ============================================================
-- TABLE: activity_logs
-- ============================================================
DROP TABLE IF EXISTS election_day_drafts;
DROP TABLE IF EXISTS activity_logs;
CREATE TABLE activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_username VARCHAR(50) NULL,
    action TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_activity_logs_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: admins
-- ============================================================
DROP TABLE IF EXISTS admins;
CREATE TABLE admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    email VARCHAR(100) NULL,
    role VARCHAR(20) DEFAULT 'admin',
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    last_login DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: departments  (labelled "Faculty" throughout the UI)
-- ============================================================
-- `code` and `name` are kept as separate columns purely to avoid a
-- rename across 6+ files, but they now always hold the SAME full
-- faculty name: the admin enters one field (admin/api/settings.php
-- writes the name into both), and a rename cascades to every table
-- that references the code. See migration_faculty_full_name.mysql.sql.
DROP TABLE IF EXISTS departments;
CREATE TABLE departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(150) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    logo LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: programs  (student majors grouped under a faculty)
-- ============================================================
DROP TABLE IF EXISTS programs;
CREATE TABLE programs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    department_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    UNIQUE KEY programs_department_name_key (department_id, name),
    CONSTRAINT programs_department_id_fkey FOREIGN KEY (department_id)
        REFERENCES departments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: positions
-- ============================================================
DROP TABLE IF EXISTS positions;
CREATE TABLE positions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: school_years
-- ============================================================
-- The start year is the current calendar year: during 2026 the label is
-- 2026-2027, and January 1 advances it. Students point at the year they
-- STARTED (users.school_year_id) and their year level is derived from it.
--
-- `active_guard` + its unique index enforce "at most one active school
-- year" on engines with no partial indexes. Every inactive row
-- collapses to NULL, and NULLs are exempt from a unique constraint, so
-- any number of historical years can coexist. Postgres uses a partial
-- index instead -- see migration_schoolyear.sql.
DROP TABLE IF EXISTS school_years;
CREATE TABLE school_years (
    id INT AUTO_INCREMENT PRIMARY KEY,
    label VARCHAR(20) NOT NULL UNIQUE,
    start_year INT NOT NULL UNIQUE,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    active_guard TINYINT GENERATED ALWAYS AS (IF(is_active = 1, 1, NULL)) VIRTUAL,
    UNIQUE KEY school_years_one_active (active_guard)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: election_day_drafts
-- ============================================================
-- One incomplete Election Day setup per admin. The JSON state may contain
-- partial ballots and an incomplete schedule; it never creates votable rows.
DROP TABLE IF EXISTS election_day_drafts;
CREATE TABLE election_day_drafts (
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


-- ============================================================
-- TABLE: users
-- ============================================================
-- account_status is ADMIN-SET, not auto-derived:
--   normal                 year_level is recomputed from school_year_id
--                          on every login (the only automatic value)
--   repeating              student-managed year level
--   undergrad_repeating    student-managed year level
--   suspended_repeating    student-managed year level
--   dropped                cannot log in
--   graduated              cannot log in
-- `major` and `section` were retired in Phase 2/4 and no longer exist.
DROP TABLE IF EXISTS users;
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id VARCHAR(20) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    password VARCHAR(255) NULL,
    department VARCHAR(150) NULL,
    program_id INT NULL,
    year_level VARCHAR(20) NULL,
    has_voted INT NOT NULL DEFAULT 0,
    registration_status VARCHAR(20) DEFAULT 'unregistered',
    academic_year VARCHAR(10) NULL,
    email VARCHAR(100) NULL,
    school_year_id INT NULL,
    account_status VARCHAR(30) NOT NULL DEFAULT 'normal',
    password_reset_pending BOOLEAN NOT NULL DEFAULT 0,
    KEY users_school_year_id_idx (school_year_id),
    KEY users_program_id_idx (program_id),
    CONSTRAINT users_program_id_fkey FOREIGN KEY (program_id)
        REFERENCES programs(id) ON DELETE RESTRICT,
    CONSTRAINT users_school_year_id_fkey FOREIGN KEY (school_year_id)
        REFERENCES school_years(id),
    CONSTRAINT users_account_status_check CHECK (account_status IN (
        'normal','repeating','undergrad_repeating',
        'suspended_repeating','dropped','graduated'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: elections
-- ============================================================
-- target_school_year_id is PURELY metadata: it labels which school year
-- the election is FOR (the 🎓 SY badge). It never projects a student's
-- year level forward -- students vote as whatever level they are now.
DROP TABLE IF EXISTS elections;
CREATE TABLE elections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    type VARCHAR(10) NOT NULL,
    department VARCHAR(150) NULL,
    status VARCHAR(20) DEFAULT 'draft',
    start_date DATETIME NOT NULL,
    end_date DATETIME NOT NULL,
    results_visibility VARCHAR(20) DEFAULT 'after',
    parties_enabled TINYINT(1) DEFAULT 0,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    parties LONGTEXT NULL,
    target_school_year_id INT NULL,
    KEY elections_target_school_year_id_idx (target_school_year_id),
    KEY idx_elections_status (status),
    CONSTRAINT elections_target_school_year_id_fkey FOREIGN KEY (target_school_year_id)
        REFERENCES school_years(id),
    CONSTRAINT elections_results_visibility_check
        CHECK (results_visibility IN ('always','after','never')),
    CONSTRAINT elections_status_check
        CHECK (status IN ('draft','scheduled','upcoming','ongoing','paused','closed','ended','archived')),
    CONSTRAINT elections_type_check
        CHECK (type IN ('SSG','DSG'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: candidates
-- ============================================================
-- `course` is retained for historical rows but is no longer shown or
-- selected anywhere (removed from the UI in Phase 4). `department` is
-- a real reference to departments.code.
DROP TABLE IF EXISTS candidates;
CREATE TABLE candidates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    position_id INT NOT NULL,
    photo LONGTEXT NULL,
    course VARCHAR(100) NULL,
    candidate_year VARCHAR(20) NULL,
    platform TEXT NULL,
    party VARCHAR(100) NULL,
    name VARCHAR(100) NOT NULL,
    department VARCHAR(150) NOT NULL,
    KEY idx_candidates_position (position_id),
    CONSTRAINT candidates_position_id_fkey FOREIGN KEY (position_id)
        REFERENCES positions(id) ON DELETE CASCADE,
    CONSTRAINT candidates_department_fkey FOREIGN KEY (department)
        REFERENCES departments(code) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: election_positions
-- ============================================================
DROP TABLE IF EXISTS election_positions;
CREATE TABLE election_positions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    election_id INT NOT NULL,
    position_id INT NOT NULL,
    winner_count INT DEFAULT 1,
    candidate_limit INT NULL,
    year_restriction VARCHAR(20) NULL,
    UNIQUE KEY election_positions_election_position (election_id, position_id),
    KEY idx_election_positions_position (position_id),
    CONSTRAINT election_positions_election_id_fkey FOREIGN KEY (election_id)
        REFERENCES elections(id) ON DELETE CASCADE,
    CONSTRAINT election_positions_position_id_fkey FOREIGN KEY (position_id)
        REFERENCES positions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: login_attempts
-- ============================================================
DROP TABLE IF EXISTS login_attempts;
CREATE TABLE login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    identifier VARCHAR(150) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts_identifier_time (identifier, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: majors  (RETIRED -- kept empty and unmanaged)
-- ============================================================
-- Majors were removed in Phase 2/4. The table is intentionally left in
-- place but nothing in the application reads or writes it any more
-- (see the header comment in admin/api/settings.php). It is kept
-- rather than dropped so applying this file stays non-destructive.
DROP TABLE IF EXISTS majors;
CREATE TABLE majors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    department_code VARCHAR(20) NOT NULL,
    name VARCHAR(100) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: year_levels
-- ============================================================
-- The label source for every year-level reference in the app. The
-- POSITION of a row in `ORDER BY sort_order, name` is what matters
-- (1st, 2nd, 3rd, 4th) -- not the sort_order value itself, which may
-- start at 0 or 1 depending on how the rows were created.
DROP TABLE IF EXISTS year_levels;
CREATE TABLE year_levels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(20) NOT NULL UNIQUE,
    sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: site_settings
-- ============================================================
-- Generic key/value store. Holds the site-wide SSG logo (ssg_logo).
DROP TABLE IF EXISTS site_settings;
CREATE TABLE site_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value LONGTEXT NULL,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: vote_drafts  ("save for later" -- never counted as a vote)
-- ============================================================
DROP TABLE IF EXISTS vote_drafts;
CREATE TABLE vote_drafts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    election_id INT NOT NULL,
    selections LONGTEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY vote_drafts_user_election (user_id, election_id),
    CONSTRAINT vote_drafts_election_id_fkey FOREIGN KEY (election_id)
        REFERENCES elections(id) ON DELETE CASCADE,
    CONSTRAINT vote_drafts_user_id_fkey FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: votes
-- ============================================================
-- One row per (voter, candidate). Note the unique key is on
-- (user_id, candidate_id), NOT (user_id, position_id): the database
-- cannot stop one voter picking two different candidates for the same
-- position. That rule is enforced in vote.php, which caps selections
-- at the position's winner_count.
DROP TABLE IF EXISTS votes;
CREATE TABLE votes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    candidate_id INT NOT NULL,
    position_id INT NOT NULL,
    voted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY votes_user_candidate (user_id, candidate_id),
    KEY idx_votes_candidate (candidate_id),
    KEY idx_votes_position (position_id),
    CONSTRAINT votes_user_id_fkey FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT votes_candidate_id_fkey FOREIGN KEY (candidate_id)
        REFERENCES candidates(id) ON DELETE CASCADE,
    CONSTRAINT votes_position_id_fkey FOREIGN KEY (position_id)
        REFERENCES positions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ############################################################
-- ballot_submissions: one row per (student, election) ballot that was
-- SUBMITTED — including empty ballots (abstentions). With every position
-- now skippable, a submitted ballot can insert zero rows into `votes`,
-- so `votes` alone can no longer answer "did this student vote here?".
-- This table is the authoritative per-election lock: vote.php inserts
-- here inside the voting transaction; all already-voted detection reads
-- here. PRIMARY KEY (user_id, election_id) = at most one submission per
-- student per election, which is what makes a re-submit 409.
-- ############################################################
DROP TABLE IF EXISTS ballot_submissions;
CREATE TABLE ballot_submissions (
    user_id INT NOT NULL,
    election_id INT NOT NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, election_id),
    CONSTRAINT ballot_submissions_user_id_fkey FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT ballot_submissions_election_id_fkey FOREIGN KEY (election_id)
        REFERENCES elections(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;


-- ############################################################
-- ####################  DEMO SEED DATA  ######################
-- ###  Everything below is sample content for local dev.   ###
-- ###  Delete this section for a clean production install. ###
-- ############################################################

-- ---- Admin (login: admin / admin123) -----------------------
INSERT INTO admins (username, password_hash, email, role) VALUES
('admin', '$2y$10$MTX5RHnN2DmiKXfWfb.v2OTx1d2tUyOvmow2wJ/HHqXf2H9VjSLFm', 'admin@acc.edu.ph', 'superadmin');

-- ---- Faculties ---------------------------------------------
-- Single-field model: the admin types the full name once and it is
-- stored in BOTH `code` and `name`. The code is what users.department,
-- elections.department and candidates.department reference.
-- Seeded with the six faculties and their twelve listed degree programs.
INSERT INTO departments (id, code, name, sort_order) VALUES
(1, 'Faculty of Business and Management Education', 'Faculty of Business and Management Education', 1),
(2, 'Faculty of Criminology', 'Faculty of Criminology', 2),
(3, 'Faculty of Information and Communication Technology', 'Faculty of Information and Communication Technology', 3),
(4, 'Faculty of Nursing', 'Faculty of Nursing', 4),
(5, 'Faculty of Teacher Education', 'Faculty of Teacher Education', 5),
(6, 'Faculty of Liberal Arts', 'Faculty of Liberal Arts', 6);

INSERT INTO programs (id, department_id, name, sort_order) VALUES
(1, 1, 'BS Business Administration', 1),
(2, 1, 'BS Accountancy', 2),
(3, 1, 'BS Hospitality Management', 3),
(4, 1, 'BS Tourism Management', 4),
(5, 2, 'BS Criminology', 1),
(6, 3, 'BS Computer Science', 1),
(7, 3, 'BS Information Technology', 2),
(8, 4, 'BS Nursing', 1),
(9, 5, 'Bachelor of Secondary Education', 1),
(10, 5, 'Bachelor of Elementary Education', 2),
(11, 6, 'Bachelor of Arts in English Language', 1),
(12, 6, 'Bachelor of Arts in Political Science', 2);

-- `majors` is retired and intentionally left empty.

-- ---- Year levels -------------------------------------------
INSERT INTO year_levels (name, sort_order) VALUES
('1st Year', 1),
('2nd Year', 2),
('3rd Year', 3),
('4th Year', 4);

-- ---- Current school year -----------------------------------
-- Keep the fresh install minimal. The optional full local history is
-- created separately by database/demo_seed.php --reset-demo.
INSERT INTO school_years (id, label, start_year, is_active, sort_order, created_at) VALUES
(1, '2026-2027', 2026, 1, 2026, '2026-06-01 00:00:00');

-- ---- Demo student --------------------------------------------
-- Minimal fresh-install login: 987654321 / password123. The optional
-- full local history is created by database/demo_seed.php --reset-demo.
INSERT INTO users (
    student_id, name, password, department, program_id, year_level, has_voted,
    registration_status, academic_year, email, school_year_id, account_status
) VALUES (
    '987654321',
    'Demo Account',
    '$2y$10$xWhLKxNXXmf.r.gJcS5JLOVMrLzipDcH2DV999/koNPFhFz2q2vNC',
    'Faculty of Information and Communication Technology',
    (SELECT id FROM programs WHERE name = 'BS Information Technology'),
    '1st Year',
    0,
    'active',
    '2026-2027',
    'demo.account@acc.edu.ph',
    (SELECT id FROM school_years WHERE start_year = 2026),
    'normal'
);

-- No sample elections are seeded on a fresh install. Run
-- database/demo_seed.php --reset-demo for the optional full local history.
