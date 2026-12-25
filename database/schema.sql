CREATE DATABASE IF NOT EXISTS health_planner CHARACTER SET utf8mb4;

CREATE TABLE IF NOT EXISTS health_planner.daily_logs (
    record_date VARCHAR(10) NOT NULL,
    sleep_minutes VARCHAR(5),
    water_ml VARCHAR(10),
    exercise_minutes VARCHAR(5),
    PRIMARY KEY (record_date),
    CONSTRAINT daily_logs_record_date_format CHECK (
        CASE
            WHEN CHAR_LENGTH(record_date) = 10
                AND REGEXP_LIKE(record_date, '^[1-9][0-9]{3}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$')
            THEN CAST(RIGHT(record_date, 2) AS UNSIGNED) <= DAY(LAST_DAY(CONCAT(LEFT(record_date, 7), '-01')))
            ELSE FALSE
        END = TRUE
    ),
    CONSTRAINT daily_logs_sleep_minutes_format CHECK (
        CASE
            WHEN sleep_minutes IS NULL THEN TRUE
            WHEN REGEXP_LIKE(sleep_minutes, '[^0-9]') OR CHAR_LENGTH(sleep_minutes) = 0 THEN FALSE
            ELSE CAST(sleep_minutes AS UNSIGNED) <= 65535
        END = TRUE
    ),
    CONSTRAINT daily_logs_water_ml_format CHECK (
        CASE
            WHEN water_ml IS NULL THEN TRUE
            WHEN REGEXP_LIKE(water_ml, '[^0-9]') OR CHAR_LENGTH(water_ml) = 0 THEN FALSE
            ELSE CAST(water_ml AS UNSIGNED) <= 4294967295
        END = TRUE
    ),
    CONSTRAINT daily_logs_exercise_minutes_format CHECK (
        CASE
            WHEN exercise_minutes IS NULL THEN TRUE
            WHEN REGEXP_LIKE(exercise_minutes, '[^0-9]') OR CHAR_LENGTH(exercise_minutes) = 0 THEN FALSE
            ELSE CAST(exercise_minutes AS UNSIGNED) <= 65535
        END = TRUE
    )
);
