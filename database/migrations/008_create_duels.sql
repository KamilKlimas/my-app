CREATE TABLE duels (
    id                   BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    demo_id              BIGINT           NOT NULL REFERENCES demos (id) ON DELETE CASCADE,
    round_number         SMALLINT         NOT NULL CHECK (round_number >= 1),
    victim_steam_id      BIGINT           NOT NULL,
    killer_steam_id      BIGINT           NOT NULL,
    victim_side          VARCHAR(2)       NOT NULL CHECK (victim_side IN ('CT', 'T')),
    first_contact_tick   INTEGER          CHECK (first_contact_tick >= 0),
    death_tick           INTEGER          NOT NULL CHECK (death_tick >= 0),
    contact_x            DOUBLE PRECISION,
    contact_y            DOUBLE PRECISION,
    contact_z            DOUBLE PRECISION,
    contact_pitch        DOUBLE PRECISION CHECK (contact_pitch BETWEEN -90 AND 90),
    contact_yaw          DOUBLE PRECISION CHECK (contact_yaw BETWEEN -180 AND 180),
    spawn_x              DOUBLE PRECISION,
    spawn_y              DOUBLE PRECISION,
    spawn_z              DOUBLE PRECISION,
    spawn_pitch          DOUBLE PRECISION CHECK (spawn_pitch BETWEEN -90 AND 90),
    spawn_yaw            DOUBLE PRECISION CHECK (spawn_yaw BETWEEN -180 AND 180),
    killer_x             DOUBLE PRECISION NOT NULL,
    killer_y             DOUBLE PRECISION NOT NULL,
    killer_z             DOUBLE PRECISION NOT NULL,
    death_x              DOUBLE PRECISION NOT NULL,
    death_y              DOUBLE PRECISION NOT NULL,
    death_z              DOUBLE PRECISION NOT NULL,
    victim_weapon        VARCHAR(32)      NOT NULL,
    killer_weapon        VARCHAR(32)      NOT NULL,
    crosshair_offset_deg DOUBLE PRECISION CHECK (crosshair_offset_deg BETWEEN 0 AND 180),
    speed_at_shot        DOUBLE PRECISION CHECK (speed_at_shot >= 0),
    time_to_damage_ms    INTEGER          CHECK (time_to_damage_ms >= 0),
    flashed              BOOLEAN          NOT NULL,
    enemies_involved     SMALLINT         NOT NULL CHECK (enemies_involved >= 1),
    trainable            BOOLEAN          NOT NULL GENERATED ALWAYS AS (first_contact_tick IS NOT NULL AND NOT flashed) STORED,
    CONSTRAINT duels_not_self_kill CHECK (victim_steam_id <> killer_steam_id),
    CONSTRAINT duels_contact_before_death CHECK (first_contact_tick <= death_tick),
    CONSTRAINT duels_contact_all_or_none CHECK (
        num_nulls(first_contact_tick, contact_x, contact_y, contact_z, contact_pitch, contact_yaw,
                  spawn_x, spawn_y, spawn_z, spawn_pitch, spawn_yaw, crosshair_offset_deg) IN (0, 12)
    ),
    CONSTRAINT duels_damage_needs_contact CHECK (first_contact_tick IS NOT NULL OR time_to_damage_ms IS NULL),
    CONSTRAINT duels_one_death UNIQUE (demo_id, victim_steam_id, death_tick),
    CONSTRAINT duels_victim_fk FOREIGN KEY (demo_id, victim_steam_id)
        REFERENCES demo_players (demo_id, steam_id) ON DELETE CASCADE,
    CONSTRAINT duels_killer_fk FOREIGN KEY (demo_id, killer_steam_id)
        REFERENCES demo_players (demo_id, steam_id) ON DELETE CASCADE
);

COMMENT ON TABLE duels IS 'Lost duels of every player of a demo (D2): a death by an enemy player. Teamkills, suicides and world deaths are skipped by the worker. Which of them are "mine" is decided only in v_tracked_duels.';
COMMENT ON COLUMN duels.demo_id IS 'CASCADE: duels come from the demo, so deleting the demo deletes its duels.';
COMMENT ON COLUMN duels.victim_steam_id IS 'CASCADE through duels_victim_fk: a duel without its player means nothing. The composite key also makes the victim a player of this very demo; the worker stores demo_players before the duels.';
COMMENT ON COLUMN duels.killer_steam_id IS 'CASCADE through duels_killer_fk, for the same reasons as victim_steam_id.';
COMMENT ON COLUMN duels.victim_side IS 'The victim''s side in this round (from the death event); demo_players.team_number is only the side at the end of the match.';
COMMENT ON COLUMN duels.first_contact_tick IS 'First tick shortly before the death in which the victim saw the killer (approximate_spotted_by, D3). NULL = never visible; then contact_*, spawn_* and crosshair_offset_deg are NULL too (duels_contact_all_or_none).';
COMMENT ON COLUMN duels.spawn_x IS 'Scenario spawn: the victim''s position and view at first contact - 48 ticks (0.75 s), with spawn_y, spawn_z, spawn_pitch, spawn_yaw.';
COMMENT ON COLUMN duels.contact_yaw IS 'Degrees; the worker normalises every yaw to [-180, 180], so the CHECK holds for contact_yaw and spawn_yaw.';
COMMENT ON COLUMN duels.killer_x IS 'Killer position (feet, setpos units) at first contact, where the scenario places the bot; at the death when there was no contact, so the radar can still show the killer.';
COMMENT ON COLUMN duels.death_x IS 'Victim position at the death; v_death_hotspots puts it into a 256-unit grid cell.';
COMMENT ON COLUMN duels.victim_weapon IS 'Item name without the weapon_ prefix, as player_death gives it (ak47); the same form in killer_weapon.';
COMMENT ON COLUMN duels.crosshair_offset_deg IS 'At first contact: angle between the victim''s view and the line from the eyes to the killer''s head.';
COMMENT ON COLUMN duels.speed_at_shot IS 'Highest horizontal speed (u/s) at any of the victim''s shots during the duel. NULL = the victim did not shoot.';
COMMENT ON COLUMN duels.time_to_damage_ms IS 'From first contact to the victim''s first damage on the killer. NULL = never hit (always NULL without contact).';
COMMENT ON COLUMN duels.enemies_involved IS 'Enemies who damaged the victim in the last 2 s before the death; at least the killer.';
COMMENT ON COLUMN duels.trainable IS 'Generated, never written: visible before the death and not flashed (glossary). Keeping the rule here gives it one home.';
COMMENT ON CONSTRAINT duels_one_death ON duels IS 'A player dies once per tick, so a re-run cannot duplicate a duel. Its index starts with demo_id, so no separate demo_id index is needed.';
