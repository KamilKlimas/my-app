CREATE FUNCTION map_level(z DOUBLE PRECISION, lower_level_max_z DOUBLE PRECISION)
    RETURNS SMALLINT
    LANGUAGE sql
    IMMUTABLE
    PARALLEL SAFE
RETURN CASE WHEN z < lower_level_max_z THEN 1 ELSE 0 END;

COMMENT ON FUNCTION map_level(DOUBLE PRECISION, DOUBLE PRECISION) IS 'Map level of a point (D10): 1 = lower when z is below maps.lower_level_max_z, else 0; a NULL limit compares as NULL, so one-level maps give 0. The only home of the rule: v_death_hotspots and the radar API (PdoDuelRepository) call it, so a death is on the same level in the hotspots and on the duel radar.';

-- Same columns in the same order, as CREATE OR REPLACE requires; only the level expression now calls map_level().
CREATE OR REPLACE VIEW v_death_hotspots AS
SELECT t.id          AS duel_id,
       t.user_id,
       t.map_id,
       t.uploaded_at,
       t.victim_side AS side,
       t.trainable,
       -- 256 = HotspotGrid::CELL_SIZE in PHP (D7); change both together.
       floor(t.death_x / 256)::int AS cell_x,
       floor(t.death_y / 256)::int AS cell_y,
       t.death_x,
       t.death_y,
       -- severity is UNIQUE, so the highest one is never a tie.
       (SELECT c.code
          FROM duel_diagnoses x
          JOIN diagnosis_types c ON c.id = x.diagnosis_type_id
         WHERE x.duel_id = t.id
         ORDER BY c.severity DESC
         LIMIT 1) AS primary_code,
       map_level(t.death_z, m.lower_level_max_z)::int AS level
FROM v_tracked_duels t
JOIN maps m ON m.id = t.map_id;
