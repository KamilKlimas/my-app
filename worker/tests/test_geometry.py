import pytest

from duellab_worker.geometry import (
    Point,
    crosshair_offset_deg,
    horizontal_speed,
    normalise_yaw,
    seconds_to_ticks,
    ticks_to_ms,
)

ORIGIN = Point(0.0, 0.0, 0.0)


def test_one_second_of_ticks_is_a_thousand_ms():
    assert ticks_to_ms(64) == 1000


def test_one_tick_rounds_to_sixteen_ms():
    assert ticks_to_ms(1) == 16


def test_spawn_offset_of_three_quarters_of_a_second_is_48_ticks():
    assert seconds_to_ticks(0.75) == 48


def test_two_seconds_are_128_ticks():
    assert seconds_to_ticks(2) == 128


@pytest.mark.parametrize("raw, expected", [(0.0, 0.0), (179.0, 179.0), (190.0, -170.0), (-190.0, 170.0), (540.0, -180.0), (-180.0, -180.0)])
def test_yaw_is_wrapped_into_minus_180_to_180(raw, expected):
    assert normalise_yaw(raw) == pytest.approx(expected)


def test_looking_straight_at_the_target_is_zero_degrees():
    assert crosshair_offset_deg(ORIGIN, 0.0, 0.0, Point(500.0, 0.0, 0.0)) == pytest.approx(0.0)


def test_target_to_the_left_is_ninety_degrees():
    assert crosshair_offset_deg(ORIGIN, 0.0, 0.0, Point(0.0, 500.0, 0.0)) == pytest.approx(90.0)


def test_target_behind_is_180_degrees():
    assert crosshair_offset_deg(ORIGIN, 0.0, 0.0, Point(-500.0, 0.0, 0.0)) == pytest.approx(180.0)


def test_positive_pitch_looks_down():
    assert crosshair_offset_deg(ORIGIN, 45.0, 0.0, Point(100.0, 0.0, -100.0)) == pytest.approx(0.0)


def test_target_above_with_level_view_is_off_by_its_elevation():
    assert crosshair_offset_deg(ORIGIN, 0.0, 0.0, Point(100.0, 0.0, 100.0)) == pytest.approx(45.0)


def test_yaw_beyond_180_gives_the_same_offset_as_its_normalised_value():
    target = Point(100.0, -100.0, 0.0)

    assert crosshair_offset_deg(ORIGIN, 0.0, 315.0, target) == pytest.approx(crosshair_offset_deg(ORIGIN, 0.0, -45.0, target))


def test_target_in_the_same_spot_gives_zero_instead_of_dividing_by_zero():
    assert crosshair_offset_deg(ORIGIN, 10.0, 20.0, ORIGIN) == 0.0


def test_horizontal_speed_is_the_length_of_the_x_y_velocity():
    assert horizontal_speed(3.0, 4.0) == pytest.approx(5.0)


def test_standing_still_is_zero_speed():
    assert horizontal_speed(0.0, 0.0) == 0.0
