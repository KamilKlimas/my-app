CREATE VIEW v_tracked_duels AS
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
JOIN demos dm ON dm.id = d.demo_id
JOIN users u  ON u.id  = dm.user_id
WHERE dm.status = 'ready'
  -- The override for this demo first, then the account's Steam ID (D2).
  AND d.victim_steam_id = COALESCE(dm.tracked_steam_id, u.steam_id);

COMMENT ON VIEW v_tracked_duels IS 'The lost duels of the tracked player of every ready demo, with the owner (user_id), map and upload time. The only place that decides who "me" is (D2): demos.tracked_steam_id, else users.steam_id. Neither set = no rows, on purpose. Columns are listed by hand because a view freezes * at creation time.';
