"""The 15-minute data job: refresh whatever is due, then rebuild each chain's snapshot.

A failing source never blanks the page: the snapshot keeps that source's last good data
with its real fetched_at, and marks it stale. Ed is alerted when a source fails twice in a row.
"""
from __future__ import annotations

import json
from datetime import timedelta

from approvals import telegram
from collector.coingecko import BudgetExceeded, CoinGeckoClient
from collector.news import collect_mover_news
from collector.solana_rpc import fetch_tps
from common.db import alert_once, last_attempt, load_source, record_failure, save_source, utcnow
from common.settings import DATA_DIR, get_settings
from engine.snapshot import build_movers, build_snapshot, validate_snapshot

GLOBAL = "_global"
GRACE = timedelta(minutes=2)  # launchd timing drift


def notify(text: str) -> None:
    try:
        telegram.send_message(f"BlockDesk Desk\n{text}")
    except Exception:  # noqa: BLE001 — an alert failing must never break collection
        pass


def _due(conn, chain: str, source: str, minutes: int, force: bool) -> bool:
    if force:
        return True
    last = last_attempt(conn, chain, source)
    return last is None or utcnow() - last >= timedelta(minutes=minutes) - GRACE


def _run_source(conn, log, chain: str, source: str, fn) -> bool:
    try:
        payload = fn()
    except BudgetExceeded as e:
        log.warning("budget_skip", chain=chain, source=source, reason=str(e))
        return False
    except Exception as e:  # noqa: BLE001
        n = record_failure(conn, chain, source, f"{type(e).__name__}: {e}")
        log.error("source_failed", chain=chain, source=source, error=str(e), consecutive=n)
        if n == 2 and alert_once(conn, f"source_fail:{chain}:{source}:{utcnow():%Y-%m-%dT%H}"):
            notify(f"❌ {chain} / {source} failed twice in a row: {type(e).__name__}. "
                   "The Desk keeps showing the last good data with its timestamp.")
        return False
    save_source(conn, chain, source, payload)
    log.info("source_ok", chain=chain, source=source)
    return True


def run(conn, log, *, force: bool = False) -> dict[str, dict]:
    s = get_settings()
    cfg, cad = s.desk, s.desk["cadence_minutes"]
    cg = CoinGeckoClient(conn, cfg["coingecko"], s.secret("COINGECKO_API_KEY"), notify=notify)

    if _due(conn, GLOBAL, "fx", cad["fx"], force):
        _run_source(conn, log, GLOBAL, "fx", lambda: _fx(cg.exchange_rates()))

    category_rows = None
    shared: dict = {}  # responses reused across chains within one run
    snapshots = {}
    for ch in s.enabled_chains:
        if _due(conn, ch.slug, "markets", cad["markets"], force):
            _run_source(conn, log, ch.slug, "markets", lambda: cg.markets(ch.coingecko_category))
        if _due(conn, ch.slug, "category", cad["category"], force):
            def _cat(ch=ch):
                nonlocal category_rows
                category_rows = category_rows or cg.categories()  # one call serves every chain
                row = next((r for r in category_rows if r.get("id") == ch.coingecko_category), None)
                if row is None:
                    raise LookupError(f"category {ch.coingecko_category} not in /coins/categories")
                return row
            _run_source(conn, log, ch.slug, "category", _cat)
        if _due(conn, ch.slug, "chart", cad["chart"], force):
            _run_source(conn, log, ch.slug, "chart", lambda: cg.market_chart(ch.native_coin_id, 7))
        if _due(conn, ch.slug, "trending_pools", cad["trending_pools"], force):
            _run_source(conn, log, ch.slug, "trending_pools", lambda: cg.trending_pools(ch.coingecko_network))
        if _due(conn, ch.slug, "new_pools", cad["new_pools"], force):
            _run_source(conn, log, ch.slug, "new_pools", lambda: cg.new_pools(ch.coingecko_network))
        if _due(conn, ch.slug, "classification", cad["classification"], force):
            _run_source(conn, log, ch.slug, "classification", lambda: _classify(cg, ch, cfg, shared))
        if _due(conn, ch.slug, "mover_news", cad["mover_news"], force):
            def _news(ch=ch):
                markets, _ = load_source(conn, ch.slug, "markets")
                cls, _ = load_source(conn, ch.slug, "classification")
                mv = build_movers(markets or [], cfg, cls)
                return collect_mover_news(mv["gainers"] + mv["losers"], s.get("WP_BASE_URL", "https://blockdesk.news"))
            _run_source(conn, log, ch.slug, "mover_news", _news)
        if ch.rpc_url and _due(conn, ch.slug, "tps", cad["tps"], force):
            _run_source(conn, log, ch.slug, "tps", lambda: fetch_tps(conn, ch.rpc_url))

        snap = build_snapshot(conn, ch, cfg)
        body = validate_snapshot(snap, cfg["snapshot"]["max_bytes"])
        conn.execute("INSERT INTO snapshots(chain, generated_at, body) VALUES (?,?,?)",
                     (ch.slug, snap["generated_at"], body.decode()))
        conn.execute("DELETE FROM snapshots WHERE chain=? AND id NOT IN "
                     "(SELECT id FROM snapshots WHERE chain=? ORDER BY id DESC LIMIT 500)", (ch.slug, ch.slug))
        conn.commit()
        out = DATA_DIR / f"snapshot-{ch.slug}.json"
        tmp = out.with_suffix(".tmp")
        tmp.write_bytes(body)
        tmp.replace(out)
        log.info("snapshot_built", chain=ch.slug, bytes=len(body), delayed=snap["delayed"])
        snapshots[ch.slug] = snap
    return snapshots


def _classify(cg, ch, cfg: dict, shared: dict) -> dict:
    """Which ids count as this chain's own tokens for Top movers (see config movers_filter)."""
    mf = cfg["movers_filter"]
    if "coins_list" not in shared:
        shared["coins_list"] = cg.coins_list_with_platforms()
    plat = ch.coingecko_platform
    chain_only = sorted(c["id"] for c in shared["coins_list"]
                        if set(k for k, v in (c.get("platforms") or {}).items() if k and v) == {plat})
    excluded: set[str] = set()
    for cat in mf["exclude_categories"]:
        key = f"cat:{cat}"
        if key not in shared:
            shared[key] = cg.category_ids(cat)
        excluded.update(shared[key])
    if len(chain_only) < 10:
        raise ValueError(f"only {len(chain_only)} {plat}-only coins found; platform id wrong?")
    return {"chain_only_ids": chain_only, "excluded_ids": sorted(excluded), "allow_ids": mf["allow_ids"]}


def _fx(rates: dict) -> dict:
    r = rates["rates"]
    usd, gbp = float(r["usd"]["value"]), float(r["gbp"]["value"])
    return {"gbp_per_usd": round(gbp / usd, 6), "usd_per_gbp": round(usd / gbp, 6)}


def dumps(snap: dict) -> str:
    return json.dumps(snap, indent=2, ensure_ascii=False)
