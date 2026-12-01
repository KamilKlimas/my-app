ALTER TABLE demos DROP CONSTRAINT demos_error_code_check;
ALTER TABLE demos ADD CONSTRAINT demos_error_code_check
    CHECK (error_code IN ('invalid_header', 'parse_error', 'unknown_map'));

ALTER TABLE demos DROP CONSTRAINT demos_ready_is_parsed;
ALTER TABLE demos ADD CONSTRAINT demos_ready_is_parsed CHECK (
    status <> 'ready' OR (map_id IS NOT NULL AND processed_at IS NOT NULL AND progress = 100)
);

COMMENT ON COLUMN demos.played_at IS 'NULL when unknown: a CS2 demo header carries no match date, so the worker leaves it empty.';
