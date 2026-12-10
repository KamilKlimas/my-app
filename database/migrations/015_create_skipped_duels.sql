CREATE TABLE skipped_duels (
    demo_id         BIGINT      NOT NULL REFERENCES demos (id) ON DELETE CASCADE,
    round_number    SMALLINT    NOT NULL CHECK (round_number >= 1),
    victim_steam_id BIGINT      NOT NULL,
    killer_steam_id BIGINT      NOT NULL,
    death_tick      INTEGER     NOT NULL CHECK (death_tick >= 0),
    reason          VARCHAR(16) NOT NULL CHECK (reason IN ('tick_gap', 'player_missing')),
    missing_tick    INTEGER     NOT NULL CHECK (missing_tick >= 0),
    PRIMARY KEY (demo_id, victim_steam_id, death_tick),
    CONSTRAINT skipped_duels_not_self_kill CHECK (victim_steam_id <> killer_steam_id),
    CONSTRAINT skipped_duels_missing_before_death CHECK (missing_tick <= death_tick),
    CONSTRAINT skipped_duels_victim_fk FOREIGN KEY (demo_id, victim_steam_id)
        REFERENCES demo_players (demo_id, steam_id) ON DELETE CASCADE,
    CONSTRAINT skipped_duels_killer_fk FOREIGN KEY (demo_id, killer_steam_id)
        REFERENCES demo_players (demo_id, steam_id) ON DELETE CASCADE
);

COMMENT ON TABLE skipped_duels IS 'Lost duels the worker could not measure because tick data in their window was missing. The demo still becomes ready with its other duels; these rows keep the loss visible for an expert view instead of dropping it silently (D11).';
COMMENT ON COLUMN skipped_duels.demo_id IS 'CASCADE: a skipped duel comes from the demo, like a duel.';
COMMENT ON COLUMN skipped_duels.victim_steam_id IS 'CASCADE through skipped_duels_victim_fk: the row means nothing without its player; the worker stores demo_players first.';
COMMENT ON COLUMN skipped_duels.killer_steam_id IS 'CASCADE through skipped_duels_killer_fk, for the same reasons as victim_steam_id.';
COMMENT ON COLUMN skipped_duels.reason IS 'A code translated by the page, never text. tick_gap: no player has a row on that tick (a recording hitch); player_missing: the tick exists but this player has no row.';
COMMENT ON COLUMN skipped_duels.missing_tick IS 'The first tick the measurement needed and did not find.';
