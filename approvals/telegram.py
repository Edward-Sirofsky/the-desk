"""Telegram notifications for budget and failure alerts — SEND-ONLY.

Another service long-polls the same bot, so this module must never call getUpdates
(a second poller gets HTTP 409 and steals the other service's updates).
"""
from __future__ import annotations

from pathlib import Path

import httpx

from common.runtime import redact
from common.settings import get_settings

API = "https://api.telegram.org"
FORBIDDEN_METHODS = {"getUpdates", "setWebhook", "deleteWebhook"}


class TelegramError(RuntimeError):
    pass


def _call(method: str, *, data: dict, files: dict | None = None, dry_run: bool = False) -> dict:
    if method in FORBIDDEN_METHODS:
        raise TelegramError(f"{method} is not allowed: this bot is send-only")
    s = get_settings()
    token, chat = s.secret("TELEGRAM_BOT_TOKEN"), s.get("TELEGRAM_ADMIN_CHAT_ID")
    if not token or not chat:
        raise TelegramError("TELEGRAM_BOT_TOKEN / TELEGRAM_ADMIN_CHAT_ID missing in .env")
    data = {"chat_id": chat, **data}
    if dry_run or s.get("TELEGRAM_DRY_RUN") == "1":
        return {"ok": True, "dry_run": True, "method": method, "data": data}
    try:
        r = httpx.post(f"{API}/bot{token}/{method}", data=data, files=files, timeout=30)
        body = r.json()
    except Exception as e:  # network or JSON error; never leak the token in the message
        raise TelegramError(redact(str(e))) from None
    if not body.get("ok"):
        raise TelegramError(redact(str(body.get("description", body))))
    return body


def send_message(text: str, *, dry_run: bool = False) -> dict:
    """Plain-text message to Ed's admin chat (max 4096 chars)."""
    return _call("sendMessage", data={"text": text[:4096], "disable_web_page_preview": "true"}, dry_run=dry_run)


def send_photo(path: Path, caption: str = "", *, dry_run: bool = False) -> dict:
    if dry_run:
        return _call("sendPhoto", data={"caption": caption[:1024]}, dry_run=True)
    with open(path, "rb") as f:
        return _call("sendPhoto", data={"caption": caption[:1024]}, files={"photo": f})
