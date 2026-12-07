"""Build snapshot.json for one chain from the last good data of each source.

Pure function of stored data, so it is fully testable. Schema: docs/SNAPSHOT.md and
config/snapshot.schema.json. Every number carries the fetched_at of the source it came from.
"""
from __future__ import annotations

import json
from datetime import datetime, timedelta
from urllib.parse import urlparse

from common.db import iso, load_source, parse_iso, utcnow
from common.settings import CONFIG_DIR, Chain
from engine import insight as ins
from engine.holders import holder_read, pool_base_token

GLOBAL = "_global"

SCHEMA_VERSION = 1
ATTRIBUTION = {"text": "Powered by CoinGecko", "url": "https://www.coingecko.com/"}


def _safe_image(url: str | None, allowed: list[str]) -> str | None:
    if not url or not isinstance(url, str):
        return None
    try:
        u = urlparse(url)
    except ValueError:
        return None
    return url if u.scheme == "https" and u.hostname in allowed else None


def _num(v):
    try:
        f = float(v)
    except (TypeError, ValueError):
        return None
    return f if f == f and abs(f) != float("inf") else None


def _source_meta(fetched_at: datetime | None, now: datetime, stale_min: int) -> dict:
    if fetched_at is None:
        return {"fetched_at": None, "stale": True}
    return {"fetched_at": iso(fetched_at), "stale": (now - fetched_at) > timedelta(minutes=stale_min)}


def build_movers(markets: list, cfg: dict, classification: dict | None = None) -> dict:
    """Top gainers/losers among this chain's own tokens.

    With a classification (daily), a token must be chain-only or allow-listed, and not in an
    excluded category. Without one yet, only the stablecoin symbol list is applied.
    """
    stables = {s.lower() for s in cfg["stablecoins"]["symbols"]}
    sc = cfg["snapshot"]
    if classification:
        own = set(classification["chain_only_ids"]) | set(classification.get("allow_ids", []))
        excluded = set(classification["excluded_ids"]) - set(classification.get("allow_ids", []))
    rows = []
    for c in markets or []:
        if classification and (c.get("id") not in own or c.get("id") in excluded):
            continue
        sym = str(c.get("symbol", "")).lower()
        ch, mcap, vol, price = (_num(c.get("price_change_percentage_24h")), _num(c.get("market_cap")),
                                _num(c.get("total_volume")), _num(c.get("current_price")))
        if sym in stables or ch is None or price is None:
            continue
        if (mcap or 0) < sc["mover_min_market_cap_usd"] or (vol or 0) < sc["mover_min_volume_usd"]:
            continue
        rows.append({"id": c.get("id"), "symbol": sym.upper(), "name": c.get("name"), "price_usd": price,
                     "change_24h_pct": round(ch, 2), "market_cap_usd": mcap, "volume_24h_usd": vol,
                     "image": _safe_image(c.get("image"), cfg["allowed_image_hosts"])})
    n = sc["movers"]
    gainers = sorted([r for r in rows if r["change_24h_pct"] > 0], key=lambda r: -r["change_24h_pct"])[:n]
    losers = sorted([r for r in rows if r["change_24h_pct"] < 0], key=lambda r: r["change_24h_pct"])[:n]
    return {"gainers": gainers, "losers": losers}


def pool_flags(attrs: dict, cfg: dict, now: datetime) -> list[str]:
    rf = cfg["risk_flags"]
    flags = []
    liq = _num(attrs.get("reserve_in_usd"))
    if liq is not None and liq < rf["low_liquidity_usd"]:
        flags.append("low_liquidity")
    created = attrs.get("pool_created_at")
    if created:
        try:
            if now - parse_iso(created) < timedelta(hours=rf["new_pool_hours"]):
                flags.append("new_pool")
        except ValueError:
            pass
    fdv = _num(attrs.get("fdv_usd"))
    if fdv and liq and fdv / liq > rf["fdv_to_liquidity_max"]:
        flags.append("high_fdv_vs_liquidity")
    h1 = (attrs.get("transactions") or {}).get("h1") or {}
    buys, sells = _num(h1.get("buys")) or 0, _num(h1.get("sells")) or 0
    if sells and (sells / max(buys, 1)) > rf["heavy_selling_ratio"]:
        flags.append("heavy_selling")
    return flags


def _money(v: float) -> str:
    a = abs(v)
    if a >= 1e9:
        return f"${a / 1e9:.1f}B"
    if a >= 1e6:
        return f"${a / 1e6:.1f}M"
    if a >= 1e3:
        return f"${a / 1e3:.0f}k"
    return f"${a:.0f}"


def pool_note(attrs: dict, flags: list[str], now: datetime) -> dict:
    """One plain-English line a beginner can read, built only from the pool's own numbers."""
    parts = []
    created = attrs.get("pool_created_at")
    if "new_pool" in flags and created:
        try:
            hrs = max(1, int((now - parse_iso(created)).total_seconds() // 3600))
            parts.append(f"launched {hrs} h ago")
        except ValueError:
            parts.append("launched today")
    liq = _num(attrs.get("reserve_in_usd"))
    if "low_liquidity" in flags and liq is not None:
        parts.append(f"only {_money(liq)} in the pool, so prices swing hard")
    if "high_fdv_vs_liquidity" in flags:
        fdv = _num(attrs.get("fdv_usd"))
        if fdv and liq:
            parts.append(f"valued at {fdv / liq:.0f}× the cash in its pool")
    h1 = (attrs.get("transactions") or {}).get("h1") or {}
    buys, sells = _num(h1.get("buys")) or 0, _num(h1.get("sells")) or 0
    if "heavy_selling" in flags and sells:
        parts.append(f"sellers outnumber buyers {sells / max(buys, 1):.0f} to 1 in the last hour")
    n = len(flags)
    risk = "high" if n >= 2 else "caution" if n == 1 else "lower"
    if not parts:
        text = "No warning signs in the numbers right now."
    else:
        text = "; ".join(parts)
        text = text[0].upper() + text[1:] + "."
    return {"note": text, "risk": risk}


def desk_read(chain_name: str, sym: str, price: dict, chart_pts: list, movers: dict, pools: list, tps: dict | None) -> str:
    """The day in one sentence, from the numbers only."""
    bits = []
    ch = price.get("change_24h_pct")
    if ch is not None:
        word = "up" if ch > 0.05 else "down" if ch < -0.05 else "flat"
        s = f"{sym} is {word}" + (f" {abs(ch):.1f}% today" if word != "flat" else " today")
        if len(chart_pts) >= 2 and chart_pts[0][1]:
            wk = (chart_pts[-1][1] - chart_pts[0][1]) / chart_pts[0][1] * 100
            s += f" and {'up' if wk >= 0 else 'down'} {abs(wk):.1f}% this week"
        bits.append(s + ".")
    g = (movers.get("gainers") or [None])[0]
    l = (movers.get("losers") or [None])[0]
    if g and l:
        bits.append(f"Biggest {chain_name} mover: {g['symbol']} {g['change_24h_pct']:+.1f}%; biggest faller: {l['symbol']} {l['change_24h_pct']:+.1f}%.")
    elif g or l:
        m = g or l
        bits.append(f"Biggest {chain_name} mover: {m['symbol']} {m['change_24h_pct']:+.1f}%.")
    risky = sum(1 for p in pools if p.get("risk") == "high")
    if pools:
        bits.append(f"{risky} of {len(pools)} trending pools look high-risk." if risky else "No trending pool shows big warning signs.")
    return " ".join(bits)[:300]


def build_hot_pools(payload: dict | None, cfg: dict, network: str, now: datetime) -> list[dict]:
    stables = {s.lower() for s in cfg["stablecoins"]["symbols"]}
    out = []
    for p in (payload or {}).get("data", []):
        a = p.get("attributes") or {}
        name = str(a.get("name", ""))
        parts = [x.strip().lower() for x in name.split("/")]
        if len(parts) == 2 and all(x.split(" ")[0] in stables for x in parts):
            continue  # stablecoin/stablecoin pair
        rel = p.get("relationships") or {}
        dex = ((rel.get("dex") or {}).get("data") or {}).get("id")
        addr = a.get("address")
        out.append({
            "name": name,
            "dex": dex,
            "address": addr,
            "token": pool_base_token(p, network),
            "url": f"https://www.geckoterminal.com/{network}/pools/{addr}" if addr else None,
            "price_usd": _num(a.get("base_token_price_usd")),
            "liquidity_usd": _num(a.get("reserve_in_usd")),
            "volume_24h_usd": _num((a.get("volume_usd") or {}).get("h24")),
            "change_24h_pct": _num((a.get("price_change_percentage") or {}).get("h24")),
            "created_at": a.get("pool_created_at"),
            "flags": pool_flags(a, cfg, now),
        })
        out[-1].update(pool_note(a, out[-1]["flags"], now))
        if len(out) >= cfg["snapshot"]["hot_pools"]:
            break
    return out


def build_chart(payload: dict | None, max_points: int) -> list[list[float]]:
    prices = (payload or {}).get("prices") or []
    if not prices:
        return []
    step = max(1, len(prices) // max_points)
    pts = prices[::step]
    if pts[-1] != prices[-1]:
        pts.append(prices[-1])
    return [[int(t), round(float(v), 4)] for t, v in pts]


def build_snapshot(conn, chain: Chain, cfg: dict, now: datetime | None = None) -> dict:
    now = now or utcnow()
    stale_min = cfg["snapshot"]["stale_after_minutes"]
    markets, m_at = load_source(conn, chain.slug, "markets")
    category, c_at = load_source(conn, chain.slug, "category")
    chart, ch_at = load_source(conn, chain.slug, "chart")
    pools, p_at = load_source(conn, chain.slug, "trending_pools")
    tps, t_at = load_source(conn, chain.slug, "tps")
    classification, _ = load_source(conn, chain.slug, "classification")
    mover_news, mn_at = load_source(conn, chain.slug, "mover_news")

    native = next((c for c in (markets or []) if c.get("id") == chain.native_coin_id), None)
    stats = {
        "price": {"label": f"{chain.name} price" if chain.slug != "solana" else "SOL price",
                  "value_usd": _num(native.get("current_price")) if native else None,
                  "change_24h_pct": _num(native.get("price_change_percentage_24h")) if native else None,
                  "source": "markets"},
    }
    # CoinGecko currently returns null totals for some ecosystem categories. Never fake them:
    # fall back to the native coin's own market cap and volume, labelled as such.
    eco_mcap, eco_vol = _num((category or {}).get("market_cap")), _num((category or {}).get("volume_24h"))
    sym = (native or {}).get("symbol", chain.slug).upper()
    if eco_mcap is not None:
        stats["market_cap"] = {"label": f"{chain.name} ecosystem market cap", "value_usd": eco_mcap,
                               "change_24h_pct": _num((category or {}).get("market_cap_change_24h")),
                               "source": "category"}
    else:
        stats["market_cap"] = {"label": f"{sym} market cap",
                               "value_usd": _num(native.get("market_cap")) if native else None,
                               "change_24h_pct": _num(native.get("market_cap_change_percentage_24h")) if native else None,
                               "source": "markets"}
    if eco_vol is not None:
        stats["volume_24h"] = {"label": "Ecosystem 24h volume", "value_usd": eco_vol, "source": "category"}
    else:
        stats["volume_24h"] = {"label": f"{sym} 24h volume",
                               "value_usd": _num(native.get("total_volume")) if native else None,
                               "source": "markets"}
    if chain.rpc_url:
        stats["tps"] = {"label": "Network TPS", "value": (tps or {}).get("tps"),
                        "non_vote_tps": (tps or {}).get("non_vote_tps"), "source": "tps"}

    sources = {
        "markets": _source_meta(m_at, now, stale_min),
        "category": _source_meta(c_at, now, max(stale_min, 120)),
        "chart": _source_meta(ch_at, now, max(stale_min, 120)),
        "trending_pools": _source_meta(p_at, now, max(stale_min, 90)),
    }
    if chain.rpc_url:
        sources["tps"] = _source_meta(t_at, now, stale_min)
    fetched = [s["fetched_at"] for s in sources.values() if s["fetched_at"]]

    movers = build_movers(markets, cfg, classification)
    for side in ("gainers", "losers"):
        for m in movers[side]:
            e = (mover_news or {}).get(m["id"]) or {}
            m["news"] = [n for n in e.get("news", []) if str(n.get("url", "")).startswith("https://")][:2]
            cov = e.get("coverage")
            m["coverage"] = cov if cov and str(cov.get("url", "")).startswith("https://") else None
    pools = build_hot_pools(pools, cfg, chain.coingecko_network, now)
    holders, h_at = load_source(conn, chain.slug, "holders")
    if holders and h_at and now - h_at <= timedelta(hours=cfg["holders"]["max_age_hours"]):
        addrs = (classification or {}).get("addresses") or {}
        for m in movers["gainers"] + movers["losers"]:
            if addrs.get(m["id"]):
                m["token"] = addrs[m["id"]]
            r = holder_read(m["change_24h_pct"], holders.get(addrs.get(m["id"]) or ""), cfg["holders"])
            if r:
                m["holders"] = r
        for p in pools:
            r = holder_read(p.get("change_24h_pct"), holders.get(p.get("token") or ""), cfg["holders"])
            if r:
                p["holders"] = r
        sources["holders"] = _source_meta(h_at, now, cfg["holders"]["max_age_hours"] * 60)
    chart_pts = build_chart(chart, cfg["snapshot"]["chart_points"])
    sym = ((native or {}).get("symbol") or chain.slug).upper()
    sources["mover_news"] = _source_meta(mn_at, now, 180)

    glob, g_at = load_source(conn, GLOBAL, "global")
    cats, s_at = load_source(conn, GLOBAL, "sectors")
    derivs, d_at = load_source(conn, GLOBAL, "derivatives")
    trend, t2_at = load_source(conn, GLOBAL, "search_trending")
    mv = ins.market_vs(stats["price"]["change_24h_pct"], glob)
    br = ins.breadth(markets or [], cfg, classification)
    sec = ins.sectors(cats, cfg)
    lev = ins.leverage(derivs, sym)
    unu = ins.unusual(markets or [], cfg, classification)
    sc = ins.scorecard(conn, chain.slug)
    insight = {
        "market": mv, "fear_greed": ins.fear_greed(glob), "breadth": br, "sectors": sec, "leverage": lev,
        "searched": ins.searched(trend), "unusual": unu, "scorecard": sc,
        "three_things": ins.three_things(sym, mv, br, sec, pools, lev, unu, sc),
    }
    sources["global"] = _source_meta(g_at, now, 300)
    sources["sectors"] = _source_meta(s_at, now, 300)
    sources["derivatives"] = _source_meta(d_at, now, 420)
    sources["search_trending"] = _source_meta(t2_at, now, 300)

    return {
        "schema_version": SCHEMA_VERSION,
        "chain": chain.slug,
        "chain_name": chain.name,
        "generated_at": iso(now),
        "data_as_of": max(fetched) if fetched else None,
        "delayed": sources["markets"]["stale"],
        "stats": stats,
        "desk_read": desk_read(chain.name, sym, stats["price"], chart_pts, movers, pools, tps),
        "chart_7d": {"coin_id": chain.native_coin_id, "points": chart_pts},
        "movers": movers,
        "hot_pools": pools,
        "insight": insight,
        "sources": sources,
        "attribution": ATTRIBUTION,
    }


def validate_snapshot(snap: dict, max_bytes: int) -> bytes:
    """Validate against the JSON schema and size cap; returns the encoded body."""
    import jsonschema

    schema = json.loads((CONFIG_DIR / "snapshot.schema.json").read_text())
    jsonschema.validate(snap, schema)
    body = json.dumps(snap, separators=(",", ":"), ensure_ascii=False).encode()
    if len(body) > max_bytes:
        raise ValueError(f"snapshot is {len(body)} bytes, over the {max_bytes} cap")
    return body
