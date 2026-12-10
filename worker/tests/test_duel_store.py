from duellab_worker.duel_store import DUEL_COLUMNS, duel_row, player_row, skipped_row
from duellab_worker.duels import TICK_GAP, Contact, Hit, LostDuel, SkippedDuel, View
from duellab_worker.geometry import Point
from duellab_worker.match import DemoPlayer

DEMO_ID = 7
VICTIM = 76561198000000001
KILLER = 76561198000000002
SECOND_ENEMY = 76561198000000003
CONTACT_FIELDS = (
    "first_contact_tick", "contact_x", "contact_y", "contact_z", "contact_pitch", "contact_yaw",
    "spawn_x", "spawn_y", "spawn_z", "spawn_pitch", "spawn_yaw", "crosshair_offset_deg",
)


def duel(contact=None, hits=(), time_to_damage_ms=None):
    return LostDuel(
        round_number=3, death_tick=10_000, victim_steam_id=VICTIM, killer_steam_id=KILLER,
        victim_side="T", death_position=Point(1.0, 2.0, 3.0), killer_position=Point(4.0, 5.0, 6.0),
        victim_weapon="AK-47", killer_weapon="m4a1_silencer", contact=contact, speed_at_shot=None,
        time_to_damage_ms=time_to_damage_ms, flashed=False, hits=hits,
    )


def seen():
    return Contact(
        tick=9_950,
        victim=View(Point(10.0, 20.0, 30.0), -5.0, 170.0),
        spawn=View(Point(11.0, 21.0, 31.0), -2.0, -175.0),
        crosshair_offset_deg=12.5,
    )


def test_duel_row_has_exactly_the_insert_columns():
    assert set(duel_row(DEMO_ID, duel())) == set(DUEL_COLUMNS)


def test_never_visible_killer_leaves_all_contact_fields_null():
    row = duel_row(DEMO_ID, duel())

    assert [row[field] for field in CONTACT_FIELDS] == [None] * len(CONTACT_FIELDS)


def test_contact_fills_contact_and_spawn_views_separately():
    row = duel_row(DEMO_ID, duel(contact=seen(), time_to_damage_ms=120))

    assert (row["first_contact_tick"], row["contact_x"], row["contact_pitch"], row["contact_yaw"]) == (9_950, 10.0, -5.0, 170.0)
    assert (row["spawn_x"], row["spawn_z"], row["spawn_pitch"], row["spawn_yaw"]) == (11.0, 31.0, -2.0, -175.0)
    assert (row["crosshair_offset_deg"], row["time_to_damage_ms"]) == (12.5, 120)


def test_death_and_killer_positions_stay_apart():
    row = duel_row(DEMO_ID, duel())

    assert (row["death_x"], row["death_y"], row["death_z"]) == (1.0, 2.0, 3.0)
    assert (row["killer_x"], row["killer_y"], row["killer_z"]) == (4.0, 5.0, 6.0)


def test_enemies_involved_counts_the_killer_and_each_other_attacker_once():
    hits = (Hit(9_990, KILLER, True, True), Hit(9_980, SECOND_ENEMY, True, False), Hit(9_970, SECOND_ENEMY, False, False))

    assert duel_row(DEMO_ID, duel(hits=hits))["enemies_involved"] == 2


def test_enemies_involved_is_one_when_nobody_else_hit():
    assert duel_row(DEMO_ID, duel())["enemies_involved"] == 1


def test_skipped_row_follows_the_insert_column_order():
    skipped = SkippedDuel(round_number=11, death_tick=65_600, victim_steam_id=VICTIM, killer_steam_id=KILLER, reason=TICK_GAP, missing_tick=65_583)

    assert skipped_row(DEMO_ID, skipped) == (DEMO_ID, 11, VICTIM, KILLER, 65_600, TICK_GAP, 65_583)


def test_player_row_follows_the_upsert_column_order():
    player = DemoPlayer(steam_id=VICTIM, name="nightowl", team_number=2, score_own=13, score_enemy=9)

    assert player_row(DEMO_ID, player) == (DEMO_ID, VICTIM, "nightowl", 2, 13, 9)
