from datetime import datetime, timedelta, timezone

import httpx
import respx

from collector.news import blockdesk_coverage, google_news
from engine.snapshot import desk_read, pool_note

NOW = datetime(2026, 12, 4, 8, 0, tzinfo=timezone.utc)
RSS = """<rss><channel>
<item><title>Jito to EUR (JTO/EUR) Live Rate - Binance</title><source>Binance</source><pubDate>Fri, 04 Dec 2026 06:00:00 GMT</pubDate><link>https://news.google.com/a</link></item>
<item><title>Jito price prediction 2027 - Some Site</title><source>Some Site</source><pubDate>Fri, 04 Dec 2026 06:00:00 GMT</pubDate><link>https://news.google.com/b</link></item>
<item><title>Jito DAO votes to cut fees - The Block</title><source>The Block</source><pubDate>Fri, 04 Dec 2026 05:00:00 GMT</pubDate><link>https://news.google.com/c</link></item>
<item><title>Solana validators upgrade client - CoinDesk</title><source>CoinDesk</source><pubDate>Fri, 04 Dec 2026 05:00:00 GMT</pubDate><link>https://news.google.com/d</link></item>
<item><title>Old Jito story - Decrypt</title><source>Decrypt</source><pubDate>Mon, 30 Nov 2026 05:00:00 GMT</pubDate><link>https://news.google.com/e</link></item>
</channel></rss>"""


@respx.mock
def test_google_news_keeps_only_real_recent_headlines_naming_the_token():
    respx.get(url__startswith="https://news.google.com/rss/search").mock(return_value=httpx.Response(200, text=RSS))
    with httpx.Client() as c:
        items = google_news("Jito", "JTO", client=c, now=NOW)
    assert [i["title"] for i in items] == ["Jito DAO votes to cut fees"]
    assert items[0]["source"] == "The Block"


@respx.mock
def test_short_symbol_alone_does_not_match():
    rss = RSS.replace("Jito DAO votes", "BP shares rise as oil")
    respx.get(url__startswith="https://news.google.com/rss/search").mock(return_value=httpx.Response(200, text=rss))
    with httpx.Client() as c:
        assert google_news("Blueprint", "BP", client=c, now=NOW) == []


@respx.mock
def test_bare_long_symbol_needs_token_context():
    rss = RSS.replace("Jito DAO votes to cut fees", "Bitcoin miners: Trump signs grid bill").replace(
        "Solana validators upgrade client", "$TRUMP memecoin jumps after unlock")
    respx.get(url__startswith="https://news.google.com/rss/search").mock(return_value=httpx.Response(200, text=rss))
    with httpx.Client() as c:
        items = google_news("Official Trump", "TRUMP", client=c, now=NOW)
    assert [i["title"] for i in items] == ["$TRUMP memecoin jumps after unlock"]


@respx.mock
def test_coverage_needs_name_in_title_and_recent():
    respx.get("https://blockdesk.news/wp-json/wp/v2/posts").mock(return_value=httpx.Response(200, json=[
        {"title": {"rendered": "Markets wrap"}, "link": "https://blockdesk.news/a/", "date_gmt": "2026-12-01T00:00:00"},
        {"title": {"rendered": "Jito&#8217;s big week"}, "link": "https://blockdesk.news/b/", "date_gmt": "2026-12-02T00:00:00"}]))
    with httpx.Client() as c:
        cov = blockdesk_coverage("https://blockdesk.news", "Jito", client=c, now=NOW)
    assert cov["url"] == "https://blockdesk.news/b/" and cov["title"] == "Jito’s big week"


def test_pool_note_plain_english():
    a = {"pool_created_at": (NOW - timedelta(hours=5)).isoformat().replace("+00:00", "Z"), "reserve_in_usd": "16000",
         "fdv_usd": "5000000", "transactions": {"h1": {"buys": 5, "sells": 15}}}
    n = pool_note(a, ["new_pool", "low_liquidity", "high_fdv_vs_liquidity", "heavy_selling"], NOW)
    assert n["risk"] == "high"
    assert n["note"].startswith("Launched 5 h ago; only $16k in the pool")
    assert "sellers outnumber buyers 3 to 1" in n["note"]
    assert pool_note({"reserve_in_usd": "900000"}, [], NOW) == {"note": "No warning signs in the numbers right now.", "risk": "lower"}


def test_desk_read_uses_only_given_numbers():
    s = desk_read("Solana", "SOL", {"change_24h_pct": -0.72}, [[0, 72.9], [1, 66.43]],
                  {"gainers": [{"symbol": "TRUMP", "change_24h_pct": 3.5}], "losers": [{"symbol": "JTO", "change_24h_pct": -9.1}]},
                  [{"risk": "high"}, {"risk": "lower"}], None)
    assert s == ("SOL is down 0.7% today and down 8.9% this week. Biggest Solana mover: TRUMP +3.5%; "
                 "biggest faller: JTO -9.1%. 1 of 2 trending pools look high-risk.")
