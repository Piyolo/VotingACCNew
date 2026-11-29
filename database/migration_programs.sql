CREATE TABLE IF NOT EXISTS programs (
    id SERIAL PRIMARY KEY,
    department_id INTEGER NOT NULL,
    name VARCHAR(150) NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    CONSTRAINT programs_department_name_key UNIQUE (department_id, name),
    CONSTRAINT programs_department_id_fkey FOREIGN KEY (department_id)
        REFERENCES departments(id) ON DELETE RESTRICT
);
