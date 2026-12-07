"""Market insight for the desk, built only from recorded API responses.

Every function is pure (data in, dict out) except the scorecard helpers, which read and
write the pool_watch table. Text is plain English and says only what the numbers say.
"""
from __future__ import annotations

from datetime import datetime, timedelta
from statistics import median

from common.db import iso, parse_iso


def _num(v):
    try:
        f = float(v)
    except (TypeError, ValueError):
        return None
    return f if f == f and abs(f) != float("inf") else None


def _pct(v: float) -> str:
    return f"{v:+.1f}%"


# ------------------------------------------------------------------ Solana vs the market
def market_vs(sol_change: float | None, glob: dict | None) -> dict | None:
    if not glob:
        return None
    mkt = _num(glob.get("market_cap_change_percentage_24h_usd"))
    share = glob.get("market_cap_percentage") or {}
    out = {"sol_change_pct": sol_change, "market_change_pct": mkt,
           "btc_share_pct": _num(share.get("btc")), "sol_share_pct": _num(share.get("sol")), "verdict": None}
    if sol_change is not None and mkt is not None:
        d = sol_change - mkt
        if abs(d) < 1:
            out["verdict"] = "SOL is moving with the whole market."
        elif d > 0:
            out["verdict"] = f"SOL is beating the whole market by {d:.1f} points."
        else:
            out["verdict"] = f"SOL is lagging the whole market by {abs(d):.1f} points."
    return out


def fear_greed(glob: dict | None) -> dict | None:
    fg = (glob or {}).get("fear_and_greed_index") or {}
    v = _num(fg.get("value"))
    if v is None:
        return None
    label = str(fg.get("sentiment") or "").replace("_", " ").capitalize() or None
    return {"value": int(v), "label": label}


# ------------------------------------------------------------------ breadth
def _own_rows(markets: list, cfg: dict, classification: dict | None) -> list[dict]:
    stables = {s.lower() for s in cfg["stablecoins"]["symbols"]}
    """CoinGecko's Solana-ecosystem list minus stablecoins, wrapped, staked and tokenised assets.

    Wider than Top movers (which keeps chain-only tokens), so breadth has enough coins to mean something.
    """
    excluded = set()
    if classification:
        excluded = set(classification["excluded_ids"]) - set(classification.get("allow_ids", []))
    rows = []
    for c in markets or []:
        if c.get("id") in excluded:
            continue
        if str(c.get("symbol", "")).lower() in stables:
            continue
        rows.append(c)
    return rows


def breadth(markets: list, cfg: dict, classification: dict | None) -> dict | None:
    rows = [c for c in _own_rows(markets, cfg, classification) if _num(c.get("price_change_percentage_24h")) is not None]
    if len(rows) < 10:
        return None
    up = sum(1 for c in rows if _num(c["price_change_percentage_24h"]) > 0)
    down = sum(1 for c in rows if _num(c["price_change_percentage_24h"]) < 0)
    n = len(rows)
    share = up / n
    if share >= 0.7:
        verdict = "Broad rally: most Solana coins are up, not just a few."
    elif share <= 0.3:
        verdict = "Broad sell-off: most Solana coins are down."
    else:
        verdict = "Mixed day: some Solana coins up, some down."
    return {"up": up, "down": down, "total": n, "verdict": verdict}


# ------------------------------------------------------------------ hot sectors
def sectors(categories: list | None, cfg: dict) -> dict | None:
    if not categories:
        return None
    floor = cfg["insight"]["sector_min_market_cap_usd"]
    rows = [{"id": c.get("id"), "name": c.get("name"), "change_24h_pct": round(_num(c.get("market_cap_change_24h")), 2),
             "market_cap_usd": _num(c.get("market_cap"))}
            for c in categories
            if _num(c.get("market_cap")) and _num(c.get("market_cap")) >= floor and _num(c.get("market_cap_change_24h")) is not None]
    if len(rows) < 5:
        return None
    rows.sort(key=lambda r: -r["change_24h_pct"])
    sol_meme = next((c for c in categories if c.get("id") == "solana-meme-coins"), None)
    return {"top": rows[:4], "bottom": rows[-2:][::-1], "count": len(rows),
            "solana_meme": ({"name": sol_meme.get("name"), "change_24h_pct": round(_num(sol_meme.get("market_cap_change_24h")), 2)}
                            if sol_meme and _num(sol_meme.get("market_cap_change_24h")) is not None else None)}


# ------------------------------------------------------------------ leverage on SOL
def leverage(derivs: list | None, index_id: str = "SOL") -> dict | None:
    """CoinGecko funding_rate is a percent per funding period (checked against Binance 2026-12-07)."""
    rows = [d for d in (derivs or []) if d.get("index_id") == index_id and d.get("contract_type") == "perpetual"
            and _num(d.get("open_interest")) and _num(d.get("funding_rate")) is not None]
    if len(rows) < 2:
        return None
    oi = sum(_num(d["open_interest"]) for d in rows)
    w = sum(_num(d["funding_rate"]) * _num(d["open_interest"]) for d in rows) / oi
    if w < -0.005:
        verdict = "More traders are betting on a fall than a rise."
        mood = "short"
    elif w <= 0.015:
        verdict = "Normal. No crowd is betting hard either way."
        mood = "normal"
    elif w <= 0.03:
        verdict = "Leaning towards bets on a rise."
        mood = "long"
    else:
        verdict = "Crowded bets on a rise. A sharp drop could force a wave of selling."
        mood = "crowded"
    return {"open_interest_usd": round(oi), "funding_pct": round(w, 4), "exchanges": len(rows),
            "mood": mood, "verdict": verdict}


# ------------------------------------------------------------------ most searched
def searched(trending: dict | None) -> dict | None:
    coins = (trending or {}).get("coins") or []
    out = []
    for c in coins[:7]:
        i = c.get("item") or {}
        ch = _num((((i.get("data") or {}).get("price_change_percentage_24h")) or {}).get("usd"))
        if not i.get("id"):
            continue
        out.append({"id": i["id"], "symbol": str(i.get("symbol", "")).upper()[:20], "name": str(i.get("name", ""))[:80],
                    "rank": i.get("market_cap_rank"), "change_24h_pct": round(ch, 2) if ch is not None else None,
                    "url": f"https://www.coingecko.com/en/coins/{i['id']}"})
    if not out:
        return None
    up = sum(1 for c in out if (c["change_24h_pct"] or 0) > 0)
    return {"coins": out, "up": up, "verdict": f"{up} of the {len(out)} most searched coins are up today."}


# ------------------------------------------------------------------ unusual trading
def unusual(markets: list, cfg: dict, classification: dict | None) -> dict | None:
    ic = cfg["insight"]
    rows = []
    for c in _own_rows(markets, cfg, classification):
        mcap, vol = _num(c.get("market_cap")), _num(c.get("total_volume"))
        if mcap and vol and mcap >= ic["unusual_min_market_cap_usd"]:
            rows.append((c, vol / mcap))
    if len(rows) < 10:
        return None
    typical = median(t for _, t in rows)
    if typical <= 0:
        return None
    hits = sorted(((c, t) for c, t in rows if t / typical >= ic["unusual_turnover_x"]), key=lambda x: -x[1])[:5]
    return {"typical_turnover_pct": round(typical * 100, 1), "coins": [
        {"id": c.get("id"), "symbol": str(c.get("symbol", "")).upper(), "name": c.get("name"),
         "turnover_pct": round(t * 100, 1), "times_typical": round(t / typical, 1),
         "change_24h_pct": _num(c.get("price_change_percentage_24h"))} for c, t in hits]}


# ------------------------------------------------------------------ scorecard (pool_watch table)
def record_pools(conn, chain: str, pools: list[dict], seen_at: str) -> int:
    """Remember each trending pool the first time we list it, with its price and risk then."""
    n = 0
    for p in pools or []:
        if not p.get("address") or _num(p.get("price_usd")) is None:
            continue
        cur = conn.execute(
            "INSERT OR IGNORE INTO pool_watch(chain, address, name, url, risk, note, price_at, seen_at) VALUES (?,?,?,?,?,?,?,?)",
            (chain, p["address"], p.get("name"), p.get("url"), p.get("risk"), p.get("note"), float(p["price_usd"]), seen_at))
        n += cur.rowcount
    conn.commit()
    return n


def backfill_from_snapshots(conn, chain: str) -> int:
    """First run only: every snapshot since 4 Dec holds the pools we listed and their prices."""
    import json
    n = 0
    for row in conn.execute("SELECT generated_at, body FROM snapshots WHERE chain=? ORDER BY id", (chain,)).fetchall():
        n += record_pools(conn, chain, json.loads(row["body"]).get("hot_pools") or [], row["generated_at"])
    return n


def due_checks(conn, chain: str, cfg: dict, now: datetime) -> list[str]:
    ic = cfg["insight"]
    hi = iso(now - timedelta(hours=ic["scorecard_after_hours"]))
    lo = iso(now - timedelta(days=ic["scorecard_max_age_days"]))
    return [r[0] for r in conn.execute(
        "SELECT address FROM pool_watch WHERE chain=? AND checked_at IS NULL AND seen_at<=? AND seen_at>=? ORDER BY seen_at",
        (chain, hi, lo)).fetchall()]


def save_checks(conn, chain: str, addresses: list[str], payload: dict, now: datetime) -> int:
    prices = {}
    for d in (payload or {}).get("data") or []:
        a = d.get("attributes") or {}
        if a.get("address"):
            prices[a["address"]] = _num(a.get("base_token_price_usd"))
    for addr in addresses:
        p = prices.get(addr)
        conn.execute("UPDATE pool_watch SET check_price=?, checked_at=?, status=? WHERE chain=? AND address=?",
                     (p, iso(now), "ok" if p is not None else "gone", chain, addr))
    conn.commit()
    return len(addresses)


def scorecard(conn, chain: str) -> dict | None:
    rows = conn.execute(
        "SELECT name, url, risk, note, price_at, seen_at, check_price, checked_at, status FROM pool_watch "
        "WHERE chain=? AND checked_at IS NOT NULL ORDER BY checked_at DESC", (chain,)).fetchall()
    if not rows:
        pending = conn.execute("SELECT COUNT(*) FROM pool_watch WHERE chain=? AND checked_at IS NULL", (chain,)).fetchone()[0]
        return {"checked": 0, "pending": pending} if pending else None

    def chg(r):
        return (r["check_price"] / r["price_at"] - 1) * 100 if r["status"] == "ok" and r["price_at"] else None

    def group(rs):
        cs = [c for c in (chg(r) for r in rs) if c is not None]
        if not cs:
            return None
        return {"pools": len(cs), "fell": sum(1 for c in cs if c < 0), "median_change_pct": round(median(cs), 1),
                "fell_half": sum(1 for c in cs if c <= -50)}

    warned = [r for r in rows if r["risk"] in ("high", "caution")]
    clean = [r for r in rows if r["risk"] == "lower"]
    hours = [(parse_iso(r["checked_at"]) - parse_iso(r["seen_at"])).total_seconds() / 3600 for r in rows]
    recent = []
    for r in sorted(warned, key=lambda r: r["checked_at"], reverse=True)[:10]:
        recent.append({"name": r["name"], "url": r["url"], "risk": r["risk"], "note": r["note"], "seen_at": r["seen_at"],
                       "checked_at": r["checked_at"], "change_pct": round(chg(r), 1) if chg(r) is not None else None,
                       "after_hours": round((parse_iso(r["checked_at"]) - parse_iso(r["seen_at"])).total_seconds() / 3600)})
    gone = sum(1 for r in warned if r["status"] == "gone")
    return {"checked": len(rows), "warned": group(warned), "clean": group(clean), "warned_gone": gone,
            "after_hours_min": round(min(hours)), "after_hours_max": round(max(hours)), "recent": recent,
            "pending": conn.execute("SELECT COUNT(*) FROM pool_watch WHERE chain=? AND checked_at IS NULL", (chain,)).fetchone()[0]}


# ------------------------------------------------------------------ 3 things to know today
def three_things(sym: str, mv: dict | None, br: dict | None, sec: dict | None, pools: list[dict],
                 lev: dict | None, unu: dict | None, sc: dict | None) -> list[dict]:
    out = []
    if mv and mv.get("sol_change_pct") is not None and mv.get("market_change_pct") is not None:
        out.append({"go": "mood", "text": f"{sym} {_pct(mv['sol_change_pct'])} vs the whole crypto market "
                                          f"{_pct(mv['market_change_pct'])}. {mv['verdict']}"})
    if br:
        out.append({"go": "mood", "text": f"{br['up']} of the {br['total']} biggest Solana coins are up. {br['verdict'].split(':')[0]}."})
    elif sec:
        t = sec["top"][0]
        out.append({"go": "mood", "text": f"Hottest corner of crypto today: {t['name']} {_pct(t['change_24h_pct'])}."})
    risky = [p for p in pools if p.get("risk") == "high"]
    if risky:
        names = ", ".join(p["name"].split(" / ")[0] for p in risky[:2])
        out.append({"go": "today", "text": f"{len(risky)} of {len(pools)} trending pools {'looks' if len(risky) == 1 else 'look'} high-risk ({names}). Check before you buy."})
    elif lev and lev["mood"] in ("crowded", "short"):
        out.append({"go": "mood", "text": f"Leverage on {sym}: {lev['verdict']}"})
    elif unu and unu["coins"]:
        c = unu["coins"][0]
        out.append({"go": "mood", "text": f"Unusual trading in {c['symbol']}: {c['times_typical']:g}× a typical Solana coin."})
    elif sc and sc.get("warned"):
        w = sc["warned"]
        out.append({"go": "score", "text": f"Our warnings so far: {w['fell']} of {w['pools']} flagged pools fell after we flagged them."})
    return out[:3]
