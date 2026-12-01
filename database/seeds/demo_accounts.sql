INSERT INTO users (email, name, password_hash, role) VALUES
    ('nightowl@example.com', 'nightowl', '$2y$10$P127awy6qe45oy7UWf.35Oyq/7pb560HHrpA7sec2JXX84svlOSmK', 'USER'),
    ('admin@example.com',    'admin',    '$2y$10$/Kuk7i3bDqr3EibsEhtzFuO4ld60IY9TBRmGb8bOz9fMhFB7SiIcO', 'ADMIN')
ON CONFLICT ((LOWER(email))) DO NOTHING;
