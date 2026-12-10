import logging
from pathlib import Path
from threading import Event

import psycopg
import pytest

from duellab_worker.demo_queue import ClaimedDemo
from duellab_worker.demo_reader import ParsedDemo
from duellab_worker.diagnosis import Diagnosis, Thresholds
from duellab_worker.duels import LostDuel
from duellab_worker.errors import INVALID_HEADER, PARSE_ERROR, UNKNOWN_MAP, DemoRejected
from duellab_worker.geometry import Point
from duellab_worker.header import DemoHeader
from duellab_worker.match import DemoPlayer, MatchFacts
from duellab_worker.worker import Worker

VICTIM = 76561198000000001
KILLER = 76561198000000002
UNSEEN_DUEL = LostDuel(
    round_number=1, death_tick=5_000, victim_steam_id=VICTIM, killer_steam_id=KILLER,
    victim_side="CT", death_position=Point(0.0, 0.0, 0.0), killer_position=Point(500.0, 0.0, 0.0),
    victim_weapon="AK-47", killer_weapon="ak47", contact=None, speed_at_shot=None,
    time_to_damage_ms=None, flashed=False, hits=(),
)
PARSED = ParsedDemo(
    facts=MatchFacts(
        players=(DemoPlayer(VICTIM, "a", 3, 13, 9), DemoPlayer(KILLER, "b", 2, 9, 13)),
        rounds_played=22, duration_seconds=2400, start_tick=0,
    ),
    duels=(UNSEEN_DUEL,),
    skipped=(),
)
THRESHOLDS = Thresholds(crosshair_off_deg=8.0, moving_shot_speed=100.0, slow_reaction_ms=400.0, crossfire_enemies=2.0)


class FakeQueue:
    def __init__(self, demos=(), stored=True, progress_failure=None) -> None:
        self.waiting = list(demos)
        self.stored = stored
        self.progress_failure = progress_failure
        self.progress = []
        self.failed = []

    def claim(self):
        return self.waiting.pop(0) if self.waiting else None

    def set_progress(self, demo_id, progress):
        if self.progress_failure:
            raise self.progress_failure
        self.progress.append((demo_id, progress))

    def mark_failed(self, demo_id, error_code):
        self.failed.append((demo_id, error_code))
        return self.stored


class FakeMaps:
    def __init__(self, ids) -> None:
        self._ids = ids

    def find_id(self, name):
        return self._ids.get(name)


class FakeReader:
    def __init__(self, header=None, file_failure=None, read_failure=None) -> None:
        self.header = header
        self.file_failure = file_failure
        self.read_failure = read_failure
        self.paths = []

    def check_file(self, path):
        self.paths.append(path)
        if self.file_failure:
            raise self.file_failure

    def read(self, path):
        if self.read_failure:
            raise self.read_failure
        return self.header


class FakeDuelReader:
    def __init__(self, parsed=PARSED, failure=None) -> None:
        self.parsed = parsed
        self.failure = failure
        self.paths = []

    def read_duels(self, path):
        self.paths.append(path)
        if self.failure:
            raise self.failure
        return self.parsed


class FakeThresholds:
    def load(self):
        return THRESHOLDS


class FakeStore:
    def __init__(self, stored=True, failure=None) -> None:
        self.stored = stored
        self.failure = failure
        self.saves = []
        self.diagnoses = []

    def save(self, demo_id, map_id, parsed, diagnoses):
        if self.failure:
            raise self.failure
        self.saves.append((demo_id, map_id))
        self.diagnoses.append(list(diagnoses))
        return self.stored


DEMO = ClaimedDemo(id=7, file_path="demos/" + "a" * 32 + ".dem")


def dust2():
    return FakeReader(header=DemoHeader("de_dust2"))


def build(queue, reader, stop=None, store=None, duel_reader=None):
    return Worker(
        queue,
        FakeMaps({"de_dust2": 3}),
        reader,
        duel_reader or FakeDuelReader(),
        FakeThresholds(),
        store or FakeStore(),
        Path("/storage"),
        stop or Event(),
        poll_seconds=0.01,
    )


def test_known_map_is_stored_with_its_id():
    queue, store = FakeQueue(), FakeStore()
    build(queue, dust2(), store=store).process(DEMO)

    assert store.saves == [(7, 3)]
    assert queue.failed == []


def test_each_duel_is_stored_with_its_diagnoses():
    store = FakeStore()
    build(FakeQueue(), dust2(), store=store).process(DEMO)

    assert store.diagnoses == [[(Diagnosis("not_visible", None),)]]


def test_progress_moves_through_coarse_stages_before_ready():
    queue = FakeQueue()
    build(queue, dust2()).process(DEMO)

    assert queue.progress == [(7, 10), (7, 50), (7, 80)]


def test_demo_path_is_resolved_under_the_storage_root():
    reader, duel_reader = FakeReader(header=DemoHeader("de_dust2")), FakeDuelReader()
    build(FakeQueue(), reader, duel_reader=duel_reader).process(DEMO)

    assert reader.paths == duel_reader.paths == [Path("/storage") / DEMO.file_path]


def test_map_missing_from_the_table_fails_with_unknown_map_before_the_full_parse():
    queue, store, duel_reader = FakeQueue(), FakeStore(), FakeDuelReader()
    build(queue, FakeReader(header=DemoHeader("de_workshop_x")), store=store, duel_reader=duel_reader).process(DEMO)

    assert queue.failed == [(7, UNKNOWN_MAP)]
    assert duel_reader.paths == []
    assert store.saves == []


def test_file_check_rejection_fails_with_its_code_and_skips_parsing():
    queue = FakeQueue()
    reader = FakeReader(file_failure=DemoRejected(INVALID_HEADER, "not a demo"))
    build(queue, reader).process(DEMO)

    assert queue.failed == [(7, INVALID_HEADER)]
    assert queue.progress == []


def test_parser_rejection_fails_with_parse_error():
    queue = FakeQueue()
    reader = FakeReader(read_failure=DemoRejected(PARSE_ERROR, "no map"))
    build(queue, reader).process(DEMO)

    assert queue.failed == [(7, PARSE_ERROR)]


def test_duel_reader_rejection_fails_with_its_code_and_stores_nothing():
    queue, store = FakeQueue(), FakeStore()
    duel_reader = FakeDuelReader(failure=DemoRejected(PARSE_ERROR, "truncated"))
    build(queue, dust2(), store=store, duel_reader=duel_reader).process(DEMO)

    assert queue.failed == [(7, PARSE_ERROR)]
    assert store.saves == []


def test_unexpected_exception_fails_the_demo_instead_of_leaving_it_processing():
    queue = FakeQueue()
    build(queue, FakeReader(read_failure=RuntimeError("bug"))).process(DEMO)

    assert queue.failed == [(7, PARSE_ERROR)]


def test_unexpected_store_exception_fails_the_demo_with_parse_error():
    queue = FakeQueue()
    build(queue, dust2(), store=FakeStore(failure=LookupError("no code"))).process(DEMO)

    assert queue.failed == [(7, PARSE_ERROR)]


def test_loop_processes_every_waiting_demo_in_order():
    other = ClaimedDemo(id=8, file_path="demos/" + "b" * 32 + ".dem")
    stop, store = Event(), FakeStore()
    queue = FakeQueue([DEMO, other])
    worker = build(queue, dust2(), stop=stop, store=store)
    original_claim = queue.claim

    def claim_then_stop_when_empty():
        demo = original_claim()
        if demo is None:
            stop.set()
        return demo

    queue.claim = claim_then_stop_when_empty
    worker.run()

    assert store.saves == [(7, 3), (8, 3)]


def test_loop_does_not_claim_when_already_stopped():
    stop = Event()
    stop.set()
    queue = FakeQueue([DEMO])

    build(queue, dust2(), stop=stop).run()

    assert queue.waiting == [DEMO]


def test_database_error_propagates_and_marks_nothing_failed():
    queue, store = FakeQueue(progress_failure=psycopg.OperationalError("connection lost")), FakeStore()

    with pytest.raises(psycopg.OperationalError):
        build(queue, dust2(), store=store).process(DEMO)

    assert queue.failed == []
    assert store.saves == []


def test_database_error_in_the_store_propagates_without_a_verdict():
    queue = FakeQueue()

    with pytest.raises(psycopg.OperationalError):
        build(queue, dust2(), store=FakeStore(failure=psycopg.OperationalError("connection lost"))).process(DEMO)

    assert queue.failed == []


def test_ready_result_that_was_not_stored_is_logged_as_dropped(caplog):
    with caplog.at_level(logging.INFO, logger="worker"):
        build(FakeQueue(), dust2(), store=FakeStore(stored=False)).process(DEMO)

    assert "demo 7: no longer processing, result dropped" in caplog.text
    assert "demo 7: ready" not in caplog.text


def test_failed_result_that_was_not_stored_is_logged_as_dropped(caplog):
    queue = FakeQueue(stored=False)
    reader = FakeReader(file_failure=DemoRejected(INVALID_HEADER, "not a demo"))

    with caplog.at_level(logging.INFO, logger="worker"):
        build(queue, reader).process(DEMO)

    assert "demo 7: no longer processing, result dropped" in caplog.text


def test_stored_result_is_logged_as_ready_with_its_duel_count(caplog):
    with caplog.at_level(logging.INFO, logger="worker"):
        build(FakeQueue(), dust2()).process(DEMO)

    assert "result dropped" not in caplog.text
    assert "demo 7: 1 duels, 0 skipped for missing ticks, transaction" in caplog.text
    assert "demo 7: ready" in caplog.text
