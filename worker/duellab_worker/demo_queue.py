from dataclasses import dataclass

import psycopg


@dataclass(frozen=True)
class ClaimedDemo:
    id: int
    file_path: str


class DemoQueue:
    def __init__(self, connection: psycopg.Connection) -> None:
        self._connection = connection

    def claim(self) -> ClaimedDemo | None:
        with self._connection.transaction():
            row = self._connection.execute(
                "SELECT id, file_path FROM demos WHERE status = 'pending' "
                "ORDER BY uploaded_at, id LIMIT 1 FOR UPDATE SKIP LOCKED"
            ).fetchone()
            if row is None:
                return None
            self._connection.execute(
                "UPDATE demos SET status = 'processing', progress = 0 WHERE id = %s", (row[0],)
            )
        return ClaimedDemo(id=row[0], file_path=row[1])

    def set_progress(self, demo_id: int, progress: int) -> None:
        self._connection.execute(
            "UPDATE demos SET progress = %s WHERE id = %s AND status = 'processing'",
            (progress, demo_id),
        )

    def mark_ready(self, demo_id: int, map_id: int) -> bool:
        cursor = self._connection.execute(
            "UPDATE demos SET status = 'ready', progress = 100, map_id = %s, processed_at = now() "
            "WHERE id = %s AND status = 'processing'",
            (map_id, demo_id),
        )
        return cursor.rowcount == 1

    def mark_failed(self, demo_id: int, error_code: str) -> bool:
        cursor = self._connection.execute(
            "UPDATE demos SET status = 'failed', error_code = %s, processed_at = now() "
            "WHERE id = %s AND status = 'processing'",
            (error_code, demo_id),
        )
        return cursor.rowcount == 1

