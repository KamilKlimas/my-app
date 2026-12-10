-- Invented SteamID64s, set only when the account is created, so clearing one on /account survives a restart.
INSERT INTO users (email, name, password_hash, role, steam_id) VALUES
    ('nightowl@example.com', 'nightowl', '$2y$10$P127awy6qe45oy7UWf.35Oyq/7pb560HHrpA7sec2JXX84svlOSmK', 'USER',  76561198000000101),
    ('admin@example.com',    'admin',    '$2y$10$/Kuk7i3bDqr3EibsEhtzFuO4ld60IY9TBRmGb8bOz9fMhFB7SiIcO', 'ADMIN', 76561198000000201)
ON CONFLICT ((LOWER(email))) DO NOTHING;

INSERT INTO demos (user_id, map_id, file_path, status, progress, error_code, played_at, uploaded_at, processed_at)
SELECT u.id, m.id, d.file_path, d.status, d.progress, d.error_code, d.played_at, d.uploaded_at, d.processed_at
FROM (VALUES
    ('nightowl@example.com', 'de_mirage',  'demos/00000000000000000000000000000001.dem', 'ready',  100, NULL,             TIMESTAMPTZ '2026-10-06 21:40+00', TIMESTAMPTZ '2026-10-07 08:00+00', TIMESTAMPTZ '2026-10-07 08:01+00'),
    ('nightowl@example.com', 'de_inferno', 'demos/00000000000000000000000000000002.dem', 'ready',  100, NULL,             TIMESTAMPTZ '2026-10-06 20:55+00', TIMESTAMPTZ '2026-10-07 08:05+00', TIMESTAMPTZ '2026-10-07 08:06+00'),
    ('nightowl@example.com', NULL,         'demos/00000000000000000000000000000003.dem', 'failed', 0,   'invalid_header', NULL::timestamptz,               TIMESTAMPTZ '2026-10-07 08:10+00', TIMESTAMPTZ '2026-10-07 08:10+00'),
    ('admin@example.com',    'de_nuke',    'demos/00000000000000000000000000000004.dem', 'ready',  100, NULL,             TIMESTAMPTZ '2026-10-04 19:30+00', TIMESTAMPTZ '2026-10-05 09:00+00', TIMESTAMPTZ '2026-10-05 09:01+00')
) AS d (email, map_name, file_path, status, progress, error_code, played_at, uploaded_at, processed_at)
JOIN users u ON LOWER(u.email) = d.email
LEFT JOIN maps m ON m.name = d.map_name
ORDER BY d.file_path
ON CONFLICT (file_path) DO NOTHING;

-- The ten players of each ready demo. team_number is the side at the end (2 = T, 3 = CT);
-- nightowl loses de_mirage 13:16 and wins de_inferno 13:9, admin wins de_nuke 13:11.
INSERT INTO demo_players (demo_id, steam_id, name, team_number, score_own, score_enemy)
SELECT dm.id, p.steam_id, p.name, p.team_number, p.score_own, p.score_enemy
FROM (VALUES
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 'nightowl', 3, 13, 16),
    ('demos/00000000000000000000000000000001.dem', 76561198000000102, 'kiwi',     3, 13, 16),
    ('demos/00000000000000000000000000000001.dem', 76561198000000103, 'borsuk',   3, 13, 16),
    ('demos/00000000000000000000000000000001.dem', 76561198000000104, 'zefir',    3, 13, 16),
    ('demos/00000000000000000000000000000001.dem', 76561198000000105, 'lynx',     3, 13, 16),
    ('demos/00000000000000000000000000000001.dem', 76561198000000111, 'vortex',   2, 16, 13),
    ('demos/00000000000000000000000000000001.dem', 76561198000000112, 'hazel',    2, 16, 13),
    ('demos/00000000000000000000000000000001.dem', 76561198000000113, 'mako',     2, 16, 13),
    ('demos/00000000000000000000000000000001.dem', 76561198000000114, 'quill',    2, 16, 13),
    ('demos/00000000000000000000000000000001.dem', 76561198000000115, 'rook',     2, 16, 13),
    ('demos/00000000000000000000000000000002.dem', 76561198000000101, 'nightowl', 2, 13, 9),
    ('demos/00000000000000000000000000000002.dem', 76561198000000102, 'kiwi',     2, 13, 9),
    ('demos/00000000000000000000000000000002.dem', 76561198000000103, 'borsuk',   2, 13, 9),
    ('demos/00000000000000000000000000000002.dem', 76561198000000104, 'zefir',    2, 13, 9),
    ('demos/00000000000000000000000000000002.dem', 76561198000000105, 'lynx',     2, 13, 9),
    ('demos/00000000000000000000000000000002.dem', 76561198000000121, 'ember',    3, 9, 13),
    ('demos/00000000000000000000000000000002.dem', 76561198000000122, 'gale',     3, 9, 13),
    ('demos/00000000000000000000000000000002.dem', 76561198000000123, 'onyx',     3, 9, 13),
    ('demos/00000000000000000000000000000002.dem', 76561198000000124, 'pike',     3, 9, 13),
    ('demos/00000000000000000000000000000002.dem', 76561198000000125, 'sable',    3, 9, 13),
    ('demos/00000000000000000000000000000004.dem', 76561198000000201, 'admin',    2, 13, 11),
    ('demos/00000000000000000000000000000004.dem', 76561198000000202, 'atlas',    2, 13, 11),
    ('demos/00000000000000000000000000000004.dem', 76561198000000203, 'birch',    2, 13, 11),
    ('demos/00000000000000000000000000000004.dem', 76561198000000204, 'cedar',    2, 13, 11),
    ('demos/00000000000000000000000000000004.dem', 76561198000000205, 'dune',     2, 13, 11),
    ('demos/00000000000000000000000000000004.dem', 76561198000000211, 'fjord',    3, 11, 13),
    ('demos/00000000000000000000000000000004.dem', 76561198000000212, 'grove',    3, 11, 13),
    ('demos/00000000000000000000000000000004.dem', 76561198000000213, 'heron',    3, 11, 13),
    ('demos/00000000000000000000000000000004.dem', 76561198000000214, 'ivy',      3, 11, 13),
    ('demos/00000000000000000000000000000004.dem', 76561198000000215, 'jade',     3, 11, 13)
) AS p (file_path, steam_id, name, team_number, score_own, score_enemy)
JOIN demos dm ON dm.file_path = p.file_path
ON CONFLICT (demo_id, steam_id) DO NOTHING;

-- Lost duels. Deaths are grouped into a few 256-unit cells so v_death_hotspots shows clusters.
-- Three de_mirage rows are deaths of nightowl's teammates: v_tracked_duels must leave them out.
-- To keep the list short, the contact position is 20 units and the spawn 140 units west of the death;
-- both stay NULL when the killer was never visible (contact_tick NULL).
INSERT INTO duels (demo_id, round_number, victim_steam_id, killer_steam_id, victim_side,
                   first_contact_tick, death_tick,
                   contact_x, contact_y, contact_z, contact_pitch, contact_yaw,
                   spawn_x, spawn_y, spawn_z, spawn_pitch, spawn_yaw,
                   killer_x, killer_y, killer_z, death_x, death_y, death_z,
                   victim_weapon, killer_weapon, crosshair_offset_deg, speed_at_shot, time_to_damage_ms,
                   flashed, enemies_involved)
SELECT dm.id, v.round_number, v.victim, v.killer, v.side,
       v.contact_tick, v.death_tick,
       CASE WHEN v.contact_tick IS NOT NULL THEN v.death_x - 20 END,
       CASE WHEN v.contact_tick IS NOT NULL THEN v.death_y END,
       CASE WHEN v.contact_tick IS NOT NULL THEN v.z END,
       v.pitch, v.yaw,
       CASE WHEN v.contact_tick IS NOT NULL THEN v.death_x - 140 END,
       CASE WHEN v.contact_tick IS NOT NULL THEN v.death_y END,
       CASE WHEN v.contact_tick IS NOT NULL THEN v.z END,
       v.pitch, v.yaw,
       v.killer_x, v.killer_y, v.z, v.death_x, v.death_y, v.z,
       v.victim_weapon, v.killer_weapon, v.offset_deg, v.speed, v.ttd_ms,
       v.flashed, v.enemies
FROM (VALUES
    -- de_mirage, nightowl (CT from round 13)
    ('demos/00000000000000000000000000000001.dem', 14, 76561198000000101, 76561198000000111, 'CT', 99620,  99660,  -380, -1150, -160, -2.5, 45.0,   -60,   -700, 'm4a1_silencer', 'ak47',          14.2, 35,   520,  false, 1),
    ('demos/00000000000000000000000000000001.dem', 16, 76561198000000101, 76561198000000112, 'CT', NULL,   113400, -350, -1200, -160, NULL, NULL,   -100,  -900, 'm4a1_silencer', 'ak47',          NULL, NULL, NULL, false, 1),
    ('demos/00000000000000000000000000000001.dem', 19, 76561198000000101, 76561198000000111, 'CT', 134020, 134070, -420, -1100, -160, 0.8,  30.0,   -50,   -650, 'm4a1_silencer', 'ak47',          11.0, 180,  610,  false, 2),
    ('demos/00000000000000000000000000000001.dem', 24, 76561198000000101, 76561198000000113, 'CT', 168500, 168540, -300, -1250, -160, -1.0, 50.0,   -20,   -800, 'famas',         'awp',           4.0,  20,   350,  false, 1),
    ('demos/00000000000000000000000000000001.dem', 27, 76561198000000101, 76561198000000115, 'CT', 189030, 189080, -1800, 300,  -160, 1.5,  90.0,   -1900, 800,  'usp_silencer',  'ak47',          6.0,  90,   380,  false, 3),
    -- de_mirage, nightowl (T in rounds 1-12)
    ('demos/00000000000000000000000000000001.dem', 3,  76561198000000101, 76561198000000114, 'T',  20010,  20060,  350,  -330,  -160, 1.2,  -170.0, -150,  -450, 'ak47',          'm4a1',          9.5,  60,   300,  false, 1),
    ('demos/00000000000000000000000000000001.dem', 5,  76561198000000101, 76561198000000115, 'T',  34480,  34520,  410,  -280,  -160, 0.0,  -175.0, -120,  -500, 'ak47',          'm4a1',          5.0,  NULL, NULL, true,  1),
    ('demos/00000000000000000000000000000001.dem', 7,  76561198000000101, 76561198000000113, 'T',  48250,  48300,  -1050, -2150, -160, -3.0, -120.0, -1300, -2500, 'ak47',         'awp',           17.5, 0,    650,  false, 1),
    ('demos/00000000000000000000000000000001.dem', 9,  76561198000000101, 76561198000000114, 'T',  62030,  62090,  300,  -400,  -160, 0.0,  -165.0, -200,  -380, 'galilar',       'm4a1',          3.1,  140,  280,  false, 1),
    ('demos/00000000000000000000000000000001.dem', 11, 76561198000000101, 76561198000000112, 'T',  NULL,   76800,  -1100, -2250, -160, NULL, NULL,  -1400, -2600, 'ak47',          'm4a1_silencer', NULL, NULL, NULL, false, 1),
    -- de_mirage, teammates (not tracked)
    ('demos/00000000000000000000000000000001.dem', 14, 76561198000000102, 76561198000000111, 'CT', 99700,  99740,  -360, -1180, -160, 0.0,  48.0,   -60,   -700, 'm4a1_silencer', 'ak47',          10.0, 50,   450,  false, 1),
    ('demos/00000000000000000000000000000001.dem', 19, 76561198000000103, 76561198000000112, 'CT', NULL,   134100, -400, -1130, -160, NULL, NULL,   -80,   -680, 'famas',         'ak47',          NULL, NULL, NULL, false, 1),
    ('demos/00000000000000000000000000000001.dem', 16, 76561198000000104, 76561198000000113, 'CT', 113450, 113500, -330, -1220, -160, 2.0,  40.0,   -30,   -820, 'm4a1_silencer', 'awp',           3.0,  30,   300,  false, 1),
    -- de_inferno, nightowl (CT in rounds 1-12, T from round 13)
    ('demos/00000000000000000000000000000002.dem', 2,  76561198000000101, 76561198000000121, 'CT', 13050,  13100,  1950, 420,   130,  -1.0, 150.0,  1700,  900,  'm4a1',          'ak47',          12.0, 40,   560,  false, 1),
    ('demos/00000000000000000000000000000002.dem', 4,  76561198000000101, 76561198000000122, 'CT', 27010,  27060,  1980, 460,   130,  0.5,  160.0,  1650,  950,  'm4a1',          'ak47',          8.5,  20,   300,  false, 2),
    ('demos/00000000000000000000000000000002.dem', 6,  76561198000000101, 76561198000000121, 'CT', NULL,   41200,  1920, 410,   130,  NULL, NULL,   1600,  1000, 'mp9',           'ak47',          NULL, NULL, NULL, false, 1),
    ('demos/00000000000000000000000000000002.dem', 10, 76561198000000101, 76561198000000123, 'CT', 69020,  69060,  2000, 440,   130,  -2.0, 145.0,  1750,  850,  'm4a1',          'galilar',       2.5,  110,  250,  false, 1),
    ('demos/00000000000000000000000000000002.dem', 14, 76561198000000101, 76561198000000124, 'T',  97030,  97070,  430,  2010,  130,  1.0,  95.0,   450,   2500, 'ak47',          'm4a1_silencer', 5.0,  0,    420,  false, 1),
    ('demos/00000000000000000000000000000002.dem', 18, 76561198000000101, 76561198000000125, 'T',  125060, 125100, 460,  2030,  130,  0.0,  100.0,  480,   2450, 'ak47',          'm4a1_silencer', 4.0,  NULL, NULL, true,  1),
    ('demos/00000000000000000000000000000002.dem', 21, 76561198000000101, 76561198000000122, 'T',  146030, 146080, -700, 1500,  130,  0.0,  10.0,   -300,  1550, 'ak47',          'awp',           3.0,  50,   200,  false, 1),
    -- de_nuke, admin (CT in rounds 1-12, T from round 13)
    ('demos/00000000000000000000000000000004.dem', 3,  76561198000000201, 76561198000000211, 'CT', 20030,  20070,  600,  -700,  -415, -1.0, 170.0,  300,   -900, 'm4a1',          'ak47',          13.0, 30,   480,  false, 1),
    ('demos/00000000000000000000000000000004.dem', 8,  76561198000000201, 76561198000000212, 'CT', NULL,   55300,  620,  -720,  -415, NULL, NULL,   200,   -1000, 'm4a1',         'ak47',          NULL, NULL, NULL, false, 1),
    ('demos/00000000000000000000000000000004.dem', 17, 76561198000000201, 76561198000000213, 'T',  118020, 118060, -400, -1500, -415, 0.0,  -30.0,  -700,  -1800, 'ak47',         'awp',           2.0,  0,    300,  false, 1),
    -- de_nuke lower level (z below maps.lower_level_max_z): the same cell as round 3, a separate hotspot (D10)
    ('demos/00000000000000000000000000000004.dem', 5,  76561198000000201, 76561198000000214, 'CT', 34050,  34090,  620,  -680,  -750, 1.0,  -160.0, 350,   -950, 'm4a1',          'ak47',          10.5, 25,   470,  false, 1),
    ('demos/00000000000000000000000000000004.dem', 11, 76561198000000201, 76561198000000215, 'CT', 76040,  76080,  580,  -740,  -750, -0.5, -170.0, 300,   -1000, 'm4a1',         'ak47',          12.5, 40,   350,  false, 1)
) AS v (file_path, round_number, victim, killer, side, contact_tick, death_tick, death_x, death_y, z, pitch, yaw,
        killer_x, killer_y, victim_weapon, killer_weapon, offset_deg, speed, ttd_ms, flashed, enemies)
JOIN demos dm ON dm.file_path = v.file_path
ON CONFLICT (demo_id, victim_steam_id, death_tick) DO NOTHING;

-- Diagnoses that follow the placeholder thresholds of migration 007 (8 deg, 400 ms, 100 u/s, 2 enemies).
-- Duels without a row here were lost without a measurable mistake.
INSERT INTO duel_diagnoses (duel_id, diagnosis_type_id, measured_value)
SELECT d.id, t.id, x.measured_value
FROM (VALUES
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 99660,  'crosshair_off', 14.2),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 99660,  'slow_reaction', 520),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 113400, 'not_visible',   NULL),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 134070, 'crossfire',     2),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 134070, 'crosshair_off', 11.0),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 134070, 'slow_reaction', 610),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 134070, 'moving_shot',   180),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 189080, 'crossfire',     3),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 20060,  'crosshair_off', 9.5),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 34520,  'flashed',       NULL),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 48300,  'crosshair_off', 17.5),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 48300,  'slow_reaction', 650),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 62090,  'moving_shot',   140),
    ('demos/00000000000000000000000000000001.dem', 76561198000000101, 76800,  'not_visible',   NULL),
    ('demos/00000000000000000000000000000001.dem', 76561198000000102, 99740,  'crosshair_off', 10.0),
    ('demos/00000000000000000000000000000001.dem', 76561198000000102, 99740,  'slow_reaction', 450),
    ('demos/00000000000000000000000000000001.dem', 76561198000000103, 134100, 'not_visible',   NULL),
    ('demos/00000000000000000000000000000002.dem', 76561198000000101, 13100,  'crosshair_off', 12.0),
    ('demos/00000000000000000000000000000002.dem', 76561198000000101, 13100,  'slow_reaction', 560),
    ('demos/00000000000000000000000000000002.dem', 76561198000000101, 27060,  'crossfire',     2),
    ('demos/00000000000000000000000000000002.dem', 76561198000000101, 27060,  'crosshair_off', 8.5),
    ('demos/00000000000000000000000000000002.dem', 76561198000000101, 41200,  'not_visible',   NULL),
    ('demos/00000000000000000000000000000002.dem', 76561198000000101, 69060,  'moving_shot',   110),
    ('demos/00000000000000000000000000000002.dem', 76561198000000101, 97070,  'slow_reaction', 420),
    ('demos/00000000000000000000000000000002.dem', 76561198000000101, 125100, 'flashed',       NULL),
    ('demos/00000000000000000000000000000004.dem', 76561198000000201, 20070,  'crosshair_off', 13.0),
    ('demos/00000000000000000000000000000004.dem', 76561198000000201, 20070,  'slow_reaction', 480),
    ('demos/00000000000000000000000000000004.dem', 76561198000000201, 55300,  'not_visible',   NULL),
    ('demos/00000000000000000000000000000004.dem', 76561198000000201, 34090,  'crosshair_off', 10.5),
    ('demos/00000000000000000000000000000004.dem', 76561198000000201, 34090,  'slow_reaction', 470),
    ('demos/00000000000000000000000000000004.dem', 76561198000000201, 76080,  'crosshair_off', 12.5)
) AS x (file_path, victim, death_tick, code, measured_value)
JOIN demos dm          ON dm.file_path = x.file_path
JOIN duels d           ON d.demo_id = dm.id AND d.victim_steam_id = x.victim AND d.death_tick = x.death_tick
JOIN diagnosis_types t ON t.code = x.code
ON CONFLICT (duel_id, diagnosis_type_id) DO NOTHING;

-- Lost duels the worker could not measure (D11): two of nightowl's on de_mirage and one of a teammate,
-- so the demo page's skipped-duels panel shows both reasons and a total larger than the own list.
INSERT INTO skipped_duels (demo_id, round_number, victim_steam_id, killer_steam_id, death_tick, reason, missing_tick)
SELECT dm.id, s.round_number, s.victim, s.killer, s.death_tick, s.reason, s.missing_tick
FROM (VALUES
    ('demos/00000000000000000000000000000001.dem', 21, 76561198000000101, 76561198000000114, 148060, 'tick_gap',       147990),
    ('demos/00000000000000000000000000000001.dem', 25, 76561198000000101, 76561198000000111, 175540, 'player_missing', 175480),
    ('demos/00000000000000000000000000000001.dem', 21, 76561198000000102, 76561198000000115, 148200, 'tick_gap',       148130)
) AS s (file_path, round_number, victim, killer, death_tick, reason, missing_tick)
JOIN demos dm ON dm.file_path = s.file_path
ON CONFLICT (demo_id, victim_steam_id, death_tick) DO NOTHING;
