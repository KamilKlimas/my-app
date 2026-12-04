CREATE TABLE duel_diagnoses (
    duel_id           BIGINT  NOT NULL REFERENCES duels (id) ON DELETE CASCADE,
    diagnosis_type_id BIGINT  NOT NULL REFERENCES diagnosis_types (id) ON DELETE RESTRICT,
    measured_value    NUMERIC CHECK (measured_value >= 0),
    PRIMARY KEY (duel_id, diagnosis_type_id)
);

COMMENT ON TABLE duel_diagnoses IS 'Why a duel was lost: zero or more diagnoses per duel, written by the worker in the same transaction that sets the demo ready (D1).';
COMMENT ON COLUMN duel_diagnoses.duel_id IS 'CASCADE: a diagnosis means nothing without its duel.';
COMMENT ON COLUMN duel_diagnoses.diagnosis_type_id IS 'RESTRICT: a diagnosis type in use cannot be deleted.';
COMMENT ON COLUMN duel_diagnoses.measured_value IS 'In diagnosis_types.unit, shown next to the threshold ("14 deg (limit 8 deg)"). NULL exactly for types without a threshold (flashed, not_visible); a CHECK cannot look into the other table, so the worker keeps that rule.';
