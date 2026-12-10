from collections.abc import Iterable
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Callable

from demoparser2 import DemoParser

from duellab_worker.duels import LostDuel, Row, SkippedDuel, TickIndex, lookback_ticks, lost_duels
from duellab_worker.errors import PARSE_ERROR, DemoRejected
from duellab_worker.match import MatchFacts, match_facts, match_start_tick

DEATH_PROPS = ["X", "Y", "Z", "team_num"]
TICK_PROPS = [
    "X", "Y", "Z", "pitch", "yaw", "velocity_X", "velocity_Y", "flash_duration",
    "approximate_spotted_by", "active_weapon_name", "team_num",
]


@dataclass(frozen=True)
class ParsedDemo:
    facts: MatchFacts
    duels: tuple[LostDuel, ...]
    skipped: tuple[SkippedDuel, ...]


class DemoReader:
    def __init__(self, parser_factory: Callable[[str], Any] = DemoParser) -> None:
        self._parser_factory = parser_factory

    def read_duels(self, path: Path) -> ParsedDemo:
        try:
            return parse_demo(self._parser_factory(str(path)))
        except (KeyboardInterrupt, SystemExit, DemoRejected):
            raise
        except BaseException as error:
            raise DemoRejected(PARSE_ERROR, f"parser failed: {type(error).__name__}") from error


def parse_demo(parser: Any) -> ParsedDemo:
    start = match_start_tick(records(parser.parse_event("round_announce_match_start")))
    round_ends = records(parser.parse_event("round_end", other=["team_rounds_total"]))
    facts = match_facts(_players_at_last_round_end(parser, round_ends, start), round_ends, start)
    all_deaths = records(parser.parse_event("player_death", player=DEATH_PROPS, other=["total_rounds_played"]))
    deaths = [row for row in all_deaths if int(row["tick"]) >= start]
    ticks = TickIndex(records(parser.parse_ticks(TICK_PROPS, ticks=window_ticks(deaths))))
    scan = lost_duels(
        deaths,
        ticks,
        records(parser.parse_event("weapon_fire")),
        records(parser.parse_event("player_hurt")),
        frozenset(player.steam_id for player in facts.players),
        start,
    )
    return ParsedDemo(facts=facts, duels=scan.duels, skipped=scan.skipped)


def window_ticks(deaths: Iterable[Row]) -> list[int]:
    wanted = set()
    for death in deaths:
        tick = int(death["tick"])
        wanted.update(range(max(0, tick - lookback_ticks()), tick + 1))
    return sorted(wanted)


def records(frame: Any) -> list[Row]:
    return frame if isinstance(frame, list) else frame.to_dict("records")


def _players_at_last_round_end(parser: Any, round_ends: list[Row], start: int) -> list[Row]:
    last = max((int(row["tick"]) for row in round_ends if int(row["tick"]) >= start), default=None)
    if last is None:
        return []
    rows = records(parser.parse_ticks(["team_num"], ticks=[last]))
    return [{**row, "team_number": row.get("team_num")} for row in rows]
