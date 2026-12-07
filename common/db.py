"""SQLite storage (data/desk.db). One connection per job run."""
from __future__ import annotations

import json
import sqlite3
from datetime import datetime, timezone
from pathlib import Path

from common.settings import DATA_DIR

SCHEMA = """
CREATE TABLE IF NOT EXISTS api_calls (
    id INTEGER PRIMARY KEY,
    provider TEXT NOT NULL,           -- coingecko | solana_rpc
    endpoint TEXT NOT NULL,           -- path only, never the key
    status INTEGER,                   -- HTTP status, NULL on network error
    duration_ms INTEGER,
    counted INTEGER NOT NULL DEFAULT 1,  -- counts toward the plan budget
    critical INTEGER NOT NULL DEFAULT 0,
    error TEXT,
    called_at TEXT NOT NULL           -- UTC ISO
);
CREATE INDEX IF NOT EXISTS idx_api_calls_provider_time ON api_calls(provider, called_at);

-- Last good raw response per (chain, source). Snapshot is built from these.
CREATE TABLE IF NOT EXISTS source_data (
    chain TEXT NOT NULL,
    source TEXT NOT NULL,             -- markets | category | chart | trending_pools | new_pools | tps | fx
    payload TEXT NOT NULL,            -- JSON
    fetched_at TEXT NOT NULL,
    PRIMARY KEY (chain, source)
);

-- Failure tracking so a source failing shows as delayed, and repeated failures alert Ed.
CREATE TABLE IF NOT EXISTS source_status (
    chain TEXT NOT NULL,
    source TEXT NOT NULL,
    last_attempt_at TEXT,
    last_success_at TEXT,
    consecutive_failures INTEGER NOT NULL DEFAULT 0,
    last_error TEXT,
    PRIMARY KEY (chain, source)
);

CREATE TABLE IF NOT EXISTS snapshots (
    id INTEGER PRIMARY KEY,
    chain TEXT NOT NULL,
    generated_at TEXT NOT NULL,
    body TEXT NOT NULL,
    pushed_at TEXT,
    push_error TEXT
);

-- Scorecard: each trending pool the first time we list it, re-priced ~24 h later.
CREATE TABLE IF NOT EXISTS pool_watch (
    chain TEXT NOT NULL,
    address TEXT NOT NULL,
    name TEXT,
    url TEXT,
    risk TEXT,                        -- high | caution | lower, when first listed
    note TEXT,
    price_at REAL NOT NULL,           -- base token price (USD) when first listed
    seen_at TEXT NOT NULL,
    check_price REAL,
    checked_at TEXT,
    status TEXT,                      -- ok | gone (no longer returned by GeckoTerminal)
    PRIMARY KEY (chain, address)
);

-- One row per alert key per period, so Ed gets each alert once.
CREATE TABLE IF NOT EXISTS alerts_sent (
    key TEXT PRIMARY KEY,
    sent_at TEXT NOT NULL
);
"""


def utcnow() -> datetime:
    return datetime.now(timezone.utc)


def iso(dt: datetime) -> str:
    return dt.astimezone(timezone.utc).isoformat(timespec="seconds").replace("+00:00", "Z")


def parse_iso(s: str) -> datetime:
    return datetime.fromisoformat(s.replace("Z", "+00:00"))


def connect(path: Path | str | None = None) -> sqlite3.Connection:
    if path is None:
        DATA_DIR.mkdir(parents=True, exist_ok=True)
        path = DATA_DIR / "desk.db"
    conn = sqlite3.connect(str(path), timeout=30)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA journal_mode=WAL")
    conn.executescript(SCHEMA)
    return conn


def save_source(conn, chain: str, source: str, payload, fetched_at: datetime | None = None) -> None:
    ts = iso(fetched_at or utcnow())
    conn.execute(
        "INSERT INTO source_data(chain, source, payload, fetched_at) VALUES (?,?,?,?) "
        "ON CONFLICT(chain, source) DO UPDATE SET payload=excluded.payload, fetched_at=excluded.fetched_at",
        (chain, source, json.dumps(payload), ts),
    )
    conn.execute(
        "INSERT INTO source_status(chain, source, last_attempt_at, last_success_at, consecutive_failures, last_error) "
        "VALUES (?,?,?,?,0,NULL) ON CONFLICT(chain, source) DO UPDATE SET last_attempt_at=excluded.last_attempt_at, "
        "last_success_at=excluded.last_success_at, consecutive_failures=0, last_error=NULL",
        (chain, source, ts, ts),
    )
    conn.commit()


def record_failure(conn, chain: str, source: str, error: str) -> int:
    ts = iso(utcnow())
    conn.execute(
        "INSERT INTO source_status(chain, source, last_attempt_at, consecutive_failures, last_error) "
        "VALUES (?,?,?,1,?) ON CONFLICT(chain, source) DO UPDATE SET last_attempt_at=excluded.last_attempt_at, "
        "consecutive_failures=consecutive_failures+1, last_error=excluded.last_error",
        (chain, source, ts, error[:300]),
    )
    conn.commit()
    row = conn.execute("SELECT consecutive_failures FROM source_status WHERE chain=? AND source=?",
                       (chain, source)).fetchone()
    return int(row[0])


def load_source(conn, chain: str, source: str):
    """Return (payload, fetched_at datetime) or (None, None)."""
    row = conn.execute("SELECT payload, fetched_at FROM source_data WHERE chain=? AND source=?",
                       (chain, source)).fetchone()
    if not row:
        return None, None
    return json.loads(row["payload"]), parse_iso(row["fetched_at"])


def last_attempt(conn, chain: str, source: str) -> datetime | None:
    row = conn.execute("SELECT last_attempt_at FROM source_status WHERE chain=? AND source=?",
                       (chain, source)).fetchone()
    return parse_iso(row[0]) if row and row[0] else None


def alert_once(conn, key: str) -> bool:
    """True the first time a key is seen (caller should then send the alert)."""
    try:
        conn.execute("INSERT INTO alerts_sent(key, sent_at) VALUES (?,?)", (key, iso(utcnow())))
        conn.commit()
        return True
    except sqlite3.IntegrityError:
        return False
