CREATE TABLE IF NOT EXISTS health_planner.food_entries (
    id VARCHAR(32) PRIMARY KEY,
    owner_key VARCHAR(64) NOT NULL,
    record_date VARCHAR(10) NOT NULL,
    food_name VARCHAR(100) NOT NULL,
    grams VARCHAR(6) NOT NULL,
    kcal_per_100g VARCHAR(5) NOT NULL,
    calories VARCHAR(6) NOT NULL,
    created_at VARCHAR(26) NOT NULL,
    INDEX food_entries_day (owner_key, record_date, created_at)
);

CREATE TABLE IF NOT EXISTS health_planner.exercise_entries (
    id VARCHAR(32) PRIMARY KEY,
    owner_key VARCHAR(64) NOT NULL,
    record_date VARCHAR(10) NOT NULL,
    activity VARCHAR(100) NOT NULL,
    minutes VARCHAR(4) NOT NULL,
    weight_kg VARCHAR(5) NOT NULL,
    met VARCHAR(4) NOT NULL,
    calories VARCHAR(6) NOT NULL,
    created_at VARCHAR(26) NOT NULL,
    INDEX exercise_entries_day (owner_key, record_date, created_at)
);

CREATE TABLE IF NOT EXISTS health_planner.inquiries (
    id VARCHAR(32) PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    body VARCHAR(2000) NOT NULL,
    created_at VARCHAR(26) NOT NULL,
    INDEX inquiries_timeline (created_at, id)
);
