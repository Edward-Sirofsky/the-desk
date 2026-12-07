"""Push snapshots to the blockdesk-desk plugin and deploy the plugin over FTPS.

Secrets come from .env through common.settings and are never logged.
"""
from __future__ import annotations

import ftplib
import json
import ssl
from pathlib import Path

import httpx

from common.settings import DATA_DIR, get_settings

PLUGIN_DIR = Path(__file__).resolve().parent.parent / "wp-plugin" / "blockdesk-desk"
DEPLOY_SUFFIXES = {".php", ".css", ".js", ".svg", ".txt", ".webp"}


def snapshot_url(base: str, chain: str) -> str:
    return f"{base.rstrip('/')}/wp-json/blockdesk/v1/desk/{chain}/snapshot"


def push_snapshot(chain: str, *, dry_run: bool = False, client: httpx.Client | None = None) -> dict:
    """POST data/snapshot-<chain>.json to the plugin. Returns the server's JSON reply."""
    s = get_settings()
    body = (DATA_DIR / f"snapshot-{chain}.json").read_bytes()
    url = snapshot_url(s.get("WP_BASE_URL"), chain)
    if dry_run:
        return {"dry_run": True, "url": url, "bytes": len(body)}
    own = client is None
    client = client or httpx.Client(timeout=30, headers={"User-Agent": "blockdesk-desk/0.1"})
    try:
        r = client.post(url, content=body, headers={"Content-Type": "application/json"},
                        auth=(s.get("WP_USER"), s.secret("WP_APP_PASSWORD")))
        try:
            reply = r.json()
        except json.JSONDecodeError:
            reply = {"raw": r.text[:200]}
        reply["status"] = r.status_code
        return reply
    finally:
        if own:
            client.close()


def plugin_files() -> list[Path]:
    """Files that make up the plugin, relative to its folder. Dev-only files never ship."""
    return sorted(p.relative_to(PLUGIN_DIR) for p in PLUGIN_DIR.rglob("*")
                  if p.is_file() and p.suffix in DEPLOY_SUFFIXES and not p.name.startswith("."))


def deploy_plugin(*, dry_run: bool = True) -> list[str]:
    """Upload the plugin to the FTP account's root (which is the plugin folder on the server)."""
    files = plugin_files()
    if dry_run:
        return [f"would upload {f}" for f in files]
    s = get_settings()
    ctx = ssl.create_default_context()
    done = []
    with ftplib.FTP_TLS(context=ctx, timeout=30) as ftp:
        ftp.connect(s.get("SFTP_HOST"), int(s.get("SFTP_PORT", "21")))
        ftp.login(s.get("SFTP_USER"), s.secret("SFTP_PASSWORD"))
        ftp.prot_p()
        made = {""}
        for rel in files:
            parts = rel.parent.parts
            for i in range(len(parts)):
                d = "/".join(parts[: i + 1])
                if d not in made:
                    try:
                        ftp.mkd(d)
                    except ftplib.error_perm:
                        pass  # already exists
                    made.add(d)
            with open(PLUGIN_DIR / rel, "rb") as fh:
                ftp.storbinary(f"STOR {rel.as_posix()}", fh)
            done.append(f"uploaded {rel}")
    return done
