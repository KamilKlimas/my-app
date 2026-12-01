import logging
from pathlib import Path
from threading import Event

import psycopg
import pytest

from duellab_worker.demo_queue import ClaimedDemo
from duellab_worker.errors import INVALID_HEADER, PARSE_ERROR, UNKNOWN_MAP, DemoRejected
from duellab_worker.header import DemoHeader
from duellab_worker.worker import Worker


class FakeQueue:
    def __init__(self, demos=(), stored=True, progress_failure=None) -> None:
        self.waiting = list(demos)
        self.stored = stored
        self.progress_failure = progress_failure
        self.progress = []
        self.ready = []
        self.failed = []

    def claim(self):
        return self.waiting.pop(0) if self.waiting else None

    def set_progress(self, demo_id, progress):
        if self.progress_failure:
            raise self.progress_failure
        self.progress.append((demo_id, progress))

    def mark_ready(self, demo_id, map_id):
        self.ready.append((demo_id, map_id))
        return self.stored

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


DEMO = ClaimedDemo(id=7, file_path="demos/" + "a" * 32 + ".dem")


def build(queue, reader, maps=None, stop=None):
    return Worker(
        queue,
        maps or FakeMaps({"de_dust2": 3}),
        reader,
        Path("/storage"),
        stop or Event(),
        poll_seconds=0.01,
    )


def test_known_map_ends_ready_with_its_id():
    queue = FakeQueue()
    build(queue, FakeReader(header=DemoHeader("de_dust2"))).process(DEMO)

    assert queue.ready == [(7, 3)]
    assert queue.failed == []


def test_progress_moves_through_coarse_stages_before_ready():
    queue = FakeQueue()
    build(queue, FakeReader(header=DemoHeader("de_dust2"))).process(DEMO)

    assert queue.progress == [(7, 10), (7, 50)]


def test_demo_path_is_resolved_under_the_storage_root():
    reader = FakeReader(header=DemoHeader("de_dust2"))
    build(FakeQueue(), reader).process(DEMO)

    assert reader.paths == [Path("/storage") / DEMO.file_path]


def test_map_missing_from_the_table_fails_with_unknown_map():
    queue = FakeQueue()
    build(queue, FakeReader(header=DemoHeader("de_workshop_x"))).process(DEMO)

    assert queue.failed == [(7, UNKNOWN_MAP)]
    assert queue.ready == []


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


def test_unexpected_exception_fails_the_demo_instead_of_leaving_it_processing():
    queue = FakeQueue()
    build(queue, FakeReader(read_failure=RuntimeError("bug"))).process(DEMO)

    assert queue.failed == [(7, PARSE_ERROR)]


def test_loop_processes_every_waiting_demo_in_order():
    other = ClaimedDemo(id=8, file_path="demos/" + "b" * 32 + ".dem")
    stop = Event()
    queue = FakeQueue([DEMO, other])
    worker = build(queue, FakeReader(header=DemoHeader("de_dust2")), stop=stop)
    original_claim = queue.claim

    def claim_then_stop_when_empty():
        demo = original_claim()
        if demo is None:
            stop.set()
        return demo

    queue.claim = claim_then_stop_when_empty
    worker.run()

    assert queue.ready == [(7, 3), (8, 3)]


def test_loop_does_not_claim_when_already_stopped():
    stop = Event()
    stop.set()
    queue = FakeQueue([DEMO])

    build(queue, FakeReader(header=DemoHeader("de_dust2")), stop=stop).run()

    assert queue.waiting == [DEMO]


def test_database_error_propagates_and_marks_nothing_failed():
    queue = FakeQueue(progress_failure=psycopg.OperationalError("connection lost"))

    with pytest.raises(psycopg.OperationalError):
        build(queue, FakeReader(header=DemoHeader("de_dust2"))).process(DEMO)

    assert queue.failed == []
    assert queue.ready == []


def test_ready_result_that_was_not_stored_is_logged_as_dropped(caplog):
    queue = FakeQueue(stored=False)

    with caplog.at_level(logging.INFO, logger="worker"):
        build(queue, FakeReader(header=DemoHeader("de_dust2"))).process(DEMO)

    assert "demo 7: no longer processing, result dropped" in caplog.text
    assert "demo 7: ready" not in caplog.text


def test_failed_result_that_was_not_stored_is_logged_as_dropped(caplog):
    queue = FakeQueue(stored=False)
    reader = FakeReader(file_failure=DemoRejected(INVALID_HEADER, "not a demo"))

    with caplog.at_level(logging.INFO, logger="worker"):
        build(queue, reader).process(DEMO)

    assert "demo 7: no longer processing, result dropped" in caplog.text


def test_stored_result_is_not_logged_as_dropped(caplog):
    with caplog.at_level(logging.INFO, logger="worker"):
        build(FakeQueue(), FakeReader(header=DemoHeader("de_dust2"))).process(DEMO)

    assert "result dropped" not in caplog.text
    assert "demo 7: ready" in caplog.text
