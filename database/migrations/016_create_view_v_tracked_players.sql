CREATE VIEW v_tracked_players AS
SELECT dm.id AS demo_id,
       dm.user_id,
       me.steam_id,
       EXISTS (SELECT 1
                 FROM demo_players p
                WHERE p.demo_id = dm.id
                  AND p.steam_id = me.steam_id) AS in_demo
FROM demos dm
JOIN users u ON u.id = dm.user_id
-- The override for this demo first, then the account's Steam ID (D2).
CROSS JOIN LATERAL (SELECT COALESCE(dm.tracked_steam_id, u.steam_id) AS steam_id) me
WHERE dm.status = 'ready';

COMMENT ON VIEW v_tracked_players IS 'One row per ready demo: which player is "me" (D2), demos.tracked_steam_id, else users.steam_id. The only place of that rule; v_tracked_duels reads it, so the duel list and the page''s "Which player are you?" fallback can never disagree.';
COMMENT ON COLUMN v_tracked_players.steam_id IS 'NULL = neither an override for this demo nor a Steam ID on the account.';
COMMENT ON COLUMN v_tracked_players.in_demo IS 'false = the Steam ID is set but did not play in this demo (the page offers "Which player are you?").';

-- Same columns in the same order, as CREATE OR REPLACE requires; v_death_hotspots reads this view and stays as it is.
CREATE OR REPLACE VIEW v_tracked_duels AS
SELECT d.id,
       d.demo_id,
       d.round_number,
       d.victim_steam_id,
       d.killer_steam_id,
       d.victim_side,
       d.first_contact_tick,
       d.death_tick,
       d.contact_x,
       d.contact_y,
       d.contact_z,
       d.contact_pitch,
       d.contact_yaw,
       d.spawn_x,
       d.spawn_y,
       d.spawn_z,
       d.spawn_pitch,
       d.spawn_yaw,
       d.killer_x,
       d.killer_y,
       d.killer_z,
       d.death_x,
       d.death_y,
       d.death_z,
       d.victim_weapon,
       d.killer_weapon,
       d.crosshair_offset_deg,
       d.speed_at_shot,
       d.time_to_damage_ms,
       d.flashed,
       d.enemies_involved,
       d.trainable,
       dm.user_id,
       dm.map_id,
       dm.uploaded_at
FROM duels d
JOIN v_tracked_players tp ON tp.demo_id = d.demo_id AND tp.steam_id = d.victim_steam_id
JOIN demos dm ON dm.id = d.demo_id;

COMMENT ON VIEW v_tracked_duels IS 'The lost duels of the tracked player of every ready demo, with the owner (user_id), map and upload time. Who "me" is comes from v_tracked_players (D2); neither an override nor an account Steam ID = no rows, on purpose. Columns are listed by hand because a view freezes * at creation time.';
