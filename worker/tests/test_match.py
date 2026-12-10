import pytest

from duellab_worker.errors import PARSE_ERROR, DemoRejected
from duellab_worker.match import DemoPlayer, match_facts, match_start_tick, steam_id_of

ALICE = 76561198000000001
BOB = 76561198000000002


def player(steam_id, name, team):
    return {"steamid": str(steam_id), "name": name, "team_number": team}


def round_end(tick, ct_total, t_total):
    return {"tick": tick, "ct_team_rounds_total": ct_total, "t_team_rounds_total": t_total}


TWO_PLAYERS = [player(ALICE, "alice", 3), player(BOB, "bob", 2)]
THREE_ROUNDS = [round_end(3000, 1, 0), round_end(5000, 1, 1), round_end(7400, 2, 1)]


def rejection_code(call) -> str:
    with pytest.raises(DemoRejected) as raised:
        call()
    return raised.value.code


def test_match_start_is_the_last_announcement():
    assert match_start_tick([{"tick": 500}, {"tick": 1276}]) == 1276


def test_match_start_without_an_announcement_is_the_first_tick():
    assert match_start_tick([]) == 0


def test_score_comes_from_the_last_round_from_each_team_side():
    facts = match_facts(TWO_PLAYERS, THREE_ROUNDS, start_tick=1000)

    assert facts.players == (
        DemoPlayer(steam_id=ALICE, name="alice", team_number=3, score_own=2, score_enemy=1),
        DemoPlayer(steam_id=BOB, name="bob", team_number=2, score_own=1, score_enemy=2),
    )


def test_last_round_is_found_by_tick_not_by_row_order():
    facts = match_facts(TWO_PLAYERS, list(reversed(THREE_ROUNDS)), start_tick=1000)

    assert facts.players[0].score_own == 2


def test_rounds_are_counted_after_the_match_start():
    warmup = [round_end(400, 0, 0)]

    assert match_facts(TWO_PLAYERS, warmup + THREE_ROUNDS, start_tick=1000).rounds_played == 3


def test_duration_runs_from_the_match_start_to_the_last_round_end():
    assert match_facts(TWO_PLAYERS, THREE_ROUNDS, start_tick=1000).duration_seconds == 100


def test_duration_drops_the_part_of_a_second():
    assert match_facts(TWO_PLAYERS, [round_end(1000 + 127, 1, 0)], start_tick=1000).duration_seconds == 1


def test_start_tick_is_kept_for_cutting_warmup_kills():
    assert match_facts(TWO_PLAYERS, THREE_ROUNDS, start_tick=1000).start_tick == 1000


def test_no_round_after_the_match_start_is_a_parse_error():
    assert rejection_code(lambda: match_facts(TWO_PLAYERS, [round_end(400, 0, 0)], start_tick=1000)) == PARSE_ERROR


def test_missing_team_score_is_a_parse_error():
    rounds = [{"tick": 3000, "ct_team_rounds_total": float("nan"), "t_team_rounds_total": 1}]

    assert rejection_code(lambda: match_facts(TWO_PLAYERS, rounds, start_tick=0)) == PARSE_ERROR


@pytest.mark.parametrize(
    "row",
    [
        player(0, "BOT Kevin", 2),
        player(ALICE, "Coach|alice", 3),
        player(ALICE, "spectator", 1),
        {"steamid": None, "name": "ghost", "team_number": 2},
    ],
)
def test_bots_coaches_spectators_and_missing_ids_are_not_players(row):
    facts = match_facts([row, player(BOB, "bob", 2)], THREE_ROUNDS, start_tick=0)

    assert [p.steam_id for p in facts.players] == [BOB]


def test_a_player_listed_twice_is_stored_once():
    facts = match_facts([player(ALICE, "old", 3), player(ALICE, "alice", 3)], THREE_ROUNDS, start_tick=0)

    assert [(p.steam_id, p.name) for p in facts.players] == [(ALICE, "alice")]


def test_names_longer_than_the_column_are_cut_to_64_characters():
    facts = match_facts([player(ALICE, "x" * 80, 3)], THREE_ROUNDS, start_tick=0)

    assert len(facts.players[0].name) == 64


def test_a_demo_with_only_bots_is_a_parse_error():
    assert rejection_code(lambda: match_facts([player(0, "BOT", 2)], THREE_ROUNDS, start_tick=0)) == PARSE_ERROR


@pytest.mark.parametrize("value", [ALICE, str(ALICE)])
def test_steam_id_is_read_from_int_or_string(value):
    assert steam_id_of(value) == ALICE


@pytest.mark.parametrize("value", [0, "abc", None, 76561197960265728, 76561202255233024])
def test_steam_id_outside_the_steamid64_range_is_none(value):
    assert steam_id_of(value) is None
