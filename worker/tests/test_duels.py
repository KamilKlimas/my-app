import pytest

from duellab_worker.duels import (
    PLAYER_MISSING,
    TICK_GAP,
    WEAPON_NAME_MAX_LENGTH,
    SkippedDuel,
    TickIndex,
    is_gunfire,
    lookback_ticks,
    lost_duels,
)
from duellab_worker.geometry import Point

VICTIM = 76561198000000001
KILLER = 76561198000000002
SECOND_ENEMY = 76561198000000003
TEAMMATE = 76561198000000004
PLAYERS = frozenset({VICTIM, KILLER, SECOND_ENEMY, TEAMMATE})
DEATH = 10_000
TEAMS = {VICTIM: 3, TEAMMATE: 3, KILLER: 2, SECOND_ENEMY: 2}
FEET = {VICTIM: (0.0, 0.0, 0.0), TEAMMATE: (0.0, -200.0, 0.0), KILLER: (1000.0, 0.0, 0.0), SECOND_ENEMY: (0.0, 1000.0, 0.0)}


def tick_rows(overrides=lambda tick, steam_id: {}, missing=lambda tick, steam_id: False):
    rows = []
    for tick in range(DEATH - lookback_ticks(), DEATH + 1):
        for steam_id, team in TEAMS.items():
            if missing(tick, steam_id):
                continue
            x, y, z = FEET[steam_id]
            row = {
                "tick": tick, "steamid": steam_id, "team_num": team, "X": x, "Y": y, "Z": z,
                "pitch": 0.0, "yaw": 0.0, "velocity_X": 0.0, "velocity_Y": 0.0,
                "flash_duration": 0.0, "approximate_spotted_by": [], "active_weapon_name": "M4A1-S",
            }
            rows.append(row | overrides(tick, steam_id))
    return TickIndex(rows)


def seen_from(contact_tick, watcher=VICTIM, target=KILLER):
    def overrides(tick, steam_id):
        return {"approximate_spotted_by": [str(watcher)]} if steam_id == target and tick >= contact_tick else {}
    return overrides


def death(**overrides):
    row = {
        "tick": DEATH, "user_steamid": str(VICTIM), "attacker_steamid": str(KILLER), "user_team_num": 3,
        "attacker_team_num": 2, "total_rounds_played": 3, "weapon": "ak47",
        "user_X": 5.0, "user_Y": 6.0, "user_Z": 7.0, "attacker_X": 900.0, "attacker_Y": 10.0, "attacker_Z": 1.0,
    }
    return row | overrides


def fire(tick, weapon="weapon_m4a1_silencer", shooter=VICTIM):
    return {"tick": tick, "user_steamid": str(shooter), "weapon": weapon}


def hurt(tick, attacker, target=VICTIM, weapon="ak47"):
    return {"tick": tick, "attacker_steamid": str(attacker), "user_steamid": str(target), "weapon": weapon}


def only_duel(ticks, deaths=None, fires=(), hurts=(), start_tick=0):
    scan = lost_duels(deaths or [death()], ticks, fires, hurts, PLAYERS, start_tick)
    assert len(scan.duels) == 1
    return scan.duels[0]


def test_lookback_covers_the_contact_window_and_the_spawn_lead():
    assert lookback_ticks() == 176


def killer_holds(name):
    def overrides(tick, steam_id):
        return {"active_weapon_name": name} if steam_id == KILLER else {}
    return overrides


def test_death_gives_round_side_positions_and_weapons():
    duel = only_duel(tick_rows(killer_holds("AK-47")))

    assert (duel.round_number, duel.victim_side, duel.death_position) == (4, "CT", Point(5.0, 6.0, 7.0))
    assert (duel.victim_weapon, duel.killer_weapon) == ("M4A1-S", "AK-47")


def test_killer_weapon_of_a_gunfire_kill_is_the_display_name_held_before_the_death():
    assert only_duel(tick_rows(killer_holds("Desert Eagle")), deaths=[death(weapon="deagle")]).killer_weapon == "Desert Eagle"


@pytest.mark.parametrize("item", ["hegrenade", "inferno", "knife_karambit"])
def test_killer_weapon_of_a_kill_without_gunfire_keeps_the_item_name(item):
    assert only_duel(tick_rows(killer_holds("AK-47")), deaths=[death(weapon=item)]).killer_weapon == item


def test_killer_weapon_without_a_held_weapon_keeps_the_item_name():
    assert only_duel(tick_rows(killer_holds(None))).killer_weapon == "ak47"


def test_killer_absent_on_the_tick_before_the_death_after_an_early_contact_keeps_the_duel_with_the_item_name():
    def killer_left(tick, steam_id):
        return tick == DEATH - 1 and steam_id == KILLER

    duel = only_duel(tick_rows(seen_from(DEATH - 100), missing=killer_left))

    assert (duel.contact.tick, duel.killer_weapon) == (DEATH - 100, "ak47")


def test_weapon_names_up_to_the_column_length_are_stored_whole():
    name = "W" * WEAPON_NAME_MAX_LENGTH
    duel = only_duel(tick_rows(lambda tick, steam_id: {"active_weapon_name": name}))

    assert (duel.victim_weapon, duel.killer_weapon) == (name, name)


def test_overlong_held_weapon_names_are_cut_to_the_column_length():
    name = "W" * (WEAPON_NAME_MAX_LENGTH + 40)
    duel = only_duel(tick_rows(lambda tick, steam_id: {"active_weapon_name": name}))

    assert (duel.victim_weapon, duel.killer_weapon) == (name[:WEAPON_NAME_MAX_LENGTH], name[:WEAPON_NAME_MAX_LENGTH])


def test_overlong_item_name_used_when_the_killer_holds_nothing_is_cut_to_the_column_length():
    item = "x" * (WEAPON_NAME_MAX_LENGTH + 40)

    assert only_duel(tick_rows(killer_holds(None)), deaths=[death(weapon=item)]).killer_weapon == item[:WEAPON_NAME_MAX_LENGTH]


def test_first_contact_is_the_first_tick_the_victim_sees_the_killer():
    assert only_duel(tick_rows(seen_from(DEATH - 40))).contact.tick == DEATH - 40


def test_killer_seen_since_before_the_window_makes_contact_the_window_start():
    assert only_duel(tick_rows(seen_from(0))).contact.tick == DEATH - 128


def test_crosshair_on_the_killer_at_contact_is_zero_degrees():
    assert only_duel(tick_rows(seen_from(DEATH - 40))).contact.crosshair_offset_deg == pytest.approx(0.0)


def test_crosshair_looking_sideways_at_contact_is_ninety_degrees():
    def overrides(tick, steam_id):
        return seen_from(DEATH - 40)(tick, steam_id) | ({"yaw": 90.0} if steam_id == VICTIM else {})

    assert only_duel(tick_rows(overrides)).contact.crosshair_offset_deg == pytest.approx(90.0)


def test_spawn_is_the_victim_view_48_ticks_before_contact():
    def overrides(tick, steam_id):
        moved = {"X": -300.0, "yaw": 270.0} if steam_id == VICTIM and tick == DEATH - 88 else {}
        return seen_from(DEATH - 40)(tick, steam_id) | moved

    spawn = only_duel(tick_rows(overrides)).contact.spawn

    assert (spawn.position.x, spawn.yaw) == (-300.0, pytest.approx(-90.0))


def test_killer_position_is_taken_at_contact():
    def overrides(tick, steam_id):
        moved = {"X": 800.0} if steam_id == KILLER and tick == DEATH - 40 else {}
        return seen_from(DEATH - 40)(tick, steam_id) | moved

    assert only_duel(tick_rows(overrides)).killer_position == Point(800.0, 0.0, 0.0)


def test_killer_never_seen_has_no_contact_and_keeps_the_death_position_of_the_killer():
    duel = only_duel(tick_rows(), hurts=[hurt(DEATH - 10, VICTIM, target=KILLER)])

    assert (duel.contact, duel.time_to_damage_ms) == (None, None)
    assert duel.killer_position == Point(900.0, 10.0, 1.0)


def test_being_seen_by_the_killer_is_not_contact():
    assert only_duel(tick_rows(seen_from(DEATH - 40, watcher=KILLER, target=VICTIM))).contact is None


def test_time_to_damage_runs_from_contact_to_the_first_hit_on_the_killer():
    hurts = [hurt(DEATH - 8, VICTIM, target=KILLER), hurt(DEATH - 24, VICTIM, target=KILLER)]

    assert only_duel(tick_rows(seen_from(DEATH - 40)), hurts=hurts).time_to_damage_ms == 250


def test_hits_on_the_killer_before_contact_or_by_someone_else_do_not_count():
    hurts = [hurt(DEATH - 60, VICTIM, target=KILLER), hurt(DEATH - 20, TEAMMATE, target=KILLER)]

    assert only_duel(tick_rows(seen_from(DEATH - 40)), hurts=hurts).time_to_damage_ms is None


def test_speed_at_shot_is_the_highest_speed_among_the_victim_shots():
    def overrides(tick, steam_id):
        speed = {DEATH - 30: {"velocity_X": 30.0, "velocity_Y": 40.0}, DEATH - 20: {"velocity_X": 120.0}}
        return seen_from(DEATH - 40)(tick, steam_id) | (speed.get(tick, {}) if steam_id == VICTIM else {})

    duel = only_duel(tick_rows(overrides), fires=[fire(DEATH - 30), fire(DEATH - 20)])

    assert duel.speed_at_shot == pytest.approx(120.0)


def test_no_shot_gives_no_speed():
    assert only_duel(tick_rows(seen_from(DEATH - 40))).speed_at_shot is None


@pytest.mark.parametrize(
    "shot, velocity_x",
    [
        (fire(DEATH - 20, weapon="weapon_flashbang"), 150.0),
        (fire(DEATH - 20, weapon="weapon_knife_karambit"), 150.0),
        (fire(DEATH - 60), 150.0),
        (fire(DEATH - 20, shooter=TEAMMATE), 150.0),
        (fire(DEATH - 20), 5000.0),
        (fire(DEATH - 20), float("nan")),
    ],
    ids=["grenade", "knife", "before_contact", "someone_else", "teleport_spike", "first_tick_nan"],
)
def test_shots_that_are_not_victim_gunfire_in_the_duel_or_have_no_real_speed_are_ignored(shot, velocity_x):
    def overrides(tick, steam_id):
        return seen_from(DEATH - 40)(tick, steam_id) | ({"velocity_X": velocity_x} if steam_id in (VICTIM, TEAMMATE) else {})

    assert only_duel(tick_rows(overrides), fires=[shot]).speed_at_shot is None


def test_without_contact_shots_count_from_the_window_start():
    def overrides(tick, steam_id):
        return {"velocity_X": 80.0} if steam_id == VICTIM else {}

    assert only_duel(tick_rows(overrides), fires=[fire(DEATH - 100)]).speed_at_shot == pytest.approx(80.0)


def test_flash_left_on_the_tick_before_death_means_flashed():
    def overrides(tick, steam_id):
        return {"flash_duration": 2.5} if steam_id == VICTIM and tick == DEATH - 1 else {}

    assert only_duel(tick_rows(overrides)).flashed is True


def test_no_flash_left_before_death_means_not_flashed():
    def overrides(tick, steam_id):
        return {"flash_duration": 2.5} if steam_id == VICTIM and tick < DEATH - 1 else {}

    assert only_duel(tick_rows(overrides)).flashed is False


def test_enemies_involved_counts_distinct_enemies_who_hit_the_victim_with_the_killer():
    hurts = [hurt(DEATH - 50, SECOND_ENEMY), hurt(DEATH - 40, SECOND_ENEMY), hurt(DEATH - 5, KILLER)]

    assert only_duel(tick_rows(), hurts=hurts).enemies_involved == 2


def test_killer_alone_is_one_enemy_even_without_a_hurt_event():
    assert only_duel(tick_rows()).enemies_involved == 1


@pytest.mark.parametrize(
    "ignored",
    [hurt(DEATH - 50, TEAMMATE), hurt(DEATH - 200, SECOND_ENEMY), hurt(DEATH - 50, SECOND_ENEMY, target=TEAMMATE)],
    ids=["teammate", "outside_two_seconds", "other_target"],
)
def test_hits_by_teammates_outside_the_window_or_on_someone_else_are_not_enemies(ignored):
    duel = only_duel(tick_rows(), hurts=[ignored])

    assert (duel.hits, duel.enemies_involved) == ((), 1)


def test_hit_records_gunfire_and_whether_the_victim_saw_the_attacker():
    ticks = tick_rows(seen_from(DEATH - 60, target=SECOND_ENEMY))
    hurts = [hurt(DEATH - 50, SECOND_ENEMY), hurt(DEATH - 70, SECOND_ENEMY, weapon="hegrenade")]

    hits = {(hit.tick, hit.gunfire, hit.attacker_visible) for hit in only_duel(ticks, hurts=hurts).hits}

    assert hits == {(DEATH - 50, True, True), (DEATH - 70, False, False)}


@pytest.mark.parametrize(
    "not_a_duel",
    [
        death(attacker_team_num=3),
        death(attacker_steamid=str(VICTIM)),
        death(attacker_steamid=None),
        death(attacker_steamid="0"),
        death(user_steamid="76561198999999999"),
    ],
    ids=["teamkill", "suicide", "world", "bot", "not_a_player"],
)
def test_deaths_that_are_not_lost_duels_are_skipped(not_a_duel):
    assert lost_duels([not_a_duel], tick_rows(), [], [], PLAYERS, start_tick=0).duels == ()


def test_deaths_before_the_match_start_are_skipped():
    assert lost_duels([death()], tick_rows(), [], [], PLAYERS, start_tick=DEATH + 1).duels == ()


def test_duels_come_out_in_death_order():
    early = death(tick=DEATH - 10, user_steamid=str(TEAMMATE))

    duels = lost_duels([death(), early], tick_rows(), [], [], PLAYERS, start_tick=0).duels

    assert [duel.victim_steam_id for duel in duels] == [TEAMMATE, VICTIM]


def test_complete_tick_data_skips_nothing():
    assert lost_duels([death()], tick_rows(), [], [], PLAYERS, start_tick=0).skipped == ()


def test_a_tick_recorded_for_nobody_in_the_window_skips_the_duel_as_a_tick_gap():
    scan = lost_duels([death()], tick_rows(missing=lambda tick, steam_id: tick == DEATH - 50), [], [], PLAYERS, start_tick=0)

    assert scan.duels == ()
    assert scan.skipped == (SkippedDuel(4, DEATH, VICTIM, KILLER, TICK_GAP, DEATH - 50),)


def test_a_player_absent_from_a_recorded_tick_skips_the_duel_as_player_missing():
    ticks = tick_rows(missing=lambda tick, steam_id: tick == DEATH - 1 and steam_id == VICTIM)

    skipped = lost_duels([death()], ticks, [], [], PLAYERS, start_tick=0).skipped

    assert [(duel.reason, duel.missing_tick) for duel in skipped] == [(PLAYER_MISSING, DEATH - 1)]


def test_the_skip_names_the_first_tick_the_measurement_needed():
    ticks = tick_rows(missing=lambda tick, steam_id: DEATH - 60 <= tick <= DEATH - 10)

    assert lost_duels([death()], ticks, [], [], PLAYERS, start_tick=0).skipped[0].missing_tick == DEATH - 60


def test_a_gap_before_the_contact_window_skips_nothing():
    ticks = tick_rows(missing=lambda tick, steam_id: tick < DEATH - 128)

    assert len(lost_duels([death()], ticks, [], [], PLAYERS, start_tick=0).duels) == 1


def test_other_duels_survive_when_one_is_skipped():
    early = death(tick=DEATH - 10, user_steamid=str(TEAMMATE))
    ticks = tick_rows(missing=lambda tick, steam_id: tick == DEATH - 5)

    scan = lost_duels([death(), early], ticks, [], [], PLAYERS, start_tick=0)

    assert [duel.victim_steam_id for duel in scan.duels] == [TEAMMATE]
    assert [duel.victim_steam_id for duel in scan.skipped] == [VICTIM]


@pytest.mark.parametrize("weapon", ["weapon_ak47", "ak47", "m4a1", "weapon_usp_silencer", "awp"])
def test_guns_are_gunfire(weapon):
    assert is_gunfire(weapon)


@pytest.mark.parametrize("weapon", ["weapon_hegrenade", "inferno", "molotov", "knife", "weapon_bayonet", "world", ""])
def test_grenades_fire_knives_and_the_world_are_not_gunfire(weapon):
    assert not is_gunfire(weapon)
