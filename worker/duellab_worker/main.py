import logging
import os
import signal
import sys
from threading import Event

import psycopg

from duellab_worker.config import Config, ConfigError
from duellab_worker.demo_queue import DemoQueue
from duellab_worker.demo_reader import DemoReader
from duellab_worker.diagnosis import ThresholdCatalog
from duellab_worker.duel_store import DuelStore
from duellab_worker.header import HeaderReader
from duellab_worker.maps import MapCatalog
from duellab_worker.worker import Worker

log = logging.getLogger("worker")

RECONNECT_SECONDS = 5.0


def serve(config: Config, stop: Event) -> None:
    while not stop.is_set():
        try:
            with psycopg.connect(config.conninfo(), autocommit=True) as connection:
                log.info("connected to the database, polling every %.1f s", config.poll_seconds)
                Worker(
                    DemoQueue(connection),
                    MapCatalog(connection),
                    HeaderReader(),
                    DemoReader(),
                    ThresholdCatalog(connection),
                    DuelStore(connection),
                    config.storage_root,
                    stop,
                    config.poll_seconds,
                ).run()
        except psycopg.Error as error:
            log.error(
                "database error (%s: %s), retrying in %.0f s",
                type(error).__name__,
                str(error).strip(),
                RECONNECT_SECONDS,
            )
            stop.wait(RECONNECT_SECONDS)


def main() -> None:
    logging.basicConfig(
        stream=sys.stdout, level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s"
    )
    try:
        config = Config.from_environment(os.environ)
    except ConfigError as error:
        log.error("%s", error)
        sys.exit(1)

    if not (config.storage_root.is_dir() and os.access(config.storage_root, os.R_OK)):
        log.error("storage root %s is not a readable directory", config.storage_root)
        sys.exit(1)

    stop = Event()
    for signum in (signal.SIGTERM, signal.SIGINT):
        signal.signal(signum, lambda *_: stop.set())
    log.info("worker started, storage %s", config.storage_root)
    serve(config, stop)
    log.info("worker stopped")
