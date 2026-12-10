CREATE VIEW v_death_hotspots AS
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
         LIMIT 1) AS primary_code
FROM v_tracked_duels t;

COMMENT ON VIEW v_death_hotspots IS 'One row per tracked duel (v_tracked_duels) with its 256-unit grid cell and primary diagnosis (highest severity; NULL = no diagnosis). Not aggregated on purpose: the repository groups it by cell and filters by period (uploaded_at, D5), issue and side, which an aggregated view could not do afterwards (D4).';
