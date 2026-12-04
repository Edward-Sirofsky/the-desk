"""Headlines for the day's top movers (free sources, no AI).

- Google News RSS search per token, last 24 h, with price-page junk removed.
- BlockDesk's own coverage via the public WordPress search API (last 45 days).

Shown on The Desk as "In the news", never as a proven cause: a headline mentioning a
token is not proof of why it moved, and the page says so.
"""
from __future__ import annotations

import re
import xml.etree.ElementTree as ET
from datetime import datetime, timedelta, timezone
from email.utils import parsedate_to_datetime
from urllib.parse import quote_plus

import httpx

UA = {"user-agent": "Mozilla/5.0 (compatible; blockdesk-desk/0.1)"}
JUNK_SOURCES = {"binance", "coinmarketcap", "coingecko", "bitget", "mexc", "kucoin", "crypto.com", "coinbase",
                "okx", "bybit", "gate.io", "htx", "changelly", "coincodex", "digitalcoinprice", "investing.com",
                "traders union", "coinlore", "livecoinwatch", "bitrue", "lbank", "phemex"}
JUNK_TITLE = re.compile(r"price (prediction|forecast|today|chart|analysis)|live rate|to (usd|eur|gbp|inr)\b|"
                        r"\b(converter|calculator)\b|how to buy|\bprice\b.*\b20(2[6-9]|3\d)\b", re.I)


def _word(name: str) -> re.Pattern:
    return re.compile(r"(?<![A-Za-z0-9])" + re.escape(name) + r"(?![A-Za-z0-9])", re.I)


def google_news(name: str, symbol: str, *, client: httpx.Client, now: datetime | None = None, limit: int = 2) -> list[dict]:
    now = now or datetime.now(timezone.utc)
    q = f'"{name}" (crypto OR token OR solana) when:1d'
    url = f"https://news.google.com/rss/search?q={quote_plus(q)}&hl=en-US&gl=US&ceid=US:en"
    r = client.get(url, headers=UA, timeout=20)
    r.raise_for_status()
    root = ET.fromstring(r.text)
    name_re = _word(name)
    sym_tok_re = re.compile(r"\$" + re.escape(symbol) + r"(?![A-Za-z0-9])|(?<![A-Za-z0-9])" + re.escape(symbol)
                            + r"\s+(token|coin|memecoin|meme coin)s?\b", re.I)
    out = []
    for it in root.iter("item"):
        title = (it.findtext("title") or "").strip()
        src_el = it.find("source")
        source = (src_el.text or "").strip() if src_el is not None else ""
        if source and title.endswith(" - " + source):
            title = title[: -len(source) - 3].strip()
        if not title or source.lower() in JUNK_SOURCES or JUNK_TITLE.search(title):
            continue
        # The headline itself must name the token. A bare symbol is too loose ("TRUMP" the man, "BP" the oil
        # company), so a symbol only counts as "$SYM" or "SYM token/coin/memecoin".
        if not (name_re.search(title) or sym_tok_re.search(title)):
            continue
        try:
            pub = parsedate_to_datetime(it.findtext("pubDate") or "")
        except (TypeError, ValueError):
            continue
        if now - pub > timedelta(hours=30):
            continue
        out.append({"title": title[:200], "source": source[:80], "url": it.findtext("link") or "",
                    "published_at": pub.astimezone(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")})
        if len(out) >= limit:
            break
    return out


def blockdesk_coverage(base_url: str, name: str, *, client: httpx.Client, now: datetime | None = None) -> dict | None:
    """Most recent BlockDesk post whose title names the token, from the last 45 days."""
    now = now or datetime.now(timezone.utc)
    r = client.get(f"{base_url}/wp-json/wp/v2/posts", params={"search": name, "per_page": 5, "_fields": "title,link,date_gmt"},
                   headers=UA, timeout=20)
    r.raise_for_status()
    name_re = _word(name)
    for p in r.json():
        title = re.sub(r"<[^>]+>", "", (p.get("title") or {}).get("rendered", ""))
        title = (title.replace("&#8217;", "’").replace("&#8216;", "‘").replace("&amp;", "&")
                 .replace("&#8211;", "–").replace("&#8220;", "“").replace("&#8221;", "”"))
        try:
            when = datetime.fromisoformat(p["date_gmt"]).replace(tzinfo=timezone.utc)
        except (KeyError, ValueError):
            continue
        if name_re.search(title) and now - when <= timedelta(days=45):
            return {"title": title[:200], "url": p.get("link", ""), "published_at": when.strftime("%Y-%m-%dT%H:%M:%SZ")}
    return None


def collect_mover_news(movers: list[dict], base_url: str, *, transport: httpx.BaseTransport | None = None) -> dict:
    """{coin_id: {"news": [...], "coverage": {...}|None}} for each mover."""
    out: dict[str, dict] = {}
    with httpx.Client(transport=transport, follow_redirects=True) as c:
        for m in movers:
            cid, name, sym = m.get("id"), m.get("name") or "", (m.get("symbol") or "").upper()
            if not cid or not name:
                continue
            entry = {"news": [], "coverage": None}
            try:
                entry["news"] = google_news(name, sym, client=c)
            except Exception:  # noqa: BLE001 — one failed lookup must not drop the rest
                pass
            try:
                entry["coverage"] = blockdesk_coverage(base_url, name, client=c)
            except Exception:  # noqa: BLE001
                pass
            out[cid] = entry
    return out
