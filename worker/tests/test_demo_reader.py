import pandas as pd
import pytest

from duellab_worker.demo_reader import DemoReader, records, window_ticks
from duellab_worker.duels import lookback_ticks
from duellab_worker.errors import PARSE_ERROR, DemoRejected

VICTIM = 76561198000000001
KILLER = 76561198000000002
START = 500
DEATH = 1000
LAST_ROUND_END = 2000


def tick_frame():
    rows = []
    for tick in range(0, LAST_ROUND_END + 1):
        for steam_id, name, team in ((VICTIM, "victim", 3), (KILLER, "killer", 2)):
            rows.append({
                "tick": tick, "steamid": steam_id, "name": name, "team_num": team, "X": 0.0, "Y": 0.0, "Z": 0.0,
                "pitch": 0.0, "yaw": 0.0, "velocity_X": 0.0, "velocity_Y": 0.0, "flash_duration": 0.0,
                "approximate_spotted_by": [], "active_weapon_name": "AK-47",
            })
    return pd.DataFrame(rows)


def death_row(tick):
    return {
        "tick": tick, "user_steamid": str(VICTIM), "attacker_steamid": str(KILLER), "user_team_num": 3,
        "attacker_team_num": 2, "total_rounds_played": 0, "weapon": "ak47",
        "user_X": 0.0, "user_Y": 0.0, "user_Z": 0.0, "attacker_X": 500.0, "attacker_Y": 0.0, "attacker_Z": 0.0,
    }


class FakeParser:
    def __init__(self, events=None, failure=None) -> None:
        self.events = {
            "round_announce_match_start": pd.DataFrame([{"tick": START}]),
            "round_end": pd.DataFrame([{"tick": LAST_ROUND_END, "ct_team_rounds_total": 1, "t_team_rounds_total": 0}]),
            "player_death": pd.DataFrame([death_row(START - 100), death_row(DEATH)]),
            "weapon_fire": [],
            "player_hurt": [],
        } | (events or {})
        self.failure = failure
        self.tick_requests = []
        self._ticks = tick_frame()

    def parse_event(self, name, player=None, other=None):
        if self.failure is not None:
            raise self.failure
        return self.events[name]

    def parse_ticks(self, props, ticks):
        self.tick_requests.append((props, ticks))
        return self._ticks[self._ticks["tick"].isin(ticks)]


def read(parser):
    return DemoReader(lambda path: parser).read_duels("x.dem")


def rejection_code(call) -> str:
    with pytest.raises(DemoRejected) as raised:
        call()
    return raised.value.code


def test_reader_returns_the_match_facts_and_the_duels_after_the_match_start():
    parsed = read(FakeParser())

    assert (parsed.facts.rounds_played, parsed.facts.start_tick) == (1, START)
    assert [duel.death_tick for duel in parsed.duels] == [DEATH]


def test_a_recording_gap_in_a_death_window_skips_that_duel_and_the_demo_still_reads():
    parser = FakeParser()
    parser._ticks = parser._ticks[parser._ticks["tick"] != DEATH - 1]

    parsed = read(parser)

    assert (parsed.duels, [duel.death_tick for duel in parsed.skipped]) == ((), [DEATH])


def test_players_and_their_sides_come_from_the_ticks_of_the_last_round_end():
    parser = FakeParser()

    players = {(player.steam_id, player.team_number, player.score_own) for player in read(parser).facts.players}

    assert players == {(VICTIM, 3, 1), (KILLER, 2, 0)}
    assert parser.tick_requests[0] == (["team_num"], [LAST_ROUND_END])


def test_ticks_are_requested_only_for_the_windows_of_deaths_after_the_match_start():
    parser = FakeParser()
    read(parser)

    assert parser.tick_requests[1][1] == list(range(DEATH - lookback_ticks(), DEATH + 1))


def test_an_event_missing_from_the_demo_reads_as_no_rows():
    parsed = read(FakeParser(events={"round_announce_match_start": []}))

    assert parsed.facts.start_tick == 0


def test_a_demo_without_rounds_is_a_parse_error_without_asking_for_players():
    parser = FakeParser(events={"round_end": []})

    assert rejection_code(lambda: read(parser)) == PARSE_ERROR
    assert parser.tick_requests == []


def test_a_parser_exception_becomes_a_parse_error():
    assert rejection_code(lambda: read(FakeParser(failure=ValueError("boom")))) == PARSE_ERROR


def test_a_rust_panic_that_is_not_an_exception_becomes_a_parse_error():
    class Panic(BaseException):
        pass

    assert rejection_code(lambda: read(FakeParser(failure=Panic()))) == PARSE_ERROR


def test_keyboard_interrupt_is_not_swallowed():
    with pytest.raises(KeyboardInterrupt):
        read(FakeParser(failure=KeyboardInterrupt()))


def test_overlapping_windows_are_requested_once_and_in_order():
    assert window_ticks([{"tick": 300}, {"tick": 250}]) == list(range(250 - lookback_ticks(), 301))


def test_a_window_near_the_demo_start_does_not_ask_for_negative_ticks():
    assert window_ticks([{"tick": 10}]) == list(range(0, 11))


def test_records_turn_a_frame_into_rows_and_keep_a_list():
    assert (records(pd.DataFrame([{"tick": 1}])), records([])) == ([{"tick": 1}], [])
