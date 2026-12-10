from dataclasses import replace
from decimal import Decimal

import pytest

from duellab_worker.diagnosis import Diagnosis, Thresholds, diagnose
from duellab_worker.duels import Contact, Hit, LostDuel, View
from duellab_worker.geometry import Point

KILLER = 76561198000000002
SECOND_ENEMY = 76561198000000003
THIRD_ENEMY = 76561198000000005
DEATH = 10_000
THRESHOLDS = Thresholds(crosshair_off_deg=8.0, moving_shot_speed=100.0, slow_reaction_ms=400.0, crossfire_enemies=2.0)
ORIGIN = View(Point(0.0, 0.0, 0.0), 0.0, 0.0)


def contact(tick=DEATH - 20, offset=2.0):
    return Contact(tick=tick, victim=ORIGIN, spawn=ORIGIN, crosshair_offset_deg=offset)


def hit(attacker=KILLER, tick=DEATH, gunfire=True, visible=True):
    return Hit(tick=tick, attacker_steam_id=attacker, gunfire=gunfire, attacker_visible=visible)


def clean_duel(**overrides):
    duel = LostDuel(
        round_number=1, death_tick=DEATH, victim_steam_id=76561198000000001, killer_steam_id=KILLER,
        victim_side="CT", death_position=Point(0.0, 0.0, 0.0), killer_position=Point(500.0, 0.0, 0.0),
        victim_weapon="M4A1-S", killer_weapon="ak47", contact=contact(), speed_at_shot=50.0,
        time_to_damage_ms=200, flashed=False, hits=(hit(),),
    )
    return replace(duel, **overrides)


def found(duel):
    return {diagnosis.code: diagnosis.measured_value for diagnosis in diagnose(duel, THRESHOLDS)}


def test_clean_duel_has_no_diagnosis():
    assert diagnose(clean_duel(), THRESHOLDS) == ()


def test_killer_never_visible_is_not_visible_without_a_value():
    assert found(clean_duel(contact=None, time_to_damage_ms=None)) == {"not_visible": None}


def test_flash_at_death_is_flashed_without_a_value():
    assert found(clean_duel(flashed=True)) == {"flashed": None}


def test_crosshair_offset_at_the_threshold_is_crosshair_off():
    assert found(clean_duel(contact=contact(offset=8.0))) == {"crosshair_off": 8.0}


def test_crosshair_offset_just_below_the_threshold_is_not_crosshair_off():
    assert found(clean_duel(contact=contact(offset=7.99))) == {}


def test_time_to_damage_at_the_threshold_is_slow_reaction():
    assert found(clean_duel(time_to_damage_ms=400)) == {"slow_reaction": 400}


def test_time_to_damage_just_below_the_threshold_is_not_slow_reaction():
    assert found(clean_duel(time_to_damage_ms=399)) == {}


def test_never_hitting_a_killer_seen_long_enough_is_slow_reaction_measured_until_death():
    duel = clean_duel(contact=contact(tick=DEATH - 26), time_to_damage_ms=None)

    assert found(duel) == {"slow_reaction": 406}


def test_never_hitting_a_killer_seen_too_briefly_is_not_slow_reaction():
    assert found(clean_duel(contact=contact(tick=DEATH - 25), time_to_damage_ms=None)) == {}


def test_shot_at_the_speed_threshold_is_moving_shot():
    assert found(clean_duel(speed_at_shot=100.0)) == {"moving_shot": 100.0}


def test_shot_just_below_the_speed_threshold_is_not_moving_shot():
    assert found(clean_duel(speed_at_shot=99.9)) == {}


def test_no_shot_is_not_moving_shot():
    assert found(clean_duel(speed_at_shot=None)) == {}


def test_two_visible_enemies_shooting_is_crossfire():
    duel = clean_duel(hits=(hit(SECOND_ENEMY, tick=DEATH - 30), hit()))

    assert found(duel) == {"crossfire": 2}


def test_one_enemy_hitting_several_times_is_not_crossfire():
    assert found(clean_duel(hits=(hit(tick=DEATH - 30), hit()))) == {}


def test_crossfire_ignores_an_enemy_the_victim_could_not_see():
    assert found(clean_duel(hits=(hit(SECOND_ENEMY, visible=False), hit()))) == {}


def test_crossfire_ignores_a_grenade_or_fire_hit():
    assert found(clean_duel(hits=(hit(SECOND_ENEMY, gunfire=False), hit()))) == {}


def test_crossfire_counts_a_hit_exactly_one_second_before_death():
    assert found(clean_duel(hits=(hit(SECOND_ENEMY, tick=DEATH - 64), hit()))) == {"crossfire": 2}


def test_crossfire_ignores_a_hit_just_outside_the_one_second_window():
    assert found(clean_duel(hits=(hit(SECOND_ENEMY, tick=DEATH - 65), hit()))) == {}


def test_crossfire_measures_every_visible_shooter():
    duel = clean_duel(hits=(hit(SECOND_ENEMY), hit(THIRD_ENEMY), hit()))

    assert found(duel) == {"crossfire": 3}


def test_several_diagnoses_come_together_in_severity_order():
    duel = clean_duel(
        flashed=True, contact=contact(offset=20.0), time_to_damage_ms=None, speed_at_shot=180.0,
        hits=(hit(SECOND_ENEMY), hit()),
    )

    assert diagnose(duel, THRESHOLDS) == (
        Diagnosis("flashed", None),
        Diagnosis("crossfire", 2),
        Diagnosis("crosshair_off", 20.0),
        Diagnosis("moving_shot", 180.0),
    )


def test_never_visible_killer_skips_contact_rules_but_not_moving_shot():
    duel = clean_duel(contact=None, time_to_damage_ms=None, speed_at_shot=150.0)

    assert found(duel) == {"not_visible": None, "moving_shot": 150.0}


def test_thresholds_come_from_the_database_rows():
    rows = [("crossfire", Decimal("2")), ("crosshair_off", Decimal("8")), ("slow_reaction", Decimal("400")), ("moving_shot", Decimal("100"))]

    assert Thresholds.from_rows(rows) == THRESHOLDS


def test_thresholds_without_a_row_for_a_rule_are_rejected():
    rows = [("crossfire", Decimal("2")), ("crosshair_off", Decimal("8")), ("slow_reaction", Decimal("400"))]

    with pytest.raises(ValueError, match="moving_shot"):
        Thresholds.from_rows(rows)
