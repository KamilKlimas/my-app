INSERT INTO users (email, name, password_hash, role) VALUES
    ('nightowl@example.com', 'nightowl', '$2y$10$P127awy6qe45oy7UWf.35Oyq/7pb560HHrpA7sec2JXX84svlOSmK', 'USER'),
    ('admin@example.com',    'admin',    '$2y$10$/Kuk7i3bDqr3EibsEhtzFuO4ld60IY9TBRmGb8bOz9fMhFB7SiIcO', 'ADMIN')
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
