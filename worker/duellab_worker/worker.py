import logging
from pathlib import Path
from threading import Event
from typing import Protocol

import psycopg

from duellab_worker.errors import PARSE_ERROR, UNKNOWN_MAP, DemoRejected
from duellab_worker.header import DemoHeader
from duellab_worker.demo_queue import ClaimedDemo

log = logging.getLogger("worker")

STAGE_FILE_CHECKED = 10
STAGE_HEADER_READ = 50


class Queue(Protocol):
    def claim(self) -> ClaimedDemo | None: ...
    def set_progress(self, demo_id: int, progress: int) -> None: ...
    def mark_ready(self, demo_id: int, map_id: int) -> bool: ...
    def mark_failed(self, demo_id: int, error_code: str) -> bool: ...


class Maps(Protocol):
    def find_id(self, name: str) -> int | None: ...


class Reader(Protocol):
    def check_file(self, path: Path) -> None: ...
    def read(self, path: Path) -> DemoHeader: ...


class Worker:
    def __init__(
        self,
        queue: Queue,
        maps: Maps,
        reader: Reader,
        storage_root: Path,
        stop: Event,
        poll_seconds: float,
    ) -> None:
        self._queue = queue
        self._maps = maps
        self._reader = reader
        self._storage_root = storage_root
        self._stop = stop
        self._poll_seconds = poll_seconds

    def run(self) -> None:
        while not self._stop.is_set():
            demo = self._queue.claim()
            if demo is None:
                self._stop.wait(self._poll_seconds)
                continue
            self.process(demo)

    def process(self, demo: ClaimedDemo) -> None:
        log.info("demo %d: claimed", demo.id)
        try:
            map_id = self._parse(demo)
        except DemoRejected as rejected:
            log.warning("demo %d: failed (%s): %s", demo.id, rejected.code, rejected.reason)
            self._record(demo, self._queue.mark_failed(demo.id, rejected.code))
            return
        except psycopg.Error:
            raise
        except Exception:
            log.exception("demo %d: unexpected error", demo.id)
            self._record(demo, self._queue.mark_failed(demo.id, PARSE_ERROR))
            return
        if self._record(demo, self._queue.mark_ready(demo.id, map_id)):
            log.info("demo %d: ready", demo.id)

    def _record(self, demo: ClaimedDemo, stored: bool) -> bool:
        if not stored:
            log.warning("demo %d: no longer processing, result dropped", demo.id)
        return stored

    def _parse(self, demo: ClaimedDemo) -> int:
        path = self._storage_root / demo.file_path
        self._reader.check_file(path)
        self._queue.set_progress(demo.id, STAGE_FILE_CHECKED)
        header = self._reader.read(path)
        self._queue.set_progress(demo.id, STAGE_HEADER_READ)
        map_id = self._maps.find_id(header.map_name)
        if map_id is None:
            raise DemoRejected(UNKNOWN_MAP, f"map {header.map_name!r} is not in the maps table")
        log.info("demo %d: map %s", demo.id, header.map_name)
        return map_id
