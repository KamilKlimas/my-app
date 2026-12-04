CREATE TABLE diagnosis_types (
    id        BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code      VARCHAR(32) NOT NULL UNIQUE
              CHECK (code IN ('crosshair_off', 'moving_shot', 'slow_reaction', 'flashed', 'not_visible', 'crossfire')),
    severity  SMALLINT    NOT NULL UNIQUE CHECK (severity > 0),
    trainable BOOLEAN     NOT NULL,
    threshold NUMERIC     CHECK (threshold > 0),
    unit      VARCHAR(8)  CHECK (unit IN ('deg', 'u/s', 'ms', 'enemies')),
    CONSTRAINT diagnosis_types_threshold_has_unit CHECK ((threshold IS NULL) = (unit IS NULL))
);

COMMENT ON TABLE diagnosis_types IS 'The six reasons a duel is lost. Thresholds live here, not in code, so the worker and the PHP pages read the same number (D9); change one only with a new migration that gives the reason.';
COMMENT ON COLUMN diagnosis_types.code IS 'Stable code; the translation key and DiagnosisCode in PHP follow from it.';
COMMENT ON COLUMN diagnosis_types.severity IS 'Higher wins when a duel has several diagnoses: v_death_hotspots takes the highest as the primary one. UNIQUE, so there is never a tie.';
COMMENT ON COLUMN diagnosis_types.trainable IS 'Whether this diagnosis can become a practice scenario; flashed, not_visible and crossfire are about utility or positioning, not aim.';
COMMENT ON COLUMN diagnosis_types.threshold IS 'Placeholder until tuned against hand-checked duels (T23). NULL for yes/no rules (flashed, not_visible). crossfire: enemies who hit the player with gunfire while visible, within the 1 s window fixed in the worker (CROSSFIRE_WINDOW_MS).';
COMMENT ON COLUMN diagnosis_types.unit IS 'Unit of threshold and of duel_diagnoses.measured_value; the page translates it. Set exactly when threshold is set.';

INSERT INTO diagnosis_types (code, severity, trainable, threshold, unit) VALUES
    ('not_visible',   6, false, NULL, NULL),
    ('flashed',       5, false, NULL, NULL),
    ('crossfire',     4, false, 2,    'enemies'),
    ('crosshair_off', 3, true,  8,    'deg'),
    ('slow_reaction', 2, true,  400,  'ms'),
    ('moving_shot',   1, true,  100,  'u/s');
