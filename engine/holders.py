"""Holder counts for desk tokens, and the plain-English "real rally or not?" read.

Data: GeckoTerminal (CoinGecko on-chain) token info + holders_chart. The chart needs the paid key,
so this only runs during the hackathon access (until 31 Dec); without it the desk simply hides it.
"""
from __future__ import annotations

from datetime import datetime, timedelta

from common.db import iso


def _t(s: str) -> datetime | None:
    try:
        return datetime.fromisoformat(str(s).replace("Z", "+00:00"))
    except ValueError:
        return None


def _f(v) -> float | None:
    try:
        return float(v)
    except (TypeError, ValueError):
        return None


def pool_base_token(pool: dict, network: str) -> str | None:
    """Base token address of a GeckoTerminal pool ("solana_<addr>" → "<addr>")."""
    tid = (((pool.get("relationships") or {}).get("base_token") or {}).get("data") or {}).get("id") or ""
    pre = f"{network}_"
    return tid[len(pre):] if tid.startswith(pre) else None


def _pct(new: float | None, old: float | None) -> float | None:
    if new is None or not old:
        return None
    return round(100.0 * (new - old) / old, 2)


def summarize_holders(info: dict, series: list, now: datetime) -> dict:
    """Holder count now, its change over ~24 h and ~7 d, and how much the top 10 wallets hold."""
    pts = sorted(((t, _f(c)) for t, c in ((_t(r[0]), r[1]) for r in series if len(r) >= 2) if t and _f(c)),
                 key=lambda x: x[0])
    h = info.get("holders") or {}
    count = _f(h.get("count")) or (pts[-1][1] if pts else None)
    latest = pts[-1][1] if pts else None
    day_ago = [c for t, c in pts if t <= now - timedelta(hours=23)]
    c24 = day_ago[-1] if day_ago else None
    c7 = pts[0][1] if pts and (pts[-1][0] - pts[0][0]) >= timedelta(days=5) else None
    top10 = _f((h.get("distribution_percentage") or {}).get("top_10"))
    as_of = h.get("last_updated") or (iso(pts[-1][0]) if pts else None)
    return {
        "count": int(count) if count else None,
        "change_24h_pct": _pct(latest, c24),
        "change_24h": int(latest - c24) if latest is not None and c24 is not None else None,
        "change_7d_pct": _pct(latest, c7),
        "days": round((pts[-1][0] - pts[0][0]).total_seconds() / 86400, 1) if len(pts) > 1 else None,
        "top10_pct": round(top10, 1) if top10 is not None else None,
        "as_of": as_of,
    }


def holder_read(price_chg: float | None, h: dict | None, cfg: dict) -> dict | None:
    """Compare the price move with the holder count over the same 24 h.

    verdict: real (price up, holders up), thin (price up, holders flat), exit (price up, holders down),
    dip (price down, holders up), leaving (price down, holders down), steady (price down, holders flat).
    """
    if not h or price_chg is None or h.get("change_24h_pct") is None:
        return None
    flat, hc = cfg["flat_pct"], h["change_24h_pct"]
    move = "up" if hc > flat else "down" if hc < -flat else "flat"
    n = h.get("change_24h")
    hp = (f"{n:+,} wallets ({hc:+.1f}%)" if n is not None else f"{hc:+.1f}%").replace("+-", "-")
    if price_chg >= 0:
        verdict, note = {
            "up": ("real", f"Holders {hp} in 24 h. New wallets are buying, so the rise has real demand behind it."),
            "flat": ("thin", f"Holders {hp} in 24 h. Few new buyers: the rise comes from wallets that already held it."),
            "down": ("exit", f"Holders {hp} in 24 h. The price rose while wallets left: be careful."),
        }[move]
    else:
        verdict, note = {
            "up": ("dip", f"Holders {hp} in 24 h. New wallets are buying the drop."),
            "flat": ("steady", f"Holders {hp} in 24 h. Holders are sitting tight through the drop."),
            "down": ("leaving", f"Holders {hp} in 24 h. Wallets are leaving as the price falls."),
        }[move]
    w7 = h.get("change_7d_pct")
    if w7 is not None and abs(w7) >= cfg["week_note_pct"]:
        note += f" Over 7 days the holder count is {'up' if w7 > 0 else 'down'} {abs(w7):.0f}%."
    top10 = h.get("top10_pct")
    if top10 is not None and top10 >= cfg["top10_high_pct"]:
        note += f" The top 10 wallets hold {top10:.0f}% (this can include exchanges and trading pools)."
    return {**h, "verdict": verdict, "note": note}
