CREATE TABLE IF NOT EXISTS health_planner.users (
    id VARCHAR(12) PRIMARY KEY,
    username VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at VARCHAR(26) NOT NULL
);

CREATE TABLE IF NOT EXISTS health_planner.auth_limits (
    request_key VARCHAR(24) PRIMARY KEY,
    window_start VARCHAR(12) NOT NULL,
    attempts VARCHAR(2) NOT NULL,
    INDEX auth_limits_window (window_start)
);

ALTER TABLE health_planner.food_entries
    MODIFY owner_key VARCHAR(64) NULL,
    ADD owner_id VARCHAR(12) NULL,
    ADD INDEX food_entries_account_day (owner_id, record_date, created_at),
    ADD CONSTRAINT food_entries_account FOREIGN KEY (owner_id) REFERENCES health_planner.users(id);

ALTER TABLE health_planner.exercise_entries
    MODIFY owner_key VARCHAR(64) NULL,
    ADD owner_id VARCHAR(12) NULL,
    ADD INDEX exercise_entries_account_day (owner_id, record_date, created_at),
    ADD CONSTRAINT exercise_entries_account FOREIGN KEY (owner_id) REFERENCES health_planner.users(id);

ALTER TABLE health_planner.inquiries
    ADD owner_id VARCHAR(12) NULL,
    ADD CONSTRAINT inquiries_account FOREIGN KEY (owner_id) REFERENCES health_planner.users(id);
