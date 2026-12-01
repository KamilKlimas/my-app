CREATE TABLE demos (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id      BIGINT      NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    map_id       BIGINT               REFERENCES maps (id) ON DELETE RESTRICT,
    file_path    TEXT        NOT NULL UNIQUE CHECK (file_path ~ '^demos/[0-9a-f]{32}\.dem$'),
    status       VARCHAR(10) NOT NULL DEFAULT 'pending'
                             CHECK (status IN ('pending', 'processing', 'ready', 'failed')),
    progress     SMALLINT    NOT NULL DEFAULT 0 CHECK (progress BETWEEN 0 AND 100),
    error_code   VARCHAR(32) CHECK (error_code IN ('invalid_header', 'parse_error')),
    played_at    TIMESTAMPTZ,
    uploaded_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
    processed_at TIMESTAMPTZ,
    CONSTRAINT demos_failed_has_error CHECK ((status = 'failed') = (error_code IS NOT NULL)),
    CONSTRAINT demos_ready_is_parsed CHECK (
        status <> 'ready' OR (map_id IS NOT NULL AND played_at IS NOT NULL AND processed_at IS NOT NULL AND progress = 100)
    )
);

COMMENT ON COLUMN demos.user_id IS 'CASCADE: a demo means nothing without its owner, so deleting the account deletes its demos.';
COMMENT ON COLUMN demos.map_id IS 'RESTRICT: a map that demos point to cannot be deleted. NULL until the worker has read the header.';
COMMENT ON COLUMN demos.file_path IS 'Relative to the storage root: demos/<32 hex>.dem.';

CREATE INDEX demos_user_uploaded_idx ON demos (user_id, uploaded_at DESC);
CREATE INDEX demos_queue_idx ON demos (uploaded_at) WHERE status = 'pending';
