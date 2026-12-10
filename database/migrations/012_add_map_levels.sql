ALTER TABLE maps
    ADD COLUMN lower_level_max_z      DOUBLE PRECISION NULL,
    ADD COLUMN lower_radar_image_path TEXT NULL,
    ADD CONSTRAINT maps_lower_image_needs_level
        CHECK (lower_radar_image_path IS NULL OR lower_level_max_z IS NOT NULL);

COMMENT ON COLUMN maps.lower_level_max_z IS 'A point with z below this is on the lower level (level 1); NULL = the map has one level (D10). de_nuke: -495, the AltitudeMax of the "lower" entry in verticalsections of resource/overviews/de_nuke.txt (inside game/csgo/pak01_dir.vpk).';
COMMENT ON COLUMN maps.lower_radar_image_path IS 'Radar image of the lower level, relative to public/; needs lower_level_max_z. Both levels share pos_x, pos_y and scale, so only the image changes.';

UPDATE maps SET lower_level_max_z = -495 WHERE name = 'de_nuke';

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
       -- A NULL limit compares as NULL, so one-level maps get 0.
       CASE WHEN t.death_z < m.lower_level_max_z THEN 1 ELSE 0 END AS level
FROM v_tracked_duels t
JOIN maps m ON m.id = t.map_id;

COMMENT ON VIEW v_death_hotspots IS 'One row per tracked duel (v_tracked_duels) with its 256-unit grid cell, map level (0 = default, 1 = lower, from death_z and maps.lower_level_max_z, D10) and primary diagnosis (highest severity; NULL = no diagnosis). Not aggregated on purpose: the repository groups it by cell and level and filters by period (uploaded_at, D5), issue and side, which an aggregated view could not do afterwards (D4).';
