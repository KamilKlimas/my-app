CREATE TABLE demo_players (
    demo_id     BIGINT      NOT NULL REFERENCES demos (id) ON DELETE CASCADE,
    steam_id    BIGINT      NOT NULL CHECK (steam_id BETWEEN 76561197960265729 AND 76561202255233023),
    name        VARCHAR(64) NOT NULL,
    team_number SMALLINT    NOT NULL CHECK (team_number IN (2, 3)),
    score_own   SMALLINT    NOT NULL CHECK (score_own >= 0),
    score_enemy SMALLINT    NOT NULL CHECK (score_enemy >= 0),
    PRIMARY KEY (demo_id, steam_id)
);

COMMENT ON COLUMN demo_players.demo_id IS 'CASCADE: players belong to their demo, so deleting the demo deletes its player list.';
COMMENT ON COLUMN demo_players.team_number IS 'Side at the end of the match (parse_player_info): 2 = T, 3 = CT. The side per round comes from the events.';
COMMENT ON COLUMN demo_players.score_own IS 'Rounds won by this player''s team, from the last round_end (team_rounds_total).';

ALTER TABLE demos
    ADD COLUMN tracked_steam_id BIGINT,
    ADD COLUMN rounds_played    SMALLINT CHECK (rounds_played >= 0),
    ADD COLUMN duration_seconds INTEGER  CHECK (duration_seconds >= 0),
    ADD CONSTRAINT demos_tracked_player_fk
        FOREIGN KEY (id, tracked_steam_id) REFERENCES demo_players (demo_id, steam_id)
        ON DELETE SET NULL (tracked_steam_id);

COMMENT ON COLUMN demos.tracked_steam_id IS 'SET NULL: manual override of the tracked player for this demo only (D2). NULL = use users.steam_id. The composite key makes it a player of this very demo; if that player row goes, the demo falls back to the account''s Steam ID.';
COMMENT ON COLUMN demos.rounds_played IS 'NULL until the worker has parsed the rounds (M4).';
COMMENT ON COLUMN demos.duration_seconds IS 'NULL until parsed: (last round_end tick - round_announce_match_start tick) / 64; the header carries no duration (D8).';

ALTER TABLE users
    ADD COLUMN steam_id BIGINT CHECK (steam_id IS NULL OR steam_id BETWEEN 76561197960265729 AND 76561202255233023);

COMMENT ON COLUMN users.steam_id IS 'SteamID64 the user typed, unverified and deliberately not UNIQUE (D2): claiming someone else''s ID only changes which duels of your own demos you see, and a UNIQUE key would let a squatter lock out the real owner.';
