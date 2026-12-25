ALTER TABLE health_planner.users
    MODIFY username VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD email_verified_at VARCHAR(26) NULL,
    ADD UNIQUE INDEX users_email_unique (email),
    ADD CONSTRAINT users_verified_identity CHECK (
        (username IS NOT NULL AND email IS NULL AND email_verified_at IS NULL)
        OR (email IS NOT NULL AND email_verified_at IS NOT NULL)
    );
