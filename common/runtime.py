"""Logging (rotating files in logs/) and per-job lock files."""
from __future__ import annotations

import fcntl
import logging
import logging.handlers
import os
import re
from contextlib import contextmanager
from pathlib import Path

import structlog

from common.settings import DATA_DIR, LOG_DIR

# Anything that looks like a secret is masked before it reaches a log line.
_SECRET_PATTERNS = [
    re.compile(r"CG-[A-Za-z0-9]{10,}"),
    re.compile(r"sk-ant-[A-Za-z0-9_\-]+"),
    re.compile(r"\b\d{8,10}:[A-Za-z0-9_\-]{30,}\b"),       # Telegram bot token
    re.compile(r"(?i)(x-cg-demo-api-key|authorization)\s*[:=]\s*\S+"),
]


def redact(text: str) -> str:
    for p in _SECRET_PATTERNS:
        text = p.sub("<redacted>", text)
    return text


def _redact_processor(_, __, event_dict):
    for k, v in list(event_dict.items()):
        if isinstance(v, str):
            event_dict[k] = redact(v)
    return event_dict


def setup_logging(job: str) -> structlog.stdlib.BoundLogger:
    LOG_DIR.mkdir(parents=True, exist_ok=True)
    handler = logging.handlers.RotatingFileHandler(LOG_DIR / f"{job}.log", maxBytes=2_000_000, backupCount=5)
    root = logging.getLogger()
    root.handlers = [handler, logging.StreamHandler()]
    root.setLevel(logging.INFO)
    logging.getLogger("httpx").setLevel(logging.WARNING)
    structlog.configure(
        processors=[
            structlog.processors.TimeStamper(fmt="iso", utc=True),
            structlog.processors.add_log_level,
            _redact_processor,
            structlog.processors.JSONRenderer(),
        ],
        logger_factory=structlog.stdlib.LoggerFactory(),
        cache_logger_on_first_use=False,
    )
    return structlog.get_logger(job)


class AlreadyRunning(Exception):
    pass


@contextmanager
def job_lock(name: str, lock_dir: Path | None = None):
    """Exclusive non-blocking lock; a second overlapping run raises AlreadyRunning."""
    lock_dir = lock_dir or DATA_DIR / "locks"
    lock_dir.mkdir(parents=True, exist_ok=True)
    fd = os.open(lock_dir / f"{name}.lock", os.O_CREAT | os.O_RDWR, 0o600)
    try:
        try:
            fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError as e:
            raise AlreadyRunning(name) from e
        os.ftruncate(fd, 0)
        os.write(fd, str(os.getpid()).encode())
        yield
    finally:
        try:
            fcntl.flock(fd, fcntl.LOCK_UN)
        finally:
            os.close(fd)
